<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class ProjectCompose
 *
 * Runs explicit Compose models without managing shared infrastructure
 */
final readonly class ProjectCompose
{
    /**
     * Constructs ProjectCompose
     *
     * Constructs the selected Compose workflow
     */
    public function __construct(private Installation $target, private bool $firstParty)
    {
    }

    /**
     * Runs non-retirement actions and returns only verified URLs after startup
     *
     * @phpstan-param list<string> $completed
     * @return array<string,mixed>
     */
    public function act(string $supplier, ?string $task, string $action, array &$completed): array
    {
        $target = $this->target;
        $checkout = $target->checkout;
        if ($action === 'up' && $target->isolated) {
            Native::require(
                !Native::exists($target->state().'/domain-retirement.json')
                && !Native::exists($target->state().'/finish.json'),
                'Retirement is pending; repeat down on the original checkout before starting another environment'
            );
        }
        if ($action === 'up' && $this->firstParty) {
            $urls = [];
            Native::require(
                Startup::up($target, $task === null ? [] : ['--task' => $task], verifiedUrls: $urls) === 0,
                'Original application startup incomplete'
            );
            $completed[] = 'runtime_ready';

            return ['urls' => $urls];
        }
        if (!$this->firstParty) {
            $target->verifyComposeDaemon();
        }
        $environment = $this->firstParty ? Installation::environment($target->isolated) : null;
        $base = $this->command();
        if ($base === []) {
            Native::require(
                $action !== 'stop' || !$this->hasResources(),
                'Original Compose files missing; services retained'
            );
            $completed[] = 'source_only';

            return ['urls' => []];
        }
        if ($action === 'up') {
            $profile = is_file($checkout.'/etc/local-tooling.json') ? IngressClient::profile($checkout) : [];
            $lookup = ProjectRetirement::lookup($supplier, $target);
            $preview = isset($profile['https_preview']) && $lookup['state'] !== 'unenrolled';
            Native::require(
                $lookup['state'] === 'unenrolled' || $preview,
                'Enrolled project requires a declared HTTPS preview or its original runtime'
            );
            Native::require(
                $lookup['binding'] === null || $lookup['binding']['task'] === $task,
                'Binding belongs to another TASK'
            );
            $model = $this->model($base);
            $this->proveOwnership($model);
            if ($target->isolated) {
                if (!$target->hasLocator()) {
                    Native::require(
                        !$this->hasResources(),
                        'Native resources predate this allocation; keep their tools'
                    );
                    $daemon = Native::text(['docker', 'info', '--format', '{{.ID}}'], $target->main);
                    Native::require($daemon !== '', 'Docker engine identity unavailable');
                    $target->writeLocator(composeDaemon: $daemon);
                }
                $target->verifyComposeDaemon(required: true);
            }
            if ($preview) {
                $this->preparePreview($model, $profile);
                $base = $this->command();
            }
            $binding = $preview ? DomainBinding::ensure($target, $task, false, $supplier) : null;
            $services = [];
            if ($binding !== null) {
                $services = Native::lines(Native::text([...$base, 'config', '--services'], $checkout));
                $services[] = IngressPreview::backend($profile['https_preview'])[0];
                if ($binding['named_app'] ?? null) {
                    $services[] = IngressPreview::backend($profile['https_named_app'] ?? null)[0];
                }
            }
            Native::run([
                ...$base, 'up', '--detach', '--wait', '--wait-timeout', '120', ...array_unique($services)
            ], $checkout);
            $completed[] = 'services_ready';
            $urls = [];
            if ($binding !== null) {
                $urls = IngressPreview::start($supplier, $target, $binding['id'].':'.$binding['host'], $base);
                $completed[] = 'https_verified';
            }

            return ['urls' => $urls];
        }
        $command = [...$this->command(previews: true), '--profile', '*'];
        if ($action === 'status') {
            $status = Native::run(
                [...$command, 'ps', '--all', '--format', 'json'],
                $checkout,
                $environment,
                capture: true
            );
            $rows = str_starts_with($status, '[') ? $status : '['.implode(',', Native::lines($status)).']';
            $completed[] = 'inspected';

            return ['services' => array_map(static fn (array $row): array => array_intersect_key(
                $row,
                array_flip(['Service', 'State', 'Health', 'ExitCode'])
            ), json_decode($rows, true, flags: JSON_THROW_ON_ERROR))];
        }
        if ($action === 'logs') {
            Native::run([...$command, 'logs', '--tail', '100'], $checkout, $environment);
            $completed[] = 'logs_read';

            return [];
        }
        if ($action === 'down') {
            if ($this->firstParty) {
                Native::require(Teardown::down($target) === 0, 'Original application shutdown incomplete');
            } else {
                $this->proveOwnership($this->model($command));
                Native::run([...$command, 'down', '--remove-orphans'], $checkout);
            }
            $completed[] = 'services_removed_data_retained';

            return [];
        }
        if (!$this->firstParty) {
            $this->proveOwnership($this->model($command));
        }
        Native::run([...$command, 'stop'], $checkout, $environment);
        foreach (Native::ids($target->main, 'containers', $target->project) as $id) {
            $running = Native::text(['docker', 'inspect', '--format', '{{.State.Running}}', $id], $target->main);
            Native::require($running === 'false', 'Project container still running: '.$id);
        }
        $completed[] = 'services_stopped';

        return [];
    }

    /**
     * Removes only the project-owned task storage, never external storage
     */
    public function down(): void
    {
        $target = $this->target;
        if ($this->firstParty) {
            Native::require(Teardown::down($target) === 0, 'Original runtime teardown incomplete');
            Teardown::requireAbsent($target);

            return;
        }
        if ($target->hasRegisteredSource()) {
            $this->requireOriginalProject();
        }
        $hasResources = $this->hasResources();
        $target->verifyComposeDaemon(required: $hasResources);
        if ($hasResources) {
            Native::require(
                $target->hasRegisteredSource() && $target->verifyTeardownIdentity() !== null,
                'Original Compose checkout or locator missing; native resources retained'
            );
            $command = [...$this->command(previews: true), '--profile', '*'];
            $this->proveOwnership($this->model($command));
            Native::run([...$command, 'down', '--volumes', '--remove-orphans', '--rmi', 'local'], $target->checkout);
        }
        Teardown::requireAbsent($target);
    }

    /**
     * Rejects aliases before using model or environment files
     */
    private static function file(string $path): string
    {
        Native::require(is_file($path) && realpath($path) === $path, 'Missing or aliased configuration: '.$path);

        return $path;
    }

    /**
     * Reads whether any selected Compose objects remain
     */
    private function hasResources(): bool
    {
        $found = false;
        foreach (['containers', 'volumes', 'networks'] as $kind) {
            $found = Native::ids($this->target->main, $kind, $this->target->project) !== [] || $found;
        }

        return $found;
    }

    /**
     * Builds explicit project, env and Compose file arguments
     *
     * @return list<string>
     */
    private function command(bool $previews = false): array
    {
        $target = $this->target;
        if ($this->firstParty) {
            if ($target->isolated && !is_file($target->state().'/task.env')) {
                Native::require(!$this->hasResources(), 'Original runtime configuration missing');

                return [];
            }

            return $target->compose();
        }
        $state = $target->isolated ? $target->state() : $target->checkout.'/var/worktrees/'.$target->project;
        $files = [];
        foreach (['compose.yaml', 'compose.yml', 'docker-compose.yaml', 'docker-compose.yml'] as $name) {
            if (Native::exists($target->checkout.'/'.$name)) {
                $files[] = $target->checkout.'/'.$name;
            }
        }
        Native::require(count($files) <= 1, 'Ambiguous base Compose file');
        if ($files === []) {
            return [];
        }
        foreach (
            [$target->checkout.'/compose.override.yaml', $target->checkout.'/compose.override.yml',
            $state.'/compose.override.yaml', ...($previews ? [
                $state.'/ingress-preview/compose.json', $state.'/ingress-preview-app/compose.json'
            ] : [])] as $path
        ) {
            if (Native::exists($path)) {
                $files[] = $path;
            }
        }
        $env = $target->checkout.'/.env';
        $command = ['env', 'COMPOSE_PROFILES=', 'COMPOSE_IGNORE_ORPHANS=false', 'COMPOSE_REMOVE_ORPHANS=false',
            'docker', 'compose', '--project-name', $target->project, '--project-directory', $target->checkout,
            '--env-file', Native::exists($env) ? self::file($env) : '/dev/null'];
        foreach ($files as $file) {
            array_push($command, '--file', self::file($file));
        }

        return $command;
    }

    /**
     * Returns the owner model including inactive profile declarations
     *
     * @phpstan-param list<string> $command
     * @return array<mixed>
     */
    private function model(array $command): array
    {
        Native::require($command !== [] && $command !== ['--profile', '*'], 'Original Compose files missing');

        return Native::query([...$command, '--profile', '*', 'config', '--format=json'], $this->target->checkout);
    }

    /**
     * Rejects shared or foreign model objects before changing the selected Compose project
     *
     * @phpstan-param array<mixed> $model
     */
    private function proveOwnership(array $model): void
    {
        $target = $this->target;
        $this->requireOriginalProject();
        foreach (['volumes', 'networks'] as $kind) {
            $owned = [];
            foreach ($model[$kind] ?? [] as $key => $resource) {
                if ($resource['external'] ?? false) {
                    continue;
                }
                $name = $resource['name'] ?? '';
                if ($target->isolated) {
                    Native::require(
                        $name === $target->project.'_'.$key && empty($resource['driver_opts'])
                        && ($kind !== 'volumes' || ($resource['driver'] ?? 'local') === 'local'),
                        'Declare shared or persistent '.$kind.' external: '.$key
                    );
                }
                $owned[$name] = $key;
            }
            foreach (Native::ids($target->main, $kind, $target->project) as $id) {
                $name = $kind === 'volumes' ? $id : Native::text([
                    'docker', 'network', 'inspect', '--format', '{{.Name}}', $id
                ], $target->main);
                Native::require(isset($owned[$name]), 'Unexpected project '.$kind.' object retained: '.$name);
            }
            foreach ($owned as $name => $key) {
                $noun = $kind === 'volumes' ? 'volume' : 'network';
                $ids = Native::lines(Native::text(
                    ['docker', $noun, 'ls', '--quiet', '--filter', 'name=^'.$name.'$'],
                    $target->main
                ));
                if ($ids === []) {
                    continue;
                }
                [$object] = Native::query(['docker', $noun, 'inspect', $name], $target->main);
                $labels = $object['Labels'] ?? [];
                Native::require(
                    ($labels['com.docker.compose.project'] ?? null) === $target->project
                    && ($labels['com.docker.compose.'.$noun] ?? null) === $key
                    && (!$target->isolated || $kind !== 'volumes'
                        || (($object['Driver'] ?? null) === 'local' && empty($object['Options']))),
                    'Foreign or persistent '.$noun.' retained: '.$name
                );
            }
        }
        foreach (Native::ids($target->main, 'containers', $target->project) as $id) {
            [$object] = Native::query(['docker', 'inspect', '--type', 'container', $id], $target->main);
            Native::require(
                ($object['Config']['Labels']['com.docker.compose.project.working_dir'] ?? null) === $target->checkout,
                'Foreign Compose container retained: '.$id
            );
        }
    }

    /**
     * Checks that the checkout is not already running on another Compose project
     */
    private function requireOriginalProject(): void
    {
        $target = $this->target;
        $projects = Native::lines(Native::text([
            'docker', 'ps', '--all', '--filter', 'label=com.docker.compose.project.working_dir='.$target->checkout,
            '--format', '{{.Label "com.docker.compose.project"}}'
        ], $target->main));
        Native::require(
            array_diff($projects, [$target->project]) === [],
            'Checkout already uses another Compose identity; retain its original lifecycle: '.$target->checkout
        );
    }

    /**
     * Adds missing checkout labels only for declared preview backends
     *
     * @phpstan-param array<mixed> $model
     * @phpstan-param array<string,mixed> $profile
     */
    private function preparePreview(array $model, array $profile): void
    {
        $target = $this->target;
        $services = [];
        $needed = false;
        foreach (['https_preview', 'https_named_app'] as $key) {
            if (isset($profile[$key])) {
                [$service] = IngressPreview::backend($profile[$key]);
                Native::require(isset($model['services'][$service]), 'Missing preview service: '.$service);
                $label = $model['services'][$service]['labels']['io.fight.checkout'] ?? null;
                Native::require($label === null || $label === $target->checkout, 'Conflicting preview checkout label');
                $needed = $needed || $label === null;
                $services[$service] = ['labels' => ['io.fight.checkout' => $target->checkout]];
            }
        }
        if ($needed) {
            $state = $target->isolated ? $target->state() : $target->checkout.'/var/worktrees/'.$target->project;
            WorktreeLayout::check($state);
            Native::writePrivate($state.'/compose.override.yaml', Native::json(['services' => $services])."\n");
        }
    }
}
