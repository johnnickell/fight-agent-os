<?php

// Keep the host and API entry points in the same script; the API mounts only this file.
// phpcs:disable PSR1.Files.SideEffects

declare(strict_types=1);

namespace Fight\Runtime;

use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\Migrations\Tools\Console\Command\MigrateCommand;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Throwable;

/**
 * Refreshes the private development database in the running API service
 */
function integrateDatabase(string $database): int
{
    ini_set('log_errors', '0');
    $step = 'API prerequisites';
    try {
        if (
            getenv('APP_ENV') !== 'local' || !extension_loaded('pdo_pgsql')
            || !is_readable('/run/secrets/application')
        ) {
            throw new RuntimeException();
        }
        require dirname(__DIR__).'/vendor/autoload.php';
        $settings = (new DsnParser(['postgres' => 'pdo_pgsql', 'postgresql' => 'pdo_pgsql']))->parse(
            (string) getenv('DATABASE_URL')
        );
        if (
            $database === '' || ($settings['dbname'] ?? null) !== $database
            || ($settings['host'] ?? null) !== 'postgres' || (int) ($settings['port'] ?? 5432) !== 5432
            || ($settings['driver'] ?? null) !== 'pdo_pgsql' || isset($settings['unix_socket'])
        ) {
            throw new RuntimeException();
        }
        echo "API prerequisites: run (selected local database and PHP CLI)\n";
        $step = 'Schema';
        $factory = require dirname(__DIR__).'/cli-config.php';
        $factory->getMetadataStorage()->ensureInitialized();
        $versions = $factory->getMigrationStatusCalculator();
        if (count($versions->getExecutedUnavailableMigrations()->getItems()) !== 0) {
            throw new RuntimeException();
        }
        if (count($versions->getNewMigrations()->getItems()) === 0) {
            echo "Schema: skipped (no pending migrations)\n";
        } else {
            $input = new ArrayInput([]);
            $input->setInteractive(false);
            if ((new MigrateCommand($factory))->run($input, new NullOutput()) !== 0) {
                throw new RuntimeException();
            }
            echo "Schema: run (applied pending migrations)\n";
        }
        echo "Seed data: skipped (no unattended seeders; operator-managed policy and users were preserved)\n";
        echo "Cache: skipped (no persistent application cache in the API service)\n";

        return 0;
    } catch (Throwable) {
        fwrite(STDERR, "$step: failed. Check the selected API runtime and migration status privately.\n");

        return 1;
    }
}

/**
 * Class LocalIntegration
 *
 * Integrates the selected branch before performing runtime maintenance
 */
final readonly class LocalIntegration
{
    /**
     * Constructs LocalIntegration
     */
    public function __construct(private Installation $installation)
    {
    }

    /**
     * Refreshes Git before starting the development stack
     */
    public function run(): void
    {
        $root = $this->installation->checkout;
        $scriptHash = hash_file('sha256', __FILE__);
        Native::require($scriptHash !== false, 'Runtime prerequisites: failed. Cannot read the integration script');
        try {
            $branch = $this->branch();
            printf("Checkout: %s\nBranch: %s\nCompose project: %s\n", $root, $branch, $this->installation->project);
            $head = $this->git(['rev-parse', '--verify', 'HEAD^{commit}']);
            $this->admit($branch, $head);
            $launcher = dirname(__DIR__);
            Native::require(
                $launcher === $root || Native::text([
                    'git', '--no-optional-locks', 'status', '--porcelain=v1', '--untracked-files=all',
                    '--ignore-submodules=none', '--', 'bin', 'scripts'
                ], $launcher) === '',
                'Launcher runtime is dirty; use a clean selected checkout'
            );
            $runtimeTree = Native::text(['git', 'ls-tree', 'HEAD', '--', 'bin', 'scripts'], $launcher);
            $this->git([
                'fetch', '--no-tags', '--no-recurse-submodules', '--refmap=', 'origin',
                'refs/heads/develop:refs/remotes/origin/develop'
            ]);
            $fetched = $this->git(['rev-parse', '--verify', 'refs/remotes/origin/develop^{commit}']);
            Native::require(
                $fetched === $this->git(['rev-parse', '--verify', 'FETCH_HEAD^{commit}']),
                'Fetched ref changed concurrently; inspect Git state before retrying'
            );
            $this->admit($branch, $head);
            echo "Fetched origin/develop: $fetched\n";
            if ($this->ancestor($fetched, $head)) {
                echo "Git integration: skipped (origin/develop already contained)\n";
            } else {
                $fast = $this->ancestor($head, $fetched);
                // Require shared history before attempting a normal merge.
                $this->git(['merge-base', $head, $fetched]);
                $mode = $fast ? '--ff-only' : '--no-ff';
                [$exit] = Native::process([
                    'git', '-c', 'core.hooksPath=/dev/null', '-c', 'rerere.enabled=false', 'merge',
                    $mode, '--no-autostash', '--no-edit', $fetched
                ], $root, capture: true);
                if ($exit !== 0) {
                    $inProgress = 'Merge is in progress; resolve or abort it before rerunning';
                    $unresolved = 'Merge failed; inspect Git status privately before retrying';
                    throw new RuntimeException(is_file($this->gitPath('MERGE_HEAD')) ? $inProgress : $unresolved);
                }
                echo $fast ? "Git integration: run (fast-forward)\n" : "Git integration: run (merge)\n";
            }
            $newHead = $this->git(['rev-parse', '--verify', 'HEAD^{commit}']);
            $this->admit($branch, $newHead);
            Native::require($this->ancestor($fetched, $newHead), 'Selected branch does not contain the fetched commit');
        } catch (RuntimeException $error) {
            throw new RuntimeException('Git integration: failed. '.$error->getMessage(), previous: $error);
        }

        // The launcher, bootstrap and all host runtime classes must come from the same tree as maintenance.
        $script = $root.'/scripts/integrate.php';
        Native::require(
            $runtimeTree === $this->git(['ls-tree', $newHead, '--', 'bin', 'scripts'])
            && is_file($script) && hash_file('sha256', $script) === $scriptHash,
            'Runtime prerequisites: failed. Rerun with bin/integrate from the updated selected checkout'
        );
        $this->refresh($scriptHash);
    }

    /**
     * Refreshes the selected stack using the local lifecycle and API service
     */
    private function refresh(string $scriptHash): void
    {
        $root = $this->installation->checkout;
        try {
            foreach (['vendor', 'vendor/composer', 'client/node_modules', '.runs', 'var'] as $path) {
                $target = $root.'/'.$path;
                Native::require(Native::canonical($target) === $target, 'Aliased local output refused: '.$path);
            }
            Native::require(
                Startup::up(
                    $this->installation,
                    [],
                    $this->prepareOutputs(...),
                    function (array $compose, callable $remountApi) use ($scriptHash): void {
                        $this->maintainApi($compose, $scriptHash, $remountApi);
                    }
                ) === 0,
                'Check the selected project services before retrying'
            );
        } catch (RuntimeException $error) {
            throw new RuntimeException('Runtime refresh: failed. '.$error->getMessage(), previous: $error);
        }
    }

    /**
     * Reads the currently attached branch
     */
    private function branch(): string
    {
        return $this->git(['symbolic-ref', '--quiet', '--short', 'HEAD']);
    }

    /**
     * Rejects changed, dirty, interrupted or actively owned checkouts
     */
    private function admit(string $branch, string $head): void
    {
        Native::require(
            ($branch === 'develop' || str_starts_with($branch, 'feature/'))
            && $this->branch() === $branch && $this->git(['rev-parse', '--verify', 'HEAD^{commit}']) === $head,
            'Use develop or a feature branch in the selected checkout; branch or revision changed'
        );
        $states = [
            'MERGE_HEAD', 'CHERRY_PICK_HEAD', 'REVERT_HEAD', 'rebase-merge', 'rebase-apply', 'sequencer', 'BISECT_START'
        ];
        foreach ($states as $state) {
            Native::require(!Native::exists($this->gitPath($state)), 'Finish the existing Git operation: '.$state);
        }
        Native::require(
            $this->git([
                '--no-optional-locks', 'status', '--porcelain=v1', '--untracked-files=all', '--ignore-submodules=none'
            ]) === '',
            'Selected checkout is dirty; preserve your edits and bring it to a clean state first'
        );
        // Build/Sync owner records do not always identify a checkout. Do not guess that an active owner is disjoint.
        $locks = glob($this->installation->main.'/.runs/build/TASK-*/active', GLOB_ERR);
        Native::require($locks === [], 'A Build or Sync coordinator owns an active lock; ask its owner first');
    }

    /**
     * Resolves an operation marker through native Git metadata
     */
    private function gitPath(string $name): string
    {
        return $this->git(['rev-parse', '--path-format=absolute', '--git-path', $name]);
    }

    /**
     * Runs Git without forwarding captured diagnostics
     *
     * @phpstan-param list<string> $arguments
     */
    private function git(array $arguments): string
    {
        return Native::text(['git', ...$arguments], $this->installation->checkout);
    }

    /**
     * Checks ancestry while distinguishing a negative result from a native error
     */
    private function ancestor(string $older, string $newer): bool
    {
        [$status] = Native::process(
            ['git', 'merge-base', '--is-ancestor', $older, $newer],
            $this->installation->checkout,
            capture: true
        );
        Native::require($status === 0 || $status === 1, 'Cannot check commit ancestry; inspect Git history');

        return $status === 0;
    }

    /**
     * Updates only stale development installs and client outputs
     */
    private function prepareOutputs(): void
    {
        $root = $this->installation->checkout;
        $state = $this->installation->outputPath($root.'/var/integrate');
        Native::require(Native::canonical($state) === $state, 'Integration output path is aliased');
        $composer = $this->fingerprint(['composer.json', 'composer.lock']);
        $receipt = $state.'/composer';
        if ($this->receipt($receipt) === $composer && $this->composerCurrent()) {
            echo "Composer dependencies: skipped (locked install is current)\n";
        } else {
            $this->command('Composer dependencies', [
                'bin/composer', 'install', '--no-interaction', '--prefer-dist', '--no-progress'
            ]);
            Native::require(
                $this->composerCurrent(),
                'Composer dependencies: failed. Check the installed packages and autoloader privately'
            );
            Native::writePrivate($receipt, $composer);
            echo "Composer dependencies: run (installed composer.lock)\n";
        }

        if ($this->frontendCurrent()) {
            echo "Client dependencies: skipped (locked install is current)\n";
        } else {
            // The existing client wrapper refuses replacement alongside active tooling.
            $this->command('Pause selected web tooling', ['bin/runtime', 'docker', 'compose', 'stop', 'web']);
            $this->command('Client dependencies', ['bin/client', 'setup']);
            echo "Client dependencies: run (installed package-lock.json)\n";
        }

        $client = $this->fingerprint([
            'bin/client', 'client/package.json', 'client/package-lock.json', 'client/tsconfig.json',
            'client/scripts', 'client/assets', 'client/src', 'packages/react'
        ]);
        $build = $this->installation->outputPath($root.'/var/client/build');
        $shared = $this->installation->outputPath($root.'/var/client/shared-react');
        Native::require(Native::canonical($shared) === $shared, 'Shared React output path is aliased');
        $artifactReceipt = $state.'/client.json';
        $saved = json_decode($this->receipt($artifactReceipt), true);
        if (
            ($saved['input'] ?? null) === $client && $this->recordsMatch($build, $saved['files'] ?? null)
            && is_string($saved['shared'] ?? null) && $this->outputDigest($shared) === $saved['shared']
        ) {
            echo "Client assets: skipped (inputs and output files are current)\n";

            return;
        }
        $this->command('Client assets', ['bin/client', 'build']);
        $report = json_decode(Native::read($this->installation->outputPath(
            $root.'/.runs/build/reports/client/build-artifacts.json'
        )), true, flags: JSON_THROW_ON_ERROR);
        Native::require(is_file($build.'/manifest.json'), 'Client assets: failed. Build manifest missing');
        $files = ['manifest.json' => hash_file('sha256', $build.'/manifest.json')];
        foreach ($report['outputs'] as $output) {
            $files[$output['name']] = $output['sha256'];
        }
        $sharedDigest = $this->outputDigest($shared);
        Native::require(
            $sharedDigest !== null && $this->recordsMatch($build, $files),
            'Client assets: failed. Browser or shared React build output is incomplete'
        );
        Native::writePrivate($artifactReceipt, Native::json([
            'input' => $client, 'files' => $files, 'shared' => $sharedDigest
        ]));
        echo "Client assets: run (built current assets)\n";
    }

    /**
     * Computes a fingerprint of all shared React package output files
     */
    private function outputDigest(string $directory): ?string
    {
        if (!is_dir($directory)) {
            return null;
        }
        $files = [];
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($entries as $path => $entry) {
            if ($entry->isLink() || (!$entry->isDir() && !$entry->isFile())) {
                return null;
            }
            if ($entry->isFile()) {
                $digest = hash_file('sha256', $path);
                if ($digest === false) {
                    return null;
                }
                $files[substr($path, strlen($directory) + 1)] = $digest;
            }
        }
        ksort($files, SORT_STRING);

        return $files === [] ? null : hash('sha256', Native::json($files));
    }

    /**
     * Checks locked packages and verifies the generated Composer bootstrap
     */
    private function composerCurrent(): bool
    {
        $root = $this->installation->checkout;
        $lock = json_decode(Native::read($root.'/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
        $installed = json_decode($this->receipt($root.'/vendor/composer/installed.json'), true);
        if (!is_file($root.'/vendor/autoload.php') || !is_array($installed['packages'] ?? null)) {
            return false;
        }
        $expect = [];
        foreach ([...$lock['packages'], ...$lock['packages-dev']] as $package) {
            $expect[$package['name']] = [
                $package['version'], $package['source']['reference'] ?? $package['dist']['reference'] ?? null
            ];
        }
        foreach ($installed['packages'] as $package) {
            $path = $package['install-path'] ?? null;
            $version = [$package['version'], $package['source']['reference'] ?? $package['dist']['reference'] ?? null];
            $hasPath = is_string($path) && is_dir($root.'/vendor/composer/'.$path);
            if (($expect[$package['name']] ?? null) !== $version || ($package['type'] !== 'metapackage' && !$hasPath)) {
                return false;
            }
            unset($expect[$package['name']]);
        }

        if ($expect !== []) {
            return false;
        }

        // The persistent tooling service may not have started; probe in its read-only PHP environment.
        $probe = <<<'PHP'
            use Composer\Autoload\ClassLoader;
            use Doctrine\DBAL\Tools\DsnParser;

            $loader = require '/app/vendor/autoload.php';
            exit($loader instanceof ClassLoader && class_exists(DsnParser::class) ? 0 : 1);
            PHP;
        [$status] = Native::process([
            'bin/runtime', 'docker', 'compose', 'run', '--rm', '--no-deps', '--pull', 'never', '-T',
            'web', 'php', '-r', $probe
        ], $root, capture: true);

        return $status === 0;
    }

    /**
     * Checks the client supplier’s install receipt and package inventory
     */
    private function frontendCurrent(): bool
    {
        $client = $this->installation->checkout.'/client';
        $receipt = json_decode($this->receipt($client.'/node_modules/.fight-install.json'), true);
        if (!is_array($receipt['hashes'] ?? null) || count($receipt['hashes']) !== 3) {
            return false;
        }
        foreach (['package.json', 'package-lock.json', 'node_modules/.package-lock.json'] as $file) {
            $path = $client.'/'.$file;
            if (!is_file($path) || hash_file('sha256', $path) !== ($receipt['hashes'][$file] ?? null)) {
                return false;
            }
        }

        [$status] = Native::process(['bin/client', 'versions'], $this->installation->checkout, capture: true);

        return $status === 0;
    }

    /**
     * Computes a digest of tracked build inputs in the clean checkout
     *
     * @phpstan-param list<string> $paths
     */
    private function fingerprint(array $paths): string
    {
        return hash('sha256', $this->git(['ls-tree', '-r', '--full-tree', 'HEAD', '--', ...$paths]));
    }

    /**
     * Reads a regular local receipt without following aliases
     */
    private function receipt(string $file): string
    {
        return is_file($file) && !is_link($file) ? Native::read($file) : '';
    }

    /**
     * Checks the built manifest, dependencies and all emitted asset bytes
     */
    private function recordsMatch(string $directory, mixed $records): bool
    {
        if (!is_array($records) || count($records) < 2 || !isset($records['manifest.json'])) {
            return false;
        }
        foreach ($records as $name => $hash) {
            if (
                !is_string($name) || preg_match('/\A[a-zA-Z0-9._-]+\z/', $name) !== 1
                || !is_file($directory.'/'.$name) || hash_file('sha256', $directory.'/'.$name) !== $hash
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Runs the refresh script through the selected running API CLI
     *
     * @phpstan-param list<string> $compose
     * @phpstan-param callable():void $remountApi
     */
    private function maintainApi(array $compose, string $scriptHash, callable $remountApi): void
    {
        $root = $this->installation->checkout;
        $env = Installation::environment($this->installation->isolated);
        $cli = [...$compose, '--profile', 'https', 'exec', '-T', 'https_php', 'php'];
        $files = ['scripts/integrate.php', 'cli-config.php', 'migrations.php'];
        $hashes = [
            $scriptHash, hash_file('sha256', $root.'/cli-config.php'), hash_file('sha256', $root.'/migrations.php')
        ];
        Native::require(!in_array(false, $hashes, true), 'API script mounts: failed. Check selected checkout files');
        // Git may replace a single-file bind's inode without changing the Compose model.
        $probe = <<<'PHP'
            foreach (array_slice($argv, 1) as $file) {
                echo (@hash_file('sha256', '/app/'.$file) ?: '-')."\n";
            }
            PHP;
        $command = [...$cli, '-r', $probe, ...$files];
        $expected = implode("\n", $hashes);
        $mounted = static fn (): string => Native::run($command, $root, $env, capture: true);
        if ($mounted() === $expected) {
            echo "API script mounts: skipped (selected files are current)\n";
        } else {
            $remountApi();
            Native::require(
                $mounted() === $expected,
                'API script mounts: failed. Check selected https_php binds before retrying'
            );
            echo "API script mounts: run (recreated selected https_php to refresh stale files)\n";
        }
        $model = Native::query([...$compose, '--profile', 'https', 'config', '--format', 'json'], $root, $env);
        $database = $model['services']['postgres']['environment']['POSTGRES_DB'] ?? null;
        Native::require(
            is_string($database) && $database !== '',
            'API prerequisites: failed. No selected development database'
        );
        [$exit, $output, $error] = Native::process([
            ...$cli, '/app/scripts/integrate.php', '--api', $database, $scriptHash
        ], $root, $env, capture: true);
        foreach (Native::lines(trim($output.$error)) as $line) {
            if (preg_match('/\A(API prerequisites|Schema|Seed data|Cache): (run|skipped|failed)[ .(]/', $line) === 1) {
                echo $line."\n";
            }
        }
        Native::require(
            $exit === 0,
            'API maintenance: failed. Check selected https_php CLI, script mount and database status'
        );
    }

    /**
     * Runs an owning host maintenance wrapper without emitting private diagnostics
     *
     * @phpstan-param list<string> $arguments
     */
    private function command(string $name, array $arguments): void
    {
        $root = $this->installation->checkout;
        [$exit] = Native::process($arguments, $root, capture: true);
        Native::require($exit === 0, "$name: failed (exit $exit). Check ./".implode(' ', $arguments).' privately');
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}
$arguments = $_SERVER['argv'] ?? [];
if (($arguments[1] ?? '') === '--api') {
    if (count($arguments) !== 4 || hash_file('sha256', __FILE__) !== $arguments[3]) {
        fwrite(STDERR, "API prerequisites: failed. Check the selected https_php script mount before retrying.\n");
        exit(1);
    }
    exit(integrateDatabase($arguments[2]));
}

require_once __DIR__.'/Runtime/autoload.php';

umask(0077);
try {
    $selector = $arguments[2] ?? null;
    Native::require(
        count($arguments) === 1
        || (count($arguments) === 3 && $arguments[1] === '--worktree' && str_starts_with((string) $selector, '/')),
        'Usage: bin/integrate [--worktree /absolute/registered/checkout]'
    );
    // Do not let an ambient index, Git directory, etc. redirect even the registration lookup.
    $root = dirname(__DIR__);
    foreach (Native::lines(Native::text(['git', 'rev-parse', '--local-env-vars'], $root)) as $key) {
        Native::require(getenv($key) === false, 'Clear checkout-overriding Git environment settings');
    }
    $installation = Installation::resolve($root, $selector);
    Native::require(
        $selector === null || $installation->checkout === $selector,
        'Selected worktree must match its exact registered path'
    );
    (new LocalIntegration($installation))->run();
} catch (RuntimeException $error) {
    fwrite(STDERR, 'Integration incomplete: '.$error->getMessage()."\n");
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "Integration incomplete: invalid runtime or maintenance result; inspect the selected checkout.\n");
    exit(1);
}
