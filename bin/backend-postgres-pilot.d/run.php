<?php

declare(strict_types=1);

namespace Fight\Tooling\PostgresPilot;

use RuntimeException;
use Symfony\Component\Process\Process;
use Testcontainers\Wait\WaitForExec;
use Throwable;

$root = dirname(__DIR__, 2);
$entries = scandir($root);
if ($entries === false) {
    fwrite(STDERR, "Cannot check the checkout for local environment files.\n");
    exit(2);
}
foreach ($entries as $entry) {
    $name = strtolower($entry);
    if ($name === '.env' || (str_starts_with($name, '.env.') && $entry !== '.env.example')) {
        fwrite(STDERR, "Refusing .env or .env.* (except .env.example). Use a clean isolated worktree.\n");
        exit(2);
    }
}
$autoload = $root.'/var/postgres-pilot/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Run ./bin/backend-postgres-pilot setup first.\n");
    exit(2);
}
require $autoload;
require __DIR__.'/PilotPostgres.php';
require __DIR__.'/docker.php';

$start = hrtime(true);
$signal = 0;
pcntl_async_signals(true);
$interrupt = static function (int $received) use (&$signal): void {
    $signal = $signal ?: $received;
};
pcntl_signal(SIGINT, $interrupt);
pcntl_signal(SIGTERM, $interrupt);
$checkpoint = static function () use (&$signal): void {
    if ($signal !== 0) {
        throw new RuntimeException('Interrupted by signal '.$signal);
    }
};

umask(0077);
$run = 'fight-postgres-pilot-'.bin2hex(random_bytes(12));
$labelKey = 'fight.postgres-pilot.run';
$label = $labelKey.'='.$run;
$output = $root.'/var/postgres-pilot/'.$run;
$docker = [];
$allocated = false;
$logs = null;
$exit = 1;
$cleanupFailed = false;
$step = 'checking the OrbStack context';
try {
    if (
        PHP_OS_FAMILY !== 'Darwin' || getenv('DOCKER_HOST') || getenv('DOCKER_CONTEXT')
        || pilotCommand(['docker', 'context', 'show']) !== 'orbstack'
        || str_contains($root, ',')
    ) {
        fwrite(STDERR, "Select local OrbStack without Docker endpoint overrides or commas in the checkout path.\n");
        exit(2);
    }
    $host = pilotCommand(['docker', 'context', 'inspect', 'orbstack', '--format', '{{.Endpoints.docker.Host}}']);
    if (!str_starts_with($host, 'unix:///')) {
        throw new RuntimeException('The OrbStack context must use a local Unix socket.');
    }
    $docker = ['docker', '--host', $host];
    $compose = ['./bin/runtime', 'docker', 'compose'];

    $step = 'reading the selected Compose images, limits and metadata';
    $model = json_decode(pilotCommand([...$compose, 'config', '--format', 'json']), true, flags: JSON_THROW_ON_ERROR);
    $webService = $model['services']['web'];
    $testDatabaseService = $model['services']['postgres_test'];
    $webContainerId = pilotCommand([...$compose, 'ps', '--status', 'running', '--quiet', 'web']);
    $testDatabaseContainerId = pilotCommand([...$compose, 'ps', '--status', 'running', '--quiet', 'postgres_test']);
    $webImageId = pilotCommand([...$docker, 'inspect', '--format', '{{.Image}}', $webContainerId]);
    $runningDatabaseImageId = pilotCommand([...$docker, 'inspect', '--format', '{{.Image}}', $testDatabaseContainerId]);
    $configuredDatabaseImageId = pilotCommand([
        ...$docker, 'image', 'inspect', '--format', '{{.Id}}', $testDatabaseService['image']
    ]);
    if (
        $runningDatabaseImageId !== $configuredDatabaseImageId
        || $testDatabaseService['tmpfs'] !== ['/var/lib/postgresql/data']
    ) {
        throw new RuntimeException('The running Compose test database must match the current image and tmpfs.');
    }

    $runtimeOutputPath = array_column($webService['volumes'], 'source', 'target')['/app/var'];
    foreach (['var', 'reports'] as $directory) {
        if (!mkdir($output.'/'.$directory, 0700, true)) {
            throw new RuntimeException('Cannot create private pilot output.');
        }
    }
    pilotCommand([...$compose, 'exec', '-T', 'web', 'php', 'scripts/validations.php', 'check']);
    $forms = glob($runtimeOutputPath.'/validations/forms/*.validations.json', GLOB_ERR);
    if (!$forms || !is_file($runtimeOutputPath.'/openapi/openapi.json')) {
        throw new RuntimeException('Run ./bin/openapi export and ./bin/validations export first.');
    }
    foreach (['openapi', 'validations/forms'] as $directory) {
        if (!mkdir($output.'/var/'.$directory, 0700, true)) {
            throw new RuntimeException('Cannot create private pilot metadata directory.');
        }
    }
    foreach ([$runtimeOutputPath.'/openapi/openapi.json', ...$forms] as $source) {
        if (is_link($source) || !copy($source, $output.'/var'.substr($source, strlen($runtimeOutputPath)))) {
            throw new RuntimeException('Cannot copy private pilot metadata.');
        }
    }
    printf("Pilot %s (supervisor PID %d)\nOutput: %s\n", $run, getmypid(), $output);

    $step = 'creating the private network';
    $checkpoint();
    $allocated = true;
    $networkId = pilotCommand([...$docker, 'network', 'create', '--internal', '--label', $label, $run]);
    printf("Network: %s\n", $networkId);

    $step = 'starting PostgreSQL with PHP Testcontainers';
    $checkpoint();
    putenv('DOCKER_HOST='.$host);
    $password = bin2hex(random_bytes(32));
    $database = (new PilotPostgres($testDatabaseService['image'], $testDatabaseService))
        ->withName($run.'-db')
        ->withLabels([$labelKey => $run])
        ->withNetwork($networkId)
        ->withAliases(['postgres_test'])
        ->withTmpfs('/var/lib/postgresql/data', 'rw')
        ->withEnvironment([
            'POSTGRES_DB'       => 'agent_os_test',
            'POSTGRES_USER'     => 'agent_os_test',
            'POSTGRES_PASSWORD' => $password
        ])
        ->withWait(new WaitForExec(['pg_isready', '-h', '127.0.0.1', '-U', 'agent_os_test'], timeout: 45_000))
        ->start();
    printf("Database: %s (container-local tmpfs)\n", $database->getId());

    $step = 'creating the socket-free PHPUnit runner';
    $checkpoint();
    $url = 'postgresql://agent_os_test:'.$password.'@postgres_test:5432/agent_os_test';
    // The suite checks that configured delivery keys never appear in its observable outputs.
    $deliveryKey = bin2hex(random_bytes(32));
    $environment = array_replace($webService['environment'], [
        'APP_CREDENTIAL_DELIVERY_KEY' => $deliveryKey,
        'APP_ENV'                     => 'test',
        'DATABASE_URL'                => $url,
        'TEST_DATABASE_URL'           => $url,
        'TEST_DATABASE_ALLOWED_HOST'  => 'postgres_test'
    ]);
    $createRunnerArguments = [
        ...$docker, 'create', '--name', $run.'-runner', '--label', $label, '--network', $networkId,
        '--init', '--read-only', '--cap-drop', 'ALL', '--security-opt', 'no-new-privileges:true',
        '--user', $webService['user'], '--workdir', '/app', '--memory', $webService['mem_limit'],
        '--cpus', (string) $webService['cpus'], '--pids-limit', (string) $webService['pids_limit'],
        '--shm-size', $webService['shm_size'],
        '--mount', 'type=bind,source='.$root.',target=/app,readonly',
        '--mount', 'type=bind,source='.$output.'/var,target=/app/var',
        '--mount', 'type=bind,source='.$output.'/reports,target=/app/.runs',
        '--tmpfs', '/tmp:rw,nosuid,size=256m'
    ];
    foreach (array_keys($environment) as $name) {
        $createRunnerArguments[] = '--env';
        $createRunnerArguments[] = $name;
    }
    $runnerContainerId = pilotCommand([
        ...$createRunnerArguments, $webImageId, 'sh', '-ec',
        <<<'SH'
        php scripts/guarded_test_database.php reset
        php scripts/test_migrations.php migrate --no-interaction
        php scripts/guarded_test_database.php check
        exec php vendor/bin/phpunit --testsuite Postgres
        SH
    ], $environment);
    printf("Runner: %s\n", $runnerContainerId);

    $step = 'running the guarded reset, migrations and Postgres suite';
    $checkpoint();
    pilotCommand([...$docker, 'start', $runnerContainerId]);
    $logs = pilotStart([...$docker, 'logs', '--follow', $runnerContainerId]);
    $logs->setTimeout(null);
    $logFile = fopen($output.'/runner.log', 'wb');
    if ($logFile === false) {
        throw new RuntimeException('Cannot open the private runner log.');
    }
    $emit = static function (string $text) use ($logFile, $password, $deliveryKey): void {
        $text = str_replace([$password, $deliveryKey], '[redacted]', $text);
        fwrite($logFile, $text);
        fwrite(STDOUT, $text);
    };
    try {
        $pending = [Process::OUT => '', Process::ERR => ''];
        do {
            $checkpoint();
            $running = $logs->isRunning();
            $pending[Process::OUT] .= $logs->getIncrementalOutput();
            $pending[Process::ERR] .= $logs->getIncrementalErrorOutput();
            foreach ($pending as &$buffer) {
                $end = $running ? strrpos($buffer, "\n") : strlen($buffer) - 1;
                if ($end !== false) {
                    $emit(substr($buffer, 0, $end + 1));
                    $buffer = substr($buffer, $end + 1);
                }
            }
            unset($buffer);
            if ($running) {
                usleep(100_000);
            }
        } while ($running);
    } finally {
        fclose($logFile);
    }
    $checkpoint();
    if ($logs->getExitCode() !== 0) {
        throw new RuntimeException('The runner log stream failed.');
    }
    $result = pilotCommand([...$docker, 'wait', $runnerContainerId]);
    if (!ctype_digit($result)) {
        throw new RuntimeException('No runner exit code was reported.');
    }
    $exit = (int) $result;
} catch (Throwable $error) {
    // Upstream exceptions can contain private HTTP request or process details.
    fprintf(STDERR, "Pilot stopped while %s (%s).\n", $step, $error::class);
} finally {
    if ($allocated) {
        foreach (['container', 'network'] as $kind) {
            try {
                foreach (pilotInventory($docker, $kind, $label) as $id) {
                    $flags = $kind === 'container' ? ['--force', '--volumes'] : [];
                    pilotCommand([...$docker, $kind, 'rm', ...$flags, $id]);
                    printf("Removed %s: %s\n", $kind, $id);
                }
            } catch (Throwable) {
                $cleanupFailed = true;
            }
        }
        try {
            foreach (['container', 'network', 'volume'] as $kind) {
                $cleanupFailed = pilotInventory($docker, $kind, $label) !== [] || $cleanupFailed;
            }
        } catch (Throwable) {
            $cleanupFailed = true;
        }
        if ($cleanupFailed) {
            fprintf(STDERR, "Cleanup incomplete: inspect resources labeled %s before retrying.\n", $label);
        } else {
            printf("No resources remain for %s.\n", $label);
        }
    }
    $logs?->stop(0);
}
printf("Pilot elapsed: %.3f s (includes setup and cleanup)\n", (hrtime(true) - $start) / 1_000_000_000);
exit($cleanupFailed ? 1 : ($signal === 0 ? $exit : 128 + $signal));
