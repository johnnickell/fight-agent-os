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
     * @phpstan-param array<string,mixed>|null $binding
     * @phpstan-param list<string> $arguments
     * @return array<string,mixed>
     */
    public function run(
        string $supplier,
        ?string $task,
        string $action,
        array &$completed,
        ?array $binding,
        array $arguments,
        bool $runtimeOnly
    ): array {
        $target = $this->target;
        $checkout = $target->checkout;
        $state = $target->state();
        // Prepared application runtimes keep their original setup and recovery owners.
        $prepared = $target->isolated ? (
            Native::exists($state.'/task.env') || Native::exists($state.'/down.json')
        ) : Native::exists($state.'/secrets/tooling.json');
        if ($action === 'up' || $action === 'exec' || $runtimeOnly) {
            Native::require(
                !Native::exists($state.'/domain-retirement.json') && !Native::exists($state.'/finish.json'),
                'Retirement is pending; repeat down on the original checkout'
            );
        }
        if ($action === 'exec' || $runtimeOnly) {
            Native::require(!$prepared && !$target->hasRecoveryLocator(), 'Use the original prepared runtime tools');
        }
        if ($action === 'up') {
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
        if ($action === 'down' && $target->isolated && ($prepared || $target->hasRecoveryLocator())) {
            Native::require(Teardown::down($target) === 0, 'Prepared runtime teardown incomplete');
            $completed[] = 'runtime_absent';

            return [];
        }
        $pinned = $target->verifyComposeDaemon();
        if (!$prepared && in_array($action, ['up', 'stop', 'down'], true)) {
            IngressPreview::clearIdentities($target);
        }
        if ($action === 'exec' && $target->isolated) {
            Native::require($pinned, 'No managed Compose allocation; use up on its owning installation');
        }
        if ($runtimeOnly) {
            Native::require(
                $target->hasRegisteredSource() && ($pinned || !$target->hasLocator())
                    && !Teardown::hasReservedBuilder($target),
                'Runtime-only teardown requires the original registered managed Compose assignment'
            );
            $this->containers(byCheckout: true);
        }
        $disposable = $action === 'down' && $target->isolated;
        if ($disposable) {
            $remaining = Teardown::remainingCompose($target);
            if ($remaining === null) {
                // Once retirement starts, its saved proof takes over from the binding pin.
                if ($pinned && $target->hasRegisteredSource() && !Native::exists($state.'/domain-retirement.json')) {
                    $target->verifyComposeBinding($binding);
                }
                $completed[] = 'runtime_absent';

                return [];
            }
            Native::require($pinned, 'Original Compose allocation missing; '.$remaining);
        }
        $environment = Installation::environment($prepared && $target->isolated) + [
            'COMPOSE_IGNORE_ORPHANS' => 'false', 'COMPOSE_REMOVE_ORPHANS' => 'false'
        ];
        $shared = !$target->isolated && Native::exists($checkout.'/var/local-ingress/main/ingress.yaml');
        $base = $prepared ? $target->compose($shared) : $this->command($action !== 'up');
        $inspect = $action === 'status' || $action === 'logs';
        $running = $this->containers(servicesOnly: $inspect);
        if ($base === []) {
            Native::require($action !== 'exec' && !$disposable && $running === [], 'Original Compose model missing');
            $completed[] = 'source_only';

            return match ($action) {
                'up'     => ['urls' => []],
                'status' => ['services' => []],
                default  => []
            };
        }
        $output = null;
        $profile = [];
        if (!$prepared && Native::exists($checkout.'/etc/local-tooling.json')) {
            $profile = IngressClient::profile($checkout);
        }
        if ($action === 'up') {
            $required = $profile['https_required'] ?? false;
            Native::require(is_bool($required), 'https_required must be true or false');
            if ($required || isset($profile['https_preview'])) {
                $binding = ProjectRetirement::lookup($supplier, $target, $task)['binding'];
                Native::require(
                    !$required || $binding !== null,
                    'Select an existing HTTPS binding before using this Compose model'
                );
                if ($binding !== null) {
                    IngressPreview::routes($profile, $binding);
                }
            }
        } elseif ($action === 'exec' || (!$inspect && $task === null && isset($profile['https_preview']))) {
            $binding = ProjectRetirement::lookup($supplier, $target, $task)['binding'];
        }
        if (!$inspect && !$prepared) {
            $target->verifyComposeBinding($binding);
        }
        $environment = $this->declaredEnvironment($profile, $binding, $output) + $environment;
        if ($inspect) {
            return $this->inspect($base, $environment, $action, $completed);
        }
        $command = [...$base, '--profile', '*'];
        if ($action === 'exec') {
            [$exit] = Native::process(
                [...$command, 'exec', '-T', '--', ...$arguments],
                $checkout,
                $environment,
                timeout: null
            );

            return ['exit' => $exit];
        }
        if ($action === 'up') {
            if ($target->isolated && !$pinned) {
                Native::require(!$target->hasLocator(), 'Resume the original checkout runtime or retirement tools');
                Teardown::requireAbsent($target);
            }
            if ($output !== null) {
                Native::mkdir($output);
            }
            IngressPreview::prepareIdentityMounts($target, $profile);
            $this->applicationStep($profile, 'startup', $base, $environment);
            if ($binding !== null) {
                Native::require(
                    ProjectRetirement::lookup($supplier, $target, $task)['binding'] === $binding
                        && IngressClient::profile($checkout) === $profile,
                    'Selected HTTPS binding or local tooling declaration changed during preparation'
                );
            }
            clearstatcache(true);
            Native::require($this->command(false) === $base, 'Selected Compose files changed during preparation');
            $model = Native::query([...$base, '--profile', '*', 'config', '--format=json'], $checkout, $environment);
            $this->checkResources($model, false);
            if ($target->isolated && !$pinned) {
                $daemon = Native::text(['docker', 'info', '--format', '{{.ID}}'], $checkout);
                Native::require($daemon !== '', 'Docker engine identity unavailable');
                $target->writeLocator(composeDaemon: $daemon, composeBinding: $binding);
            }

            return ['urls' => $this->start($supplier, $base, $model, $profile, $binding, $environment, $completed)];
        }
        if ($action === 'down' && !$prepared) {
            $model = Native::query([...$command, 'config', '--format=json'], $checkout, $environment);
            $this->checkResources($model, $disposable);
        }
        Native::run($action === 'stop' ? [...$command, 'stop'] : [
            ...$command, 'down', '--remove-orphans', ...($disposable ? ['--volumes', '--rmi', 'local'] : [])
        ], $checkout, $environment);
        if ($action === 'stop') {
            Native::require($this->containers(running: true) === [], 'Project containers still running');
            $completed[] = 'services_stopped';
        } elseif ($disposable) {
            $remaining = Teardown::remainingCompose($target);
            Native::require($remaining === null, $remaining ?? '');
            $completed[] = 'runtime_absent';
        } else {
            Native::require($this->containers() === [], 'Project containers still present');
            $completed[] = 'services_removed_data_retained';
        }

        return [];
    }

    /**
     * Checks native allocation and recovery evidence without starting or retiring resources
     */
    public function allocated(string $supplier, ?string $task): bool
    {
        $target = $this->target;
        if (Native::exists($target->state()) || Native::exists($target->cache())) {
            return true;
        }
        // An enrolled name can outlive its containers; still verify its original registry.
        ProjectRetirement::lookup($supplier, $target, $task);
        // Either label alone can reveal a conflict, even if another container matches both.
        $byProject = $this->containers();
        $byCheckout = $this->containers(byCheckout: true);
        if ($byProject !== [] || $byCheckout !== []) {
            return true;
        }
        Teardown::requireAbsent($target);

        return false;
    }

    /**
     * Starts project-owned services and connects only the verified checkout routes
     *
     * @phpstan-param list<string> $base
     * @phpstan-param array<string,mixed> $model
     * @phpstan-param array<string,mixed> $profile
     * @phpstan-param array<string,mixed>|null $binding
     * @phpstan-param array<string,string> $environment
     * @phpstan-param list<string> $completed
     * @return list<string>
     */
    private function start(
        string $supplier,
        array $base,
        array $model,
        array $profile,
        ?array $binding,
        array $environment,
        array &$completed
    ): array {
        $target = $this->target;
        $checkout = $target->checkout;
        $routes = $binding === null ? [] : IngressPreview::routes($profile, $binding);
        $profiles = [];
        if ($routes !== [] || IngressPreview::overlays($this->previewState()) !== []) {
            IngressPreview::checkModel($model);
        }
        foreach (IngressPreview::toolBackends($profile) as [$service]) {
            Native::require(
                empty($model['services'][$service]['ports']),
                'HTTPS tool backends must not publish host ports'
            );
        }
        foreach ($routes as [, [$service]]) {
            Native::require(isset($model['services'][$service]), 'Missing preview service: '.$service);
            if (isset($model['services'][$service]['profiles'][0])) {
                $profiles[$model['services'][$service]['profiles'][0]] = true;
            }
        }
        IngressPreview::withdraw($target, $this->previewState(), [...$base, '--profile', '*'], $environment, $routes);
        foreach (array_keys($profiles) as $composeProfile) {
            array_push($base, '--profile', $composeProfile);
        }
        Native::run([...$base, 'up', '--detach', '--wait', '--wait-timeout', '120'], $checkout, $environment);
        $completed[] = 'services_started';
        $this->applicationStep($profile, 'readiness', $base, $environment);
        $completed[] = 'services_ready';
        if ($binding === null) {
            return [];
        }
        Native::mkdir($this->previewState());
        $urls = IngressPreview::start(
            $supplier,
            $target,
            $binding['id'].':'.$binding['host'],
            $base,
            $environment,
            selectedBinding: $binding
        );
        $completed[] = 'https_verified';

        return $urls;
    }

    /**
     * Runs a project-owned startup or readiness command with the exact Compose prefix
     *
     * @phpstan-param array<string,mixed> $profile
     * @phpstan-param list<string> $base
     * @phpstan-param array<string,string> $environment
     */
    private function applicationStep(array $profile, string $step, array $base, array $environment): void
    {
        if (!array_key_exists($step, $profile)) {
            return;
        }
        $args = $profile[$step];
        Native::require(
            is_array($args) && array_is_list($args) && $args !== [] && $args[0] !== ''
                && $args === array_filter($args, static fn ($arg) => is_string($arg) && !str_contains($arg, "\0")),
            'Declare '.$step.' as a command argument list'
        );
        [$exit] = Native::process([...$args, ...$base], $this->target->checkout, $environment);
        Native::require($exit === 0, 'Project '.$step.' failed (exit '.$exit.'); see the command output above');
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
        // Let Compose read the checkout's .env on each call, including after startup generates it.
        $base = ['docker', 'compose', '--project-name', $target->project, '--project-directory', $checkout];
        $layers = [$checkout.'/'.reset($files), $checkout.'/compose.override.yaml', $checkout.'/compose.override.yml'];
        if ($includePreview) {
            array_push($layers, ...array_values(IngressPreview::overlays($state)));
        }
        foreach ($layers as $file) {
            if (Native::exists($file)) {
                Native::require(is_file($file) && realpath($file) === $file, 'Aliased Compose file: '.$file);
                array_push($base, '--file', $file);
            }
        }
        $env = $checkout.'/.env';
        Native::require(!Native::exists($env) || (is_file($env) && realpath($env) === $env), 'Aliased .env');

        return $base;
    }

    /**
     * Resolves project-owned Compose inputs for the exact selected checkout
     *
     * @phpstan-param array<string,mixed> $profile
     * @phpstan-param array<string,mixed>|null $binding
     * @return array<string,string>
     */
    private function declaredEnvironment(array $profile, ?array $binding, ?string &$output): array
    {
        $target = $this->target;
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
        $named = $binding['named_apps'] ?? [];
        $inputs = [
            '{project}'      => $target->project,
            '{checkout}'     => $target->checkout,
            '{primary_host}' => $binding['host'] ?? '',
            '{named_host}'   => reset($named) ?: ''
        ];
        $namedDeclarations = $profile['https_named_apps'] ?? [];
        if (isset($profile['https_named_app'])) {
            $namedDeclarations = [$profile['https_named_app']];
        }
        foreach (is_array($namedDeclarations) ? $namedDeclarations : [] as $declaration) {
            $slug = is_array($declaration) ? ($declaration['slug'] ?? null) : null;
            if (is_string($slug) && preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/D', $slug)) {
                $inputs['{named_host:'.$slug.'}'] = $named[$slug] ?? '';
            }
        }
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
    private function containers(bool $running = false, bool $servicesOnly = false, bool $byCheckout = false): array
    {
        $target = $this->target;
        $label = 'com.docker.compose.project';
        $filter = $byCheckout ? $label.'.working_dir='.$target->checkout : $label.'='.$target->project;
        $rows = Native::lines(Native::text([
            'docker', 'ps', ...($running ? [] : ['--all']), '--filter', 'label='.$filter,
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
                'docker', $kind, 'ls',
                ...($target->isolated ? ['--filter', 'name=^'.$target->project.'_'] : []), '--format',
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
