<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class ProjectCompose
 *
 * Runs Compose against one selected checkout
 */
final readonly class ProjectCompose
{
    /**
     * Constructs ProjectCompose
     *
     * Selects one native Compose project
     */
    public function __construct(private Installation $target)
    {
    }

    /**
     * Runs Compose and reports readiness, inspection or completed shutdown
     *
     * @phpstan-param list<string> $completed
     * @return array<string,mixed>
     */
    public function run(string $supplier, ?string $task, string $action, array &$completed): array
    {
        $target = $this->target;
        $checkout = $target->checkout;
        $state = $target->state();
        // Prepared application runtimes keep their original setup and recovery owners.
        $prepared = $target->isolated ? (
            Native::exists($state.'/task.env') || Native::exists($state.'/down.json')
        ) : Native::exists($state.'/secrets/tooling.json');
        if ($action === 'up') {
            Native::require(
                !Native::exists($state.'/domain-retirement.json') && !Native::exists($state.'/finish.json'),
                'Retirement is pending; repeat down on the original checkout'
            );
            if ($prepared) {
                Native::require($supplier === $target->main, 'Use the prepared runtime’s original ingress supplier');
                $urls = [];
                Native::require(
                    Startup::up($target, $task === null ? [] : ['--task' => $task], verifiedUrls: $urls) === 0,
                    'Prepared application startup incomplete'
                );
                $completed[] = 'runtime_ready';

                return ['urls' => $urls];
            }
        }
        if ($action === 'down' && $prepared && $target->isolated) {
            Native::require(Teardown::down($target) === 0, 'Prepared runtime teardown incomplete');
            $completed[] = 'runtime_absent';

            return [];
        }
        $pinned = $target->verifyComposeDaemon();
        $environment = Installation::environment($prepared && $target->isolated) + [
            'COMPOSE_IGNORE_ORPHANS' => 'false', 'COMPOSE_REMOVE_ORPHANS' => 'false'
        ];
        $shared = !$target->isolated && Native::exists($checkout.'/var/local-ingress/main/ingress.yaml');
        $base = $prepared ? $target->compose($shared) : $this->command($action !== 'up');
        $inspect = $action === 'status' || $action === 'logs';
        $running = $this->containers(servicesOnly: $inspect);
        $disposable = $action === 'down' && $target->isolated;
        if ($disposable) {
            $target->verifyTeardownIdentity();
        }
        if ($base === [] || ($disposable && !$pinned)) {
            Native::require($running === [], 'Original Compose model or allocation missing; services retained');
            if ($disposable) {
                Teardown::requireAbsent($target);
            }
            $completed[] = $disposable ? 'runtime_absent' : 'source_only';

            return match ($action) {
                'up'     => ['urls' => []],
                'status' => ['services' => []],
                default  => []
            };
        }
        $output = null;
        if (!$prepared) {
            $environment = $this->declaredEnvironment($output) + $environment;
        }
        if ($inspect) {
            return $this->inspect($base, $environment, $action, $completed);
        }
        $command = [...$base, '--profile', '*'];
        if ($action !== 'stop' && !$prepared) {
            $model = Native::query([...$command, 'config', '--format=json'], $checkout, $environment);
            $this->checkResources($model, $disposable);
        }
        if ($action === 'up') {
            if ($target->isolated && !$pinned) {
                Native::require(!$target->hasLocator(), 'Resume the original checkout runtime or retirement tools');
                Teardown::requireAbsent($target);
                $daemon = Native::text(['docker', 'info', '--format', '{{.ID}}'], $checkout);
                Native::require($daemon !== '', 'Docker engine identity unavailable');
                $target->writeLocator(composeDaemon: $daemon);
            }
            if ($output !== null) {
                Native::mkdir($output);
            }

            return ['urls' => $this->start($supplier, $task, $base, $model ?? [], $environment, $completed)];
        }
        Native::run($action === 'stop' ? [...$command, 'stop'] : [
            ...$command, 'down', '--remove-orphans', ...($disposable ? ['--volumes', '--rmi', 'local'] : [])
        ], $checkout, $environment);
        if ($action === 'stop') {
            Native::require($this->containers(running: true) === [], 'Project containers still running');
            $completed[] = 'services_stopped';
        } elseif ($disposable) {
            Teardown::requireAbsent($target);
            $completed[] = 'runtime_absent';
        } else {
            Native::require($this->containers() === [], 'Project containers still present');
            $completed[] = 'services_removed_data_retained';
        }

        return [];
    }

    /**
     * Starts project-owned services and connects only the verified checkout routes
     *
     * @phpstan-param list<string> $base
     * @phpstan-param array<string,mixed> $model
     * @phpstan-param array<string,string> $environment
     * @phpstan-param list<string> $completed
     * @return list<string>
     */
    private function start(
        string $supplier,
        ?string $task,
        array $base,
        array $model,
        array $environment,
        array &$completed
    ): array {
        $target = $this->target;
        $checkout = $target->checkout;
        $selection = ProjectRetirement::lookup($supplier, $target, $task);
        $binding = null;
        $profiles = [];
        if ($selection['state'] !== 'unenrolled') {
            $profile = IngressClient::profile($checkout);
            $labels = [];
            $needed = false;
            foreach (['https_preview', 'https_named_app'] as $key) {
                if ($key === 'https_named_app' && !isset($profile[$key])) {
                    continue;
                }
                [$service] = IngressPreview::backend($profile[$key] ?? null);
                Native::require(isset($model['services'][$service]), 'Missing preview service: '.$service);
                $label = $model['services'][$service]['labels']['io.fight.checkout'] ?? null;
                Native::require($label === null || $label === $checkout, 'Conflicting preview checkout label');
                $needed = $needed || $label === null;
                $labels[$service] = ['labels' => ['io.fight.checkout' => $checkout]];
                if (isset($model['services'][$service]['profiles'][0])) {
                    $profiles[$model['services'][$service]['profiles'][0]] = true;
                }
            }
            $state = $this->previewState();
            Native::mkdir($state);
            if ($needed) {
                Native::writePrivate($state.'/compose.override.yaml', Native::json(['services' => $labels])."\n");
                $base = $this->command(false);
            }
            $binding = DomainBinding::ensure($target, $task, false, $supplier);
            Native::require($binding !== null, 'Original ingress enrollment changed');
        }
        foreach (array_keys($profiles) as $profile) {
            array_push($base, '--profile', $profile);
        }
        Native::run([...$base, 'up', '--detach', '--wait', '--wait-timeout', '120'], $checkout, $environment);
        $completed[] = 'services_ready';
        if ($binding === null) {
            return [];
        }
        $urls = IngressPreview::start($supplier, $target, $binding['id'].':'.$binding['host'], $base, $environment);
        $completed[] = 'https_verified';

        return $urls;
    }

    /**
     * Reads selected status or logs without changing the runtime
     *
     * @phpstan-param list<string> $base
     * @phpstan-param array<string,string> $environment
     * @phpstan-param list<string> $completed
     * @return array<string,mixed>
     */
    private function inspect(array $base, array $environment, string $action, array &$completed): array
    {
        $base = [...$base, '--profile', '*'];
        $checkout = $this->target->checkout;
        if ($action === 'logs') {
            Native::run([...$base, 'logs', '--tail', '100'], $checkout, $environment);
            $completed[] = 'logs_read';

            return [];
        }
        $rows = Native::run([...$base, 'ps', '--all', '--format', 'json'], $checkout, $environment, capture: true);
        $json = str_starts_with($rows, '[') ? $rows : '['.implode(',', Native::lines($rows)).']';
        $completed[] = 'inspected';

        return ['services' => array_map(static fn (array $row): array => array_intersect_key(
            $row,
            array_flip(['Service', 'State', 'Health', 'ExitCode'])
        ), json_decode($json, true, flags: JSON_THROW_ON_ERROR))];
    }

    /**
     * Uses the same project, user files and generated overlay for every action
     *
     * @return list<string>
     */
    private function command(bool $includePreview): array
    {
        $target = $this->target;
        $checkout = $target->checkout;
        $files = array_filter(
            ['compose.yaml', 'compose.yml', 'docker-compose.yaml', 'docker-compose.yml'],
            static fn (string $name): bool => Native::exists($checkout.'/'.$name)
        );
        Native::require(count($files) <= 1, 'Ambiguous base Compose file');
        if ($files === []) {
            return [];
        }
        $state = $this->previewState();
        $env = Native::exists($checkout.'/.env') ? $checkout.'/.env' : '/dev/null';
        $base = ['docker', 'compose', '--project-name', $target->project, '--project-directory', $checkout,
            '--env-file', $env];
        $layers = [$checkout.'/'.reset($files), $checkout.'/compose.override.yaml', $checkout.'/compose.override.yml',
            $state.'/compose.override.yaml'];
        if ($includePreview) {
            array_push($layers, $state.'/ingress-preview/compose.json', $state.'/ingress-preview-app/compose.json');
        }
        foreach ($layers as $file) {
            if (Native::exists($file)) {
                Native::require(is_file($file) && realpath($file) === $file, 'Aliased Compose file: '.$file);
                array_push($base, '--file', $file);
            }
        }
        Native::require($env === '/dev/null' || (is_file($env) && realpath($env) === $env), 'Aliased .env');

        return $base;
    }

    /**
     * Resolves project-owned Compose inputs for the exact selected checkout
     *
     * @return array<string,string>
     */
    private function declaredEnvironment(?string &$output): array
    {
        $target = $this->target;
        if (!Native::exists($target->checkout.'/etc/local-tooling.json')) {
            return [];
        }
        $profile = IngressClient::profile($target->checkout);
        if (!array_key_exists('environment', $profile)) {
            return [];
        }
        $project = $profile['project'] ?? null;
        $declarations = $profile['environment'];
        Native::require(
            is_string($project) && preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', $project) === 1
                && is_array($declarations),
            'Invalid local tooling environment declaration'
        );
        // Project inputs must not alter Docker selection or the launcher environment.
        $prefix = strtoupper(str_replace('-', '_', $project)).'_';
        $environment = [];
        $inputs = ['{project}' => $target->project, '{checkout}' => $target->checkout];
        $resolve = [
            '{git_common}'     => static function () use ($target): string {
                $path = Native::text([
                    'git', 'rev-parse', '--path-format=absolute', '--git-common-dir'
                ], $target->checkout);
                Native::require(is_dir($path), 'Selected common Git directory is missing');
                WorktreeLayout::check($path);

                return $path;
            },
            '{runtime_output}' => static function () use ($target, &$output): string {
                $output = $target->outputPath($target->checkout.'/var');
                WorktreeLayout::check($output);

                return $output;
            }
        ];
        $placeholders = [...array_keys($inputs), ...array_keys($resolve)];
        foreach ($declarations as $key => $value) {
            Native::require(
                is_string($key) && str_starts_with($key, $prefix)
                    && preg_match('/^[A-Z][A-Z0-9_]*$/D', $key) === 1
                    && preg_match('/^(?:COMPOSE|DOCKER|DYLD|GIT|LD)_/', $key) === 0,
                'Invalid local tooling environment name; use the '.$prefix.' project prefix'
            );
            Native::require(
                is_string($value) && $value !== '' && !str_contains($value, "\0")
                    && strpbrk(str_replace($placeholders, '', $value), '{}') === false,
                'Invalid or missing local tooling environment value for '.$key
            );
            foreach ($resolve as $token => $resolveInput) {
                if (!isset($inputs[$token]) && str_contains($value, $token)) {
                    $inputs[$token] = $resolveInput();
                }
            }
            $environment[$key] = strtr($value, $inputs);
        }

        return $environment;
    }

    /**
     * Resolves the supplier’s selected preview state
     */
    private function previewState(): string
    {
        $target = $this->target;
        $state = $target->isolated ? $target->state() : $target->checkout.'/var/worktrees/'.$target->project;
        WorktreeLayout::check($state);

        return $state;
    }

    /**
     * Finds selected containers and refuses conflicting project or checkout labels
     *
     * @return list<string>
     */
    private function containers(bool $running = false, bool $servicesOnly = false): array
    {
        $target = $this->target;
        $label = 'com.docker.compose.project';
        $rows = Native::lines(Native::text([
            'docker', 'ps', ...($running ? [] : ['--all']), '--filter', 'label='.$label,
            ...($servicesOnly ? ['--filter', 'label=com.docker.compose.service'] : []),
            '--format', '{{.ID}}\t{{.Label "'.$label.'"}}\t{{.Label "'.$label.'.working_dir"}}'
        ], $target->main));
        $ids = [];
        foreach ($rows as $row) {
            [$id, $project, $checkout] = array_pad(explode("\t", $row, 3), 3, '');
            if ($checkout === $target->checkout || $project === $target->project) {
                Native::require(
                    $checkout === $target->checkout && $project === $target->project,
                    'Container conflicts with selected checkout or Compose project: '.$id
                );
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Checks native ownership before Compose changes or removes project resources
     *
     * @phpstan-param array<string,mixed> $model
     */
    private function checkResources(array $model, bool $disposable): void
    {
        $target = $this->target;
        foreach (['volume', 'network'] as $kind) {
            $owned = [];
            foreach ($model[$kind.'s'] ?? [] as $key => $resource) {
                if (!($resource['external'] ?? false)) {
                    $name = $resource['name'];
                    $private = $name === $target->project.'_'.$key && empty($resource['driver_opts'])
                        && ($kind !== 'volume' || ($resource['driver'] ?? 'local') === 'local');
                    Native::require(!$target->isolated || $private, 'Use external '.$kind.' for shared data: '.$key);
                    $owned[$name] = $key;
                }
            }
            $rows = Native::lines(Native::text([
                'docker', $kind, 'ls', '--format',
                '{{.Name}}\t{{.Label "com.docker.compose.project"}}\t{{.Label "com.docker.compose.'.$kind.'"}}'
            ], $target->main));
            foreach ($rows as $row) {
                [$name, $project, $key] = array_pad(explode("\t", $row, 3), 3, '');
                if (isset($owned[$name])) {
                    Native::require($project === $target->project && $owned[$name] === $key, 'Foreign: '.$name);
                    if ($disposable && $kind === 'volume') {
                        [$volume] = Native::query(['docker', 'volume', 'inspect', $name], $target->main);
                        $local = ($volume['Driver'] ?? null) === 'local' && empty($volume['Options']);
                        Native::require($local, 'Persistent volume retained: '.$name);
                    }
                } elseif ($disposable) {
                    Native::require($project !== $target->project, 'Unexpected project '.$kind.' retained: '.$name);
                }
            }
        }
    }
}
