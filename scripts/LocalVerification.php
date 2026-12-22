<?php

declare(strict_types=1);

namespace Tooling\Build;

use Fight\Runtime\Installation;
use Fight\Runtime\Native;
use Fight\Tooling\VerificationSelection;
use RuntimeException;
use Throwable;
use Tooling\Planning\PlanningPortfolio;

/**
 * Class LocalVerification
 *
 * Runs the local passes and validates their checkout-local evidence
 *
 * @phpstan-type Pass 'planning'|'php'|'frontend'|'browser_smoke'|'pi_harness'
 * @phpstan-type Inputs array{fingerprint: string, cacheable: bool}
 */
final class LocalVerification
{
    private const array COMMANDS = [
        'planning'      => ['./bin/planning-check'],
        'php'           => ['./bin/php-pass'],
        'frontend'      => ['./bin/client', 'check'],
        'browser_smoke' => ['./bin/browser-smoke', 'all'],
        'pi_harness'    => ['./bin/harness-check']
    ];

    private readonly BuildCache $hashes;
    private readonly string $evidence;
    private Installation $installation;

    /**
     * Constructs LocalVerification
     *
     * Resolves application runtime metadata only for passes that need it
     */
    public function __construct(private readonly string $root)
    {
        $this->hashes = new BuildCache($root);
        $this->evidence = $root.'/.runs/build/local-verification';
    }

    /**
     * Runs the selected checks and reports each pass independently
     *
     * @phpstan-param list<string> $excluded
     */
    public function run(?string $base, ?string $force, array $excluded): int
    {
        Native::mkdir($this->evidence);
        Native::require(Native::canonical($this->evidence) === $this->evidence, 'Aliased verification directory');
        $lock = fopen($this->evidence.'/lock', 'c');
        Native::require(is_resource($lock), 'Cannot open local verification lock');
        try {
            Native::require(flock($lock, LOCK_EX | LOCK_NB), 'Local verification is already running in this checkout');
            $selection = $base === null ? null : \scopeReport($base, null);
            $decisions = $selection['passes'] ?? [];
            $decisions['browser_smoke'] = $decisions['frontend']['browser_smoke'] ?? null;
            $comparison = $base === null ? 'explicit full selection' : ($selection['comparison_base'] ?? 'unknown');
            printf("Comparison base: %s\n", $comparison);
            $selected = [];
            foreach (array_keys(self::COMMANDS) as $pass) {
                $selected[$pass] = $base === null || ($decisions[$pass]['selected'] ?? true);
                printf(
                    "%s: %s — %s\n",
                    self::label($pass),
                    $selected[$pass] ? 'selected' : 'not affected',
                    $decisions[$pass]['reason'] ?? 'Explicit full selection'
                );
                if ($selected[$pass] && in_array($pass, $excluded, true)) {
                    printf("%s: excluded by operator — not checked\n", self::label($pass));
                    $selected[$pass] = false;
                }
            }
            Native::require(
                $force === null || $force === 'all' || ($selected[$force] ?? false),
                'The requested forced pass is not selected; use --full if necessary'
            );
            foreach ($selected as $pass => $enabled) {
                if ($enabled && $this->forced($pass, $force)) {
                    $this->invalidate($pass);
                }
            }
            $success = true;
            if (($selection['planning_only'] ?? false) && $selected['planning']) {
                $success = VerificationSelection::whitespace($comparison, $selection['candidate'], pending: true);
                if ($success) {
                    echo "Planning whitespace: passed\n";
                } else {
                    fwrite(STDERR, "Planning whitespace: failed\n");
                }
            }
            $frontend = true;
            $verified = [];
            foreach (self::COMMANDS as $pass => $command) {
                if (!$selected[$pass]) {
                    continue;
                }
                if ($pass === 'browser_smoke' && !$frontend) {
                    fwrite(STDERR, "frontend/browser_smoke: blocked by unsuccessful frontend checks\n");
                    continue;
                }
                try {
                    if ($pass !== 'planning') {
                        $this->installation ??= Installation::resolve($this->root, implicit: true);
                    }
                    $verified[$pass] = $this->verify($pass, $command, $selection, $this->forced($pass, $force));
                } catch (Throwable $error) {
                    $success = false;
                    $frontend = $frontend && $pass !== 'frontend';
                    fwrite(STDERR, self::label($pass).': failed — '.$error->getMessage()."\n");
                }
            }
            if ($base !== null && \scopeReport($base, null) !== $selection) {
                fwrite(STDERR, "Verification scope changed during execution; rerun on stable source.\n");

                return 1;
            }
            foreach ($verified as $pass => $result) {
                $inputs = $result['inputs'];
                $unchanged = $this->inputs($pass) === $inputs;
                if ($unchanged) {
                    if (isset($result['uncachedArtifacts'])) {
                        $unchanged = $this->artifacts($pass) === $result['uncachedArtifacts'];
                    } else {
                        $unchanged = $this->reusable($pass, $inputs['fingerprint']);
                    }
                }
                if (!$unchanged) {
                    $this->invalidate($pass);
                    throw new RuntimeException(self::label($pass).' evidence changed before verification finished');
                }
            }

            if ($excluded !== []) {
                printf(
                    "Local verification %s for the remaining selection only; exclusions are not passing evidence.\n",
                    $success ? 'completed' : 'failed'
                );
            }

            return $success ? 0 : 1;
        } finally {
            fclose($lock);
        }
    }

    /**
     * Returns the display name for a pass or the Frontend smoke lane
     */
    private static function label(string $pass): string
    {
        return $pass === 'browser_smoke' ? 'frontend/browser_smoke' : $pass;
    }

    /**
     * Calculates input stability and whether runtime identity is sufficient for reuse
     *
     * @phpstan-param Pass $pass
     * @phpstan-return Inputs
     */
    private function inputs(string $pass): array
    {
        $root = $this->root;
        $paths = VerificationSelection::records(
            VerificationSelection::git(['ls-files', '-z', '--cached', '--others', '--exclude-standard'])
        );
        Native::require($paths !== null, 'Cannot establish source input inventory');
        if ($pass === 'php' || $pass === 'browser_smoke') {
            $paths = [...$paths, ...PhpSourceInventory::paths($root)];
        }
        if (in_array($pass, ['frontend', 'browser_smoke', 'pi_harness'], true)) {
            $ignored = \scopeIgnoredClientAndHarnessPaths();
            Native::require($ignored !== null, 'Cannot establish ignored client and Harness source inputs');
            $paths = [...$paths, ...$ignored];
        }
        $planning = $pass === 'planning' ? new PlanningPortfolio($root) : null;
        if ($planning !== null) {
            $paths = [...$paths, ...$planning->markdownPaths()];
        }
        $records = [];
        foreach (array_unique($paths) as $path) {
            $owners = \scopeOwners($path, forSelection: false);
            if ($owners === [] || in_array($pass, $owners, true)) {
                $records[$path] = Native::exists($root.'/'.$path) ? $this->hashes->tree($root.'/'.$path) : null;
            }
        }
        ksort($records, SORT_STRING);
        if ($pass === 'browser_smoke') {
            Native::require(
                is_file($this->path('var/client/check/production/manifest.json')),
                'HTTPS smoke needs the checked Frontend bundle: var/client/check/production/manifest.json'
            );
        }
        [$tool, $cacheable] = match ($pass) {
            'planning' => [Native::text(['./bin/planning-check', '--identity'], $root), true],
            'pi_harness' => [$this->dockerImage($this->installation->project.'-pi-harness'), true],
            'frontend' => [$this->dockerImage(Native::text(['./bin/runtime', 'image-name', 'client-browser'], $root)),
                true],
            'php' => [$this->services(['web', 'postgres_test']), true],
            'browser_smoke' => $this->browserRuntime()
        };
        Native::require($tool !== '', 'Cannot establish verification tool identity');
        $extras = match ($pass) {
            'planning' => [],
            'php' => ['vendor', 'var/openapi', 'var/validations'],
            'frontend' => ['client/node_modules'],
            'pi_harness' => ['harness/pi/node_modules', 'harness/pi/vendor/pi-subagents/node_modules'],
            'browser_smoke' => ['vendor', 'client/node_modules', 'var/client/check/production', 'var/validations',
                'var/browser-smoke/envelope.json']
        };
        foreach ($extras as $path) {
            $resolved = $this->path($path);
            Native::require(
                Native::exists($resolved),
                'Missing verification input '.$path.'; see docs/engineering/BUILD.md'
            );
            // The shared npm package link reaches generated dist; it is an output, not a client input.
            $records[$path] = $this->hashes->tree(
                $resolved,
                project: $path === 'client/node_modules',
                smoke: $pass === 'browser_smoke'
            );
        }
        if ($planning !== null) {
            // A local Markdown link can break even if its source record did not change.
            clearstatcache();
            $records['planning-link-targets'] = $planning->markdownLinkState();
            $records['planning-ignore'] = VerificationSelection::git(['check-ignore', '.runs/planning-check']);
        }
        if ($pass === 'browser_smoke' && Native::exists($this->path('var/browser-smoke/rootCA.pem'))) {
            $records['browser-ca'] = $this->hashes->tree($this->path('var/browser-smoke/rootCA.pem'));
        }

        return [
            'fingerprint' => hash('sha256', Native::json([$pass, PHP_VERSION, $tool, $records])),
            'cacheable'   => $cacheable
        ];
    }

    /**
     * Calculates artifact digests through the actual owning wrapper's output mounts
     *
     * @return array<string,string>
     */
    private function artifacts(string $pass, ?string $runId = null): array
    {
        $paths = match ($pass) {
            'php' => ['.runs/build/reports/backend/unit-coverage.json', '.runs/build/reports/backend/junit-unit.xml',
                '.runs/build/reports/backend/junit-integration.xml', '.runs/build/reports/backend/junit-functional.xml',
                '.runs/build/reports/backend/junit-postgres.xml', '.runs/build/reports/backend/unit-coverage.php'],
            'frontend' => ['.runs/build/reports/client', '.runs/build/reports/client/catalog-evidence/receipt.json',
                '.runs/build/reports/client/coverage/coverage-summary.json', 'var/client/check/production',
                'var/client/check/production/manifest.json', 'var/client/shared-react',
                'var/client/shared-react/account.js', 'var/client/shared-react/controls.js',
                'var/client/shared-react/styles.css'],
            'browser_smoke' => ['.runs/build/reports/browser-smoke/summary.json'],
            default => []
        };
        $result = [];
        foreach ($paths as $path) {
            $resolved = $this->path($path);
            Native::require(Native::exists($resolved), 'Required '.$pass.' artifact missing: '.$path);
            if ($pass === 'browser_smoke') {
                Native::require(is_file($resolved) && !is_link($resolved), 'The browser report is not a regular file');
            }
            if (str_ends_with($path, '.json')) {
                $bytes = Native::read($resolved);
                $document = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
                Native::require(is_array($document) && $document !== [], 'Empty verification artifact: '.$path);
                if ($pass === 'browser_smoke') {
                    require_once __DIR__.'/browser_smoke_report.php';
                    $envelope = json_decode(
                        Native::read($this->path('var/browser-smoke/envelope.json')),
                        true,
                        flags: JSON_THROW_ON_ERROR
                    );
                    Native::require(is_array($envelope), 'The browser envelope is invalid');
                    BrowserSmokeReport::validate($document, $envelope, $runId);
                    // Bind the receipt to the exact bytes we validated, not a second file read.
                    $result[$path] = hash('sha256', $bytes);
                    continue;
                }
            }
            $result[$path] = $this->hashes->tree($resolved);
        }

        return $result;
    }

    /**
     * Returns true only for a complete, matching success with retained evidence
     */
    private function reusable(string $pass, string $fingerprint): bool
    {
        try {
            $path = $this->evidence.'/'.$pass.'.json';
            if (!is_file($path) || is_link($path)) {
                return false;
            }
            $receipt = json_decode(Native::read($path), true, flags: JSON_THROW_ON_ERROR);

            return ($receipt['schema'] ?? null) === 1 && ($receipt['pass'] ?? null) === $pass
                && ($receipt['command'] ?? null) === self::COMMANDS[$pass]
                && ($receipt['exit'] ?? null) === 0 && ($receipt['inputs'] ?? null) === $fingerprint
                && ($receipt['log_sha256'] ?? null) === $this->hashes->tree($this->evidence.'/'.$pass.'.log')
                && ($receipt['artifacts'] ?? null) === $this->artifacts($pass);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Runs or reuses a selected pass and keeps its evidence for the final stability check
     *
     * @phpstan-param Pass $pass
     * @phpstan-param list<string> $command
     * @phpstan-param array<string,mixed>|null $selection
     * @phpstan-return array{inputs: Inputs, uncachedArtifacts?: array<string,string>}
     */
    private function verify(string $pass, array $command, ?array $selection, bool $forced): array
    {
        $start = hrtime(true);
        $receipt = $this->evidence.'/'.$pass.'.json';
        try {
            $inputs = $this->inputs($pass);
        } catch (Throwable $error) {
            $this->invalidate($pass);
            throw $error;
        }
        $fingerprint = $inputs['fingerprint'];
        if ($inputs['cacheable'] && !$forced && $this->reusable($pass, $fingerprint)) {
            printf("%s: reused (%.2fs) — %s\n", self::label($pass), (hrtime(true) - $start) / 1e9, $receipt);

            return ['inputs' => $inputs];
        }
        $this->invalidate($pass);
        $reason = $forced ? 'forced fresh' : 'no matching successful evidence';
        if (!$inputs['cacheable']) {
            $reason = 'shared HTTPS supplier identity unavailable; reuse disabled';
        }
        printf("%s: running %s (%s)\n", self::label($pass), implode(' ', $command), $reason);
        $log = $this->evidence.'/'.$pass.'.log';
        $runId = $pass === 'browser_smoke' ? bin2hex(random_bytes(16)) : null;
        $exit = $this->execute($runId === null ? $command : [...$command, '--run-id', $runId], $log);
        Native::require($exit === 0, 'Owning command exited '.$exit.'; see '.$log);
        Native::require($this->inputs($pass) === $inputs, 'Inputs changed while checks ran; see '.$log);
        $artifacts = $this->artifacts($pass, $runId);
        if (!$inputs['cacheable']) {
            printf(
                "%s: ran (%.2fs; no reusable receipt) — %s\n",
                self::label($pass),
                (hrtime(true) - $start) / 1e9,
                $log
            );

            return ['inputs' => $inputs, 'uncachedArtifacts' => $artifacts];
        }
        Native::writePrivate($receipt, Native::json([
            'schema'      => 1,
            'pass'        => $pass,
            'exit'        => 0,
            'inputs'      => $fingerprint,
            'candidate'   => VerificationSelection::commit('HEAD'),
            'selection'   => $selection['comparison_base'] ?? null,
            'finished_at' => gmdate(DATE_ATOM),
            'seconds'     => round((hrtime(true) - $start) / 1e9, 2),
            'command'     => $command,
            'log_sha256'  => $this->hashes->tree($log),
            'artifacts'   => $artifacts
        ], JSON_PRETTY_PRINT)."\n");
        printf("%s: ran (%.2fs) — %s\n", self::label($pass), (hrtime(true) - $start) / 1e9, $receipt);

        return ['inputs' => $inputs];
    }

    /**
     * Streams and retains the owning command output without a shell pipeline masking its status
     *
     * @phpstan-param list<string> $command
     */
    private function execute(array $command, string $path): int
    {
        Native::require(
            !is_link($path) && (!Native::exists($path) || is_file($path)),
            'Aliased or special verification log refused'
        );
        $log = fopen($path, 'wb');
        Native::require(is_resource($log), 'Cannot open verification log');
        try {
            // The shell only joins output streams and replaces itself with the owning command.
            $argv = ['sh', '-c', 'exec "$@" 2>&1', 'verification', ...$command];
            $streams = [STDIN, ['pipe', 'w'], ['file', '/dev/null', 'w']];
            $process = proc_open($argv, $streams, $pipes, $this->root);
            Native::require(is_resource($process), 'Cannot start owning command');
            try {
                while (($chunk = fread($pipes[1], 8192)) !== false && $chunk !== '') {
                    fwrite(STDOUT, $chunk);
                    Native::require(fwrite($log, $chunk) === strlen($chunk), 'Cannot retain verification log');
                }
                Native::require(feof($pipes[1]) && fflush($log), 'Incomplete verification log');
            } finally {
                fclose($pipes[1]);
                $exit = proc_close($process);
            }

            return $exit;
        } finally {
            fclose($log);
        }
    }

    /**
     * Invalidates success before running the owner, including forced attempts
     */
    private function invalidate(string $pass): void
    {
        foreach (['.json', '.json.tmp'] as $suffix) {
            $path = $this->evidence.'/'.$pass.$suffix;
            Native::require(!Native::exists($path) || unlink($path), 'Cannot invalidate receipt for '.$pass);
        }
    }

    /**
     * Resolves a project-relative input or output through the selected runtime mounts
     */
    private function path(string $relative): string
    {
        return $this->installation->outputPath($this->installation->checkout.'/'.$relative);
    }

    /**
     * Reads the immutable ID of the prepared tool image without pulling it
     */
    private function dockerImage(string $name): string
    {
        return Native::text(
            ['./bin/runtime', 'docker', 'image', 'inspect', '--format', '{{.Id}}', $name],
            $this->installation->checkout
        );
    }

    /**
     * Reads the active smoke route and whether its supplier can be fingerprinted for reuse
     *
     * @return array{string,bool}
     */
    private function browserRuntime(): array
    {
        $envelope = $this->path('var/browser-smoke/envelope.json');
        Native::require(is_file($envelope), 'Missing HTTPS smoke setup; see docs/engineering/BROWSER_SMOKE.md');
        $metadata = json_decode(
            Native::read($envelope),
            true,
            flags: JSON_THROW_ON_ERROR
        );
        if (($metadata['topology'] ?? null) === 'private-direct-nginx') {
            $gateway = $this->directBrowserRoute($metadata);
            $cacheable = true;
            $gatewayConfigPath = $this->path('var/browser-smoke/direct.conf');
            $services = ['web', 'postgres_test', 'mailcatcher'];
        } else {
            $ingress = $this->installation->main.'/var/local-ingress';
            [$gateway, $cacheable] = $this->sharedBrowserRoute($metadata, $ingress);
            $state = $this->installation->isolated ? $this->installation->state() : $ingress.'/main';
            $gatewayConfigPath = $state.'/gateway/default.conf';
            $services = ['web', 'postgres_test', 'mailcatcher', 'https'];
        }
        Native::require(
            hash('sha256', Native::read($gatewayConfigPath)) === ($metadata['gateway_sha256'] ?? null),
            'The selected browser gateway configuration changed; rerun ./bin/browser-smoke setup'
        );

        return [$this->services($services)."\n".$gateway, $cacheable];
    }

    /**
     * Qualifies the private gateway on the selected Compose network using Chromium's bundled public CA
     *
     * @param array<string,mixed> $metadata
     */
    private function directBrowserRoute(array $metadata): string
    {
        $root = $this->installation->checkout;
        $project = $this->installation->project;
        $network = $project.'_default';
        $gatewayContainerId = $this->singleContainer([
            'name=^/'.$project.'-browser-https$', 'network='.$network,
            'label=com.docker.compose.project='.$project, 'label=com.docker.compose.service=browser_https'
        ]);
        $format = implode('', [
            '{{if and .State.Running (eq (len .NetworkSettings.Networks) 1)}}',
            '{{.Config.Hostname}}{{println}}{{(index .NetworkSettings.Networks "'.$network.'").IPAddress}}',
            '{{println}}{{.Id}} {{.Image}} {{.State.StartedAt}}{{end}}'
        ]);
        $binding = Native::lines(Native::text([
            './bin/runtime', 'docker', 'inspect', '--format', $format, $gatewayContainerId
        ], $root));
        [$hostname, $address, $identity] = array_pad($binding, 3, '');
        $publicCaContents = $metadata['public_ca'] ?? null;
        $origin = 'https://localhost:18443';
        Native::require(
            ($metadata['origin'] ?? null) === $origin && ($metadata['address'] ?? null) === $address
            && filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            && preg_match('/\A[0-9a-f]{12}\z/', $hostname) === 1 && $identity !== ''
            && is_string($publicCaContents) && !str_contains($publicCaContents, 'PRIVATE KEY')
            && hash('sha256', $publicCaContents) === ($metadata['ca_sha256'] ?? null),
            'Cannot qualify the private browser origin, address, CA or gateway; rerun ./bin/browser-smoke setup'
        );
        $leaf = $this->browserLeaf($origin, 'localhost:18443:'.$address, $hostname, $publicCaContents);

        return Native::json([$identity, $leaf]);
    }

    /**
     * Checks the live shared route before separately qualifying its supplier for reuse
     *
     * @param array<string,mixed> $metadata
     *
     * @return array{string,bool}
     */
    private function sharedBrowserRoute(array $metadata, string $ingress): array
    {
        $root = $this->installation->checkout;
        $model = json_decode(Native::read($ingress.'/compose.json'), true, flags: JSON_THROW_ON_ERROR);
        $mode = $model['x-fight-front-door'] ?? null;
        Native::require(
            ($model['x-fight-owner'] ?? null) === $this->installation->main
            && in_array($mode, ['independent', 'external', 'herd'], true)
            && ($metadata['topology'] ?? null) === $mode.'-front-door/shared-ingress/task-nginx',
            'Cannot qualify the prepared shared HTTPS front door'
        );
        $dockerArguments = ['./bin/runtime', 'docker'];
        $gatewayContainerId = $this->singleContainer([
            'label=com.docker.compose.project='.$this->installation->project,
            'label=com.docker.compose.service=https', 'network=fight-local-ingress'
        ]);
        $bindingFormat = implode('', [
            '{{.Config.Hostname}}',
            '{{range .Config.Env}}{{if eq (index (split . "=") 0) "VIRTUAL_HOST"}}{{println}}{{.}}{{end}}{{end}}'
        ]);
        $binding = Native::lines(Native::text([
            ...$dockerArguments, 'inspect', '--format', $bindingFormat, $gatewayContainerId
        ], $root));
        $hostname = $binding[0] ?? '';
        $origin = $metadata['origin'] ?? null;
        $address = $metadata['address'] ?? null;
        $hostAddresses = Native::text([
            ...$dockerArguments, 'compose', 'exec', '-T', 'web', 'getent', 'ahostsv4', 'host.docker.internal'
        ], $root);
        $caPath = $this->path('var/browser-smoke/rootCA.pem');
        Native::require(
            is_string($origin) && preg_match('~\\Ahttps://([a-z0-9][a-z0-9.-]*[a-z0-9])\\z~', $origin, $name) === 1
            && $binding === [$hostname, 'VIRTUAL_HOST='.$name[1]]
            && filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            && $address === explode(' ', $hostAddresses, 2)[0]
            && preg_match('/\\A[0-9a-f]{12}\\z/', $hostname) === 1
            && hash('sha256', Native::read($caPath)) === ($metadata['ca_sha256'] ?? null),
            'Cannot qualify the prepared browser origin, address, CA or gateway; rerun ./bin/browser-smoke setup'
        );
        $leaf = $this->browserLeaf($origin, $name[1].':443:'.$address, $hostname);

        $identities = null;
        if ($mode !== 'herd') {
            try {
                $identities = $this->sharedSuppliers($mode);
            } catch (RuntimeException) {
                // Supplier discovery is only needed for reuse; the owner checks TLS and fixture readiness freshly.
            }
        }

        $identity = Native::json([$identities, $this->hashes->tree($ingress.'/compose.json'), $leaf]);

        return [$identity, $identities !== null];
    }

    /**
     * Identifies the supported Compose suppliers for shared smoke reuse
     *
     * @return list<string>
     */
    private function sharedSuppliers(string $mode): array
    {
        $root = $this->installation->checkout;
        $dockerArguments = ['./bin/runtime', 'docker'];
        $supplierContainerIds = [];
        foreach (['nginx', 'docker-gen'] as $service) {
            $supplierContainerIds[] = $this->singleContainer([
                'label=com.docker.compose.project=fight-local-ingress',
                'label=io.fight.ingress.owner='.$this->installation->main,
                'label=com.docker.compose.service='.$service
            ]);
        }
        if ($mode === 'external') {
            $frontDoors = Native::lines(Native::run([
                ...$dockerArguments, 'ps', '--filter', 'network=fight-local-ingress', '--format', '{{.ID}} {{.Ports}}'
            ], $root, capture: true, timeout: 20));
            $frontDoorListeners = [];
            foreach ($frontDoors as $candidate) {
                if (preg_match('/^([0-9a-f]+) .*\\b127\\.0\\.0\\.1:443->\\d+\\/tcp\\b/', $candidate, $match) === 1) {
                    $frontDoorListeners[] = $match[1];
                }
            }
            Native::require(
                count($frontDoorListeners) === 1,
                'Cannot identify the external HTTPS listener on the ingress network'
            );
            $supplierContainerIds[] = $frontDoorListeners[0];
        }
        $identityFormat = implode('', [
            '{{if and .State.Running (or (not (index .State "Health")) (eq .State.Health.Status "healthy"))}}',
            '{{.Id}} {{.Image}} {{.State.StartedAt}}{{else}}unavailable{{end}}'
        ]);
        $identities = Native::lines(Native::run([
            ...$dockerArguments, 'inspect', '--format', $identityFormat, ...$supplierContainerIds
        ], $root, capture: true, timeout: 20));
        Native::require(
            count($identities) === count($supplierContainerIds) && !in_array('unavailable', $identities, true),
            'The shared HTTPS suppliers are not ready'
        );

        return $identities;
    }

    /**
     * Requires live HTTPS with the expected name, pinned address, explicit public CA and selected gateway response
     */
    private function browserLeaf(
        string $origin,
        string $resolve,
        string $hostname,
        ?string $publicCaContents = null
    ): string {
        $caPath = $publicCaContents === null ? '/app/var/browser-smoke/rootCA.pem' : '/dev/stdin';
        [$exit, $peer] = Native::process([
            './bin/runtime', 'docker', 'compose', 'exec', '-T', 'web', 'curl', '--disable',
            '--silent', '--show-error', '--fail', '--noproxy', '*', '--connect-timeout', '3', '--max-time', '6',
            '--cacert', $caPath, '--capath', '/dev/null', '--resolve', $resolve,
            '--write-out', "\n%{http_code}\n%{certs}", $origin.'/__fight_browser_smoke_gateway'
        ], $this->installation->checkout, capture: true, input: $publicCaContents, timeout: 20);
        Native::require($exit === 0, 'Live TLS probe failed (exit '.$exit.'); check the selected smoke gateway');
        $certificatePattern = '~-----BEGIN CERTIFICATE-----\\s*([A-Za-z0-9+/=\\s]+)-----END CERTIFICATE-----~';
        Native::require(
            str_starts_with($peer, $hostname."\n200\n") && preg_match($certificatePattern, $peer, $leaf) === 1,
            'Cannot verify the live browser route and served leaf for the selected gateway'
        );

        return hash('sha256', (string) preg_replace('/\\s+/', '', $leaf[1]));
    }

    /**
     * Requires exactly one live container matching the native ownership filters
     *
     * @phpstan-param list<string> $filters
     */
    private function singleContainer(array $filters): string
    {
        $dockerArguments = ['./bin/runtime', 'docker', 'ps', '-q'];
        foreach ($filters as $filter) {
            array_push($dockerArguments, '--filter', $filter);
        }
        $ids = Native::lines(Native::run($dockerArguments, $this->installation->checkout, capture: true, timeout: 20));
        Native::require(count($ids) === 1, 'Cannot identify a unique live HTTPS supplier');

        return $ids[0];
    }

    /**
     * Reads live owning service identities, including recreated containers and their tool images
     *
     * @phpstan-param list<string> $services
     */
    private function services(array $services): string
    {
        $root = $this->installation->checkout;
        $raw = Native::text([
            './bin/runtime', 'docker', 'compose', 'ps', '--status', 'running', '--format', '{{.Service}} {{.ID}}',
            ...$services
        ], $root);
        $ids = [];
        foreach (Native::lines($raw) as $line) {
            [$service, $id] = array_pad(explode(' ', $line, 2), 2, '');
            Native::require(
                $service !== '' && preg_match('/\A[0-9a-f]{12,64}\z/', $id) === 1 && !isset($ids[$service]),
                'Cannot identify the selected Compose services'
            );
            $ids[$service] = $id;
        }
        foreach ($services as $service) {
            Native::require(
                isset($ids[$service]),
                'Prepare the selected Compose '.$service.' service'
            );
        }
        ksort($ids, SORT_STRING);

        return Native::text([
            './bin/runtime', 'docker', 'inspect', '--format', '{{.Id}} {{.Image}}', ...array_values($ids)
        ], $root);
    }

    /**
     * Determines whether the requested force applies to the selected pass or smoke
     */
    private function forced(string $pass, ?string $force): bool
    {
        return $force === 'all' || $force === $pass || ($force === 'frontend' && $pass === 'browser_smoke');
    }
}
