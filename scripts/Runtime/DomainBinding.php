<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class DomainBinding
 *
 * Reads and maintains runtime enrollment in the existing local-domain registry
 *
 * @phpstan-type Binding array{
 *     id: string, task: string|null, host: string, instance?: string,
 *     mailpit?: string|false, tools?: array<string,string>, named_apps?: array<array-key,string>
 * }
 * @phpstan-type Project array{
 *     namespace: string, bindings: array<string,Binding>, app?: string, reserved?: list<string>,
 *     repository_id?: string, primary_project?: string, named_apps?: list<string>
 * }
 * @phpstan-type Registry array{
 *     version: int, projects: array<string,Project>, registry_id?: string,
 *     retirements?: array<string,array{proof: array<string,string>, superseded: bool}>
 * }
 */
final class DomainBinding
{
    private const ZONE = 'local\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}';
    private const TASK_LABEL = 'task-[0-9]{5}-[a-f0-9]{10}';

    /**
     * Identifies the enrolled namespace for a valid primary or task name
     */
    public static function namespace(string $host): ?string
    {
        if (
            strlen($host) > 253
            || preg_match('/\.(?:test|localhost|local)$/D', $host)
        ) {
            return null;
        }

        if (preg_match('/^'.self::ZONE.'$/D', $host) === 1) {
            return $host;
        }
        if (
            preg_match('/^([a-z0-9-]{1,63})\.('.self::ZONE.')$/D', $host, $match) === 1
            && (self::appSlug($match[1]) || preg_match('/^'.self::TASK_LABEL.'(?:-(.+))?$/D', $match[1], $task)
                && (!isset($task[1]) || self::appSlug($task[1])))
        ) {
            return $match[2];
        }

        return null;
    }

    /**
     * Derives the exact Mailpit name from a valid enrolled app host
     */
    public static function mailHost(string $host): ?string
    {
        $zone = self::namespace($host);
        $mail = ($host === $zone ? 'mail.' : 'mail-').$host;

        return $zone !== null && strlen($mail) <= 253 && strpos($mail, '.') <= 63 ? $mail : null;
    }

    /**
     * Identifies the certificate namespace for a derived inbox name
     */
    public static function mailNamespace(string $host): ?string
    {
        $app = substr($host, 5);

        return str_starts_with($host, 'mail') && self::mailHost($app) === $host ? self::namespace($app) : null;
    }

    /**
     * Identifies a covering base/wildcard leaf without authorizing the hostname
     */
    public static function certificateNamespace(string $host): ?string
    {
        $zone = self::namespace($host);
        if ($zone !== null || strlen($host) > 253) {
            return $zone;
        }
        $pattern = '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.('.self::ZONE.')$/D';

        return preg_match($pattern, $host, $match) === 1 ? self::namespace($match[1]) : null;
    }

    /**
     * Finds the current registry entry and verifies its native identity
     *
     * @return Binding|null
     */
    public static function current(
        Installation $installation,
        ?string $supplier = null,
        bool $remove = false,
        bool $required = false
    ): ?array {
        $data = self::inventory($supplier ?? $installation->main, $required);
        $project = $data['projects'][$installation->main] ?? null;

        return $project === null ? null : self::selected($installation, $project, self::native($installation), $remove);
    }

    /**
     * Reports only the selected checkout from one required registry snapshot
     *
     * @return array<string,mixed>
     */
    public static function lookup(
        string $supplier,
        Installation $target,
        ?string $expected,
        bool $allowMissing = false,
        bool $includeInstance = false
    ): array {
        [$availability, $data] = DomainRetirement::inventory($supplier, $expected);
        if ($allowMissing && $expected === null && $availability === 'missing') {
            Native::require(self::native($target)[2] === null, 'Original registry missing for marked checkout');

            return ['state' => 'unenrolled', 'binding' => null];
        }
        Native::require($data !== null, 'Registry is '.$availability);
        $native = self::native($target);
        [$key, , $id] = $native;
        $project = $data['projects'][$target->main] ?? null;
        $binding = $project === null ? null : self::selected($target, $project, $native);
        if ($id !== null) {
            foreach ($data['projects'] as $root => $peer) {
                Native::require(
                    ($binding !== null || !in_array($id, array_column($peer['bindings'], 'id'), true))
                    && (($root === $target->main && $key === '.') || ($peer['repository_id'] ?? null) !== $id),
                    'Checkout identity conflicts with another registration'
                );
            }
        }
        $result = [
            'state'       => $project === null ? 'unenrolled' : ($binding === null ? 'unbound' : 'bound'),
            'registry_id' => $data['registry_id'] ?? null,
            'binding'     => null
        ];
        if ($binding === null) {
            return $result;
        }
        $tools = [];
        foreach ($binding['tools'] ?? [] as $name => $compose) {
            if ($compose === $target->project) {
                $tools[] = ['name' => $name, 'host' => DomainTool::host($name, $binding['host'])];
            }
        }
        $mailpit = ($binding['mailpit'] ?? false) === $target->project ? self::mailHost($binding['host']) : null;
        $result['binding'] = [
            'id'              => $binding['id'],
            'host'            => $binding['host'],
            'task'            => $binding['task'],
            'compose_project' => $target->project,
            'named_apps'      => $binding['named_apps'] ?? [],
            'mailpit'         => $mailpit,
            'tools'           => $tools
        ] + ($includeInstance ? ['instance' => $binding['instance'] ?? null] : []);

        return $result;
    }

    /**
     * Derives the named app hostname from the same native binding
     *
     * @phpstan-param Binding $binding
     */
    public static function namedHost(string $zone, array $binding, string $slug): string
    {
        return self::host($zone, $binding['task'], $binding['id'], $slug);
    }

    /**
     * Lists the exact app hosts on one checkout, keyed by assigned slug
     *
     * @phpstan-param Project $project
     * @phpstan-param Binding $binding
     * @return array<array-key,string>
     */
    public static function namedHosts(array $project, array $binding): array
    {
        $hosts = [];
        foreach ($project['named_apps'] ?? [] as $slug) {
            $hosts[$slug] = self::namedHost($project['namespace'], $binding, $slug);
        }

        return $hosts;
    }

    /**
     * Creates an enrolled worktree name or checks explicit unregistered mode
     *
     * @return Binding|null
     */
    public static function ensure(
        Installation $installation,
        ?string $task,
        bool $unregistered,
        ?string $supplier = null
    ): ?array {
        if ($unregistered) {
            Native::require(
                $installation->isolated && $task === null,
                'Unregistered mode requires a linked worktree and cannot select a TASK'
            );
            Native::require(
                self::current($installation) === null,
                'Checkout already has a domain binding; use its registered origin'
            );
            $environmentPath = $installation->state().'/task.env';
            if (Native::exists($environmentPath)) {
                Native::require(!is_link($environmentPath), 'Private environment alias refused');
                $lines = Native::lines(trim(Native::read($environmentPath)));
                foreach (['APP_BROWSER_ORIGIN', 'APP_ACTIVATION_ORIGIN', 'APP_PASSWORD_RESET_ORIGIN'] as $key) {
                    $matching = array_filter($lines, static fn (string $line): bool => str_starts_with(
                        $line,
                        $key.'='
                    ));
                    $current = array_values($matching);
                    Native::require(
                        $current === [$key."='https://".$installation->project.".localhost'"],
                        'Prepared origin differs from the unregistered worktree; preserve its settings'
                    );
                }
            }

            return null;
        }
        $supplier ??= $installation->main;

        return self::locked($supplier, static function () use ($supplier, $installation, $task): ?array {
            $data = self::inventory($supplier);
            $project = $data['projects'][$installation->main] ?? null;
            if ($project === null) {
                return null;
            }
            $current = self::current($installation, $supplier);
            if ($current !== null) {
                Native::require(
                    $task === null || $current['task'] === $task,
                    'Checkout already belongs to a different TASK; preview a change explicitly'
                );

                return $current;
            }
            Native::require($installation->isolated, 'Assign the primary checkout explicitly with plan --primary');
            [, , $id] = self::native($installation);
            $next = self::desired(
                $installation,
                $project['namespace'],
                false,
                $task,
                $id ?? Native::uuid(),
                app: $project['app'] ?? null
            );
            self::persist($supplier, $data, $installation, $project['namespace'], $next);

            return self::current($installation, $supplier);
        });
    }

    /**
     * Runs one operation while holding the binding lock
     *
     * @template T
     * @phpstan-param callable(resource): T $operation
     * @phpstan-return T
     */
    public static function locked(string $supplier, callable $operation, bool $readOnly = false): mixed
    {
        $lock = dirname(self::registry($supplier)).'/domains/bindings.lock';
        if (!$readOnly) {
            Native::mkdir(dirname($lock));
        }
        Native::require(!is_link($lock), 'Aliased registration lock refused');
        $handle = @fopen($lock, $readOnly ? 'rb' : 'ab');
        Native::require(is_resource($handle), 'Cannot open registration lock');
        try {
            Native::require(flock($handle, $readOnly ? LOCK_SH : LOCK_EX), 'Cannot lock local-domain registry');
            clearstatcache(true, $lock);
            $opened = fstat($handle);
            $named = @lstat($lock);
            Native::require($opened !== false && $named !== false && is_file($lock) && !is_link($lock)
                && $opened['dev'] === $named['dev'] && $opened['ino'] === $named['ino'], 'Registration lock changed');

            return $operation($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Builds a binding from the actual TASK and native Checkout ID
     *
     * @return Binding
     */
    public static function desired(
        Installation $installation,
        string $zone,
        bool $primary,
        ?string $task,
        string $id,
        ?bool $mailpit = null,
        ?string $app = null
    ): array {
        Native::require(self::uuid($id), 'Invalid Checkout UUID');
        if ($primary) {
            Native::require(!$installation->isolated, 'Primary registration requires the main checkout');
            $task = null;
        } else {
            Native::require($installation->isolated, 'TASK registration requires a linked checkout');
            if ($task === null) {
                $branch = Native::text(['git', 'branch', '--show-current'], $installation->checkout);
                $task = preg_match('~^feature/(task-[0-9]{5})(?:-|$)~', $branch, $match) ? strtoupper($match[1]) : '';
            }
            Native::require(preg_match('/^TASK-[0-9]{5}$/D', $task) === 1, 'Select --task TASK-NNNNN');
            $record = $installation->checkout.'/planning/tasks/'.substr($task, 5).'-TASK.md';
            Native::require(
                is_file($record) && preg_match('/^id: '.$task.'$/m', Native::read($record)) === 1,
                'Actual TASK record missing in selected checkout'
            );
        }

        $binding = ['id' => $id, 'task' => $task, 'host' => self::host($zone, $task, $id, $app)];
        Native::require(!$mailpit || self::mailHost($binding['host']) !== null, 'Invalid derived Mailpit inbox name');

        return $mailpit === null ? $binding : $binding + ['mailpit' => $mailpit ? $installation->project : false];
    }

    /**
     * Writes the selected binding after checking namespace, peer and gateway ownership
     *
     * @phpstan-param Registry $data
     * @phpstan-param Binding|null $next
     * @phpstan-param array<string,string>|null $retirement
     */
    public static function persist(
        string $supplier,
        array $data,
        Installation $installation,
        string $zone,
        ?array $next,
        ?array $retirement = null
    ): void {
        [$key, $marker, $id] = self::native($installation);
        $root = $installation->main;
        self::qualifyZone($data['projects'], $root, $zone);
        $current = self::current($installation, $supplier, $next === null);
        $previous = $current;
        unset($previous['instance'], $previous['named_apps']);
        if ($previous === $next) {
            return;
        }
        $label = 'label=com.docker.compose.project='.$installation->project;
        $ids = Native::lines(Native::text(['docker', 'ps', '-q', '--filter', $label], $root));
        $previousProjects = array_unique([$current['mailpit'] ?? false, ...array_values($current['tools'] ?? [])]);
        foreach ($previousProjects as $previousProject) {
            if ($previousProject && $previousProject !== $installation->project) {
                $ids = array_unique([...$ids, ...Native::lines(Native::text([
                    'docker', 'ps', '-q', '--filter', 'label=com.docker.compose.project='.$previousProject
                ], $root))]);
            }
        }
        foreach ($ids === [] ? [] : Native::query(['docker', 'inspect', ...$ids], $root) as $item) {
            $service = $item['Config']['Labels']['com.docker.compose.service'] ?? null;
            Native::require(
                !in_array($service, ['https', 'fight-https-preview'], true)
                && !(is_string($service) && str_starts_with($service, 'fight-https-preview-')),
                'Stop the selected HTTPS gateway before changing its canonical domain; preserve its data'
            );
        }
        $data['projects'][$root] ??= ['namespace' => $zone, 'bindings' => []];
        if ($next === null) {
            unset($data['projects'][$root]['bindings'][$key]);
            if ($retirement !== null) {
                $operation = $retirement['operation'];
                Native::require(!isset($data['retirements'][$operation]), 'Retirement operation already committed');
                $data['retirements'][$operation] = ['proof' => $retirement, 'superseded' => false];
            }
        } else {
            foreach ($data['projects'] as $peerRoot => $peer) {
                foreach ($peer['bindings'] as $otherKey => $other) {
                    Native::require(
                        ($peerRoot === $root && $otherKey === $key)
                        || ($other['host'] !== $next['host'] && $other['id'] !== $next['id']),
                        'Conflicting hostname or Checkout UUID'
                    );
                }
            }
            $sameBinding = $current !== null && $current['id'] === $next['id']
                && $current['task'] === $next['task'] && $current['host'] === $next['host'];
            $data['projects'][$root]['bindings'][$key] = $next + [
                'instance' => ($sameBinding ? $current['instance'] ?? null : null) ?? Native::uuid()
            ];
            foreach ($data['retirements'] ?? [] as $operation => $retirement) {
                $proof = $retirement['proof'];
                if (
                    ($proof['root'] === $root && $proof['git_admin'] === $key)
                    || $proof['checkout'] === $installation->checkout || $proof['checkout_id'] === $next['id']
                    || $proof['host'] === $next['host']
                ) {
                    $retirement['superseded'] = true;
                    $data['retirements'][$operation] = $retirement;
                }
            }
            DomainTool::inventory($data['projects']);
            self::claim($marker, $id, $next['id']);
        }
        self::write($supplier, $data);
    }

    /**
     * Validates established namespaces and rejects overlapping peers
     *
     * @param array<string,Project> $projects
     */
    public static function qualifyZone(array $projects, string $root, string $zone): void
    {
        Native::require(self::namespace($zone) === $zone, 'Initial enrollment requires --namespace local.{domain}');
        $enrolled = $projects[$root]['namespace'] ?? null;
        Native::require($enrolled === null || $enrolled === $zone, 'Cannot retarget an enrolled namespace');
        foreach ($projects as $project) {
            $peer = $project['namespace'];
            Native::require(
                $zone === $peer ? $enrolled === $zone : !str_ends_with($zone, '.'.$peer)
                    && !str_ends_with($peer, '.'.$zone),
                'Cannot overlap a peer namespace'
            );
        }
    }

    /**
     * Encodes JSON maps even when a project has no remaining bindings
     *
     * @phpstan-param Registry $data
     */
    public static function document(array $data): string
    {
        foreach ($data['projects'] as &$project) {
            $project['bindings'] = (object) $project['bindings'];
            if ($data['version'] === 3 && isset($project['named_apps'])) {
                $project['named_app'] = $project['named_apps'][0];
                unset($project['named_apps']);
            }
        }
        unset($project);

        $document = ['version' => $data['version'], 'projects' => (object) $data['projects']];
        if (isset($data['registry_id'])) {
            Native::require(isset($data['retirements']), 'Missing registry retirements');
            $document['registry_id'] = $data['registry_id'];
            $document['retirements'] = (object) $data['retirements'];
        }

        return Native::json($document, JSON_PRETTY_PRINT);
    }

    /**
     * Resolves the owned registry path without following aliases
     */
    public static function registry(string $supplier): string
    {
        $path = $supplier.'/var/local-ingress/hosts.json';
        Native::require(Native::canonical(dirname($path).'/domains') === dirname($path).'/domains'
            && Native::canonical($path) === $path && !is_link($path), 'Aliased local-domain registry refused');

        return $path;
    }

    /**
     * Reads and validates the shared registry before returning any binding
     *
     * @return Registry
     */
    public static function inventory(string $supplier, bool $required = false): array
    {
        $path = self::registry($supplier);
        $data = ['version' => 1, 'projects' => []];
        if ($required || file_exists($path)) {
            $document = Native::read($path);
            $object = json_decode($document, flags: JSON_THROW_ON_ERROR);
            Native::require(
                is_object($object) && in_array($object->version ?? null, [1, 2, 3, 4], true)
                && is_object($object->projects ?? null),
                'Unknown host registry; inspect before mutation'
            );
            foreach (get_object_vars($object->projects) as $project) {
                Native::require(is_object($project) && is_object($project->bindings ?? null), 'Invalid project entry');
                Native::require(
                    !property_exists($project, 'reserved') || is_array($project->reserved),
                    'Invalid reservations'
                );
                Native::require(
                    !property_exists($project, 'named_apps') || is_array($project->named_apps),
                    'Invalid same-checkout assignments'
                );
            }
            $identified = property_exists($object, 'registry_id') || property_exists($object, 'retirements');
            Native::require(
                !$identified || (is_string($object->registry_id ?? null)
                    && self::uuid($object->registry_id) && is_object($object->retirements ?? null)),
                'Invalid registry identity or retirements'
            );
            $data = json_decode($document, true, flags: JSON_THROW_ON_ERROR);
            foreach ($data['retirements'] ?? [] as $operation => $entry) {
                Native::require(is_array($entry) && is_bool($entry['superseded'] ?? null)
                    && DomainRetirement::valid($entry['proof'] ?? null)
                    && $entry['proof']['operation'] === $operation
                    && $entry['proof']['registry_id'] === $data['registry_id']
                    && $entry['proof']['supplier'] === $supplier, 'Invalid retirement record');
            }
        } else {
            Native::require(
                !posix_access($path) && posix_get_last_error() === 2,
                'Cannot verify absence of the local-domain registry: '.$path
            );
        }
        $zones = $apps = $hosts = $ids = $instances = [];
        foreach ($data['projects'] as $root => &$project) {
            $zone = $project['namespace'] ?? '';
            Native::require(
                is_string($zone) && self::namespace($zone) === $zone && is_string($root) && str_starts_with($root, '/'),
                'Invalid registered project'
            );
            $app = $project['app'] ?? null;
            Native::require(!array_key_exists('app', $project) || ($data['version'] >= 2
                && is_string($app) && !array_key_exists('reserved', $project)), 'Invalid assigned project');
            if (array_key_exists('named_app', $project)) {
                Native::require($data['version'] === 3 && $app === null && is_string($project['named_app'])
                    && !array_key_exists('named_apps', $project), 'Invalid same-checkout assignment');
                $project['named_apps'] = [$project['named_app']];
                unset($project['named_app']);
            } else {
                Native::require(!array_key_exists('named_apps', $project) || ($data['version'] === 4 && $app === null
                    && is_array($project['named_apps']) && array_is_list($project['named_apps'])
                    && $project['named_apps'] !== []), 'Invalid same-checkout assignments');
            }
            $named = $project['named_apps'] ?? [];
            if ($app === null) {
                foreach ($zones as $peer => $_owner) {
                    Native::require($zone !== $peer && !str_ends_with($zone, '.'.$peer)
                        && !str_ends_with($peer, '.'.$zone), 'Duplicate or overlapping zone owners');
                }
                $zones[$zone] = $root;
            }
            $reserved = $project['reserved'] ?? [];
            $shared = $app !== null || $named !== [] || array_key_exists('reserved', $project);
            $repositoryId = $project['repository_id'] ?? null;
            $primaryProject = $project['primary_project'] ?? null;
            if ($shared) {
                $validOwnership = $data['version'] >= 2 && is_string($repositoryId) && self::uuid($repositoryId)
                    && is_string($primaryProject) && preg_match('/^[a-z0-9][a-z0-9-]*$/D', $primaryProject) === 1;
            } else {
                $validOwnership = !array_key_exists('repository_id', $project)
                    && !array_key_exists('primary_project', $project);
            }
            Native::require($validOwnership, 'Invalid shared-zone repository or primary Compose identity');
            foreach ($app === null ? [...$reserved, ...$named] : [$app] as $slug) {
                Native::require(
                    is_string($slug) && self::validApp($zone, $slug) && !isset($apps[$zone][$slug]),
                    'Invalid or conflicting app slug'
                );
                $apps[$zone][$slug] = true;
            }
            foreach ($project['bindings'] as $key => $binding) {
                $id = $binding['id'] ?? '';
                $host = $binding['host'] ?? '';
                $instance = $binding['instance'] ?? null;
                if (isset($data['registry_id'])) {
                    Native::require(
                        is_string($instance) && self::uuid($instance) && !isset($instances[$instance]),
                        'Invalid or duplicated binding instance'
                    );
                    $instances[$instance] = true;
                } else {
                    Native::require($instance === null, 'Binding instance without a registry identity');
                }
                $mailpit = $binding['mailpit'] ?? null;
                $validInbox = $mailpit === false || (is_string($host) && is_string($mailpit)
                    && preg_match($key === '.' ? '/^[a-z0-9][a-z0-9-]*$/D' : '/^fight-wt-[a-f0-9]{12}$/D', $mailpit)
                    && self::mailHost($host) !== null);
                Native::require(
                    is_string($id) && self::uuid($id) && is_string($host) && is_array($binding)
                    && array_key_exists('task', $binding) && ($binding['task'] === null || is_string($binding['task']))
                    && $host === self::host($zone, $binding['task'], $id, $app)
                    && !isset($hosts[$host]) && !isset($ids[$id])
                    && self::administrativeKey((string) $key)
                    && (($key === '.') === ($binding['task'] === null))
                    && ($key !== '.' || !$shared || $id === $repositoryId)
                    && !array_key_exists('named_app', $binding) && !array_key_exists('named_apps', $binding)
                    && (!array_key_exists('mailpit', $binding) || $validInbox),
                    'Invalid or conflicting Checkout registration'
                );
                if (array_key_exists('tools', $binding)) {
                    Native::require(
                        is_array($binding['tools']) && $binding['tools'] !== [],
                        'Invalid browser tool bindings'
                    );
                    foreach ($binding['tools'] as $name => $compose) {
                        Native::require(is_string($name) && is_string($compose) && preg_match(
                            $key === '.' ? '/^[a-z0-9][a-z0-9-]*$/D' : '/^fight-wt-[a-f0-9]{12}$/D',
                            $compose
                        ) === 1, 'Invalid browser tool runtime identity');
                    }
                }
                $hosts[$host] = $ids[$id] = true;
            }
        }

        unset($project);
        foreach ($apps as $zone => $_slugs) {
            Native::require(isset($zones[$zone]), 'Assigned app has no enrolled zone owner');
        }

        DomainTool::inventory($data['projects']);

        return $data;
    }

    /**
     * Adds a new assignment or reservation without changing any checkout binding
     *
     * @phpstan-param Registry $data
     * @phpstan-return Registry
     */
    public static function withApp(
        array $data,
        Installation $owner,
        string $slug,
        ?Installation $app,
        ?string $appRepositoryId,
        bool $sameCheckout = false
    ): array {
        $project = $data['projects'][$owner->main] ?? null;
        Native::require($project !== null && !isset($project['app']), 'Select the enrolled zone owner');
        $ownerId = self::native($owner)[2];
        Native::require($ownerId !== null, 'Shared zones require the enrolled primary checkout identity');
        self::qualifyRepository($project, $owner, $ownerId);
        $zone = $project['namespace'];
        $appRoot = $app?->main;
        Native::require(self::validApp($zone, $slug), 'Invalid or overlength app slug');
        Native::require($appRoot === null || !isset($data['projects'][$appRoot]), 'App repository already enrolled');
        Native::require(!in_array($slug, $project['reserved'] ?? [], true), 'App slug is reserved');
        Native::require(!in_array($slug, $project['named_apps'] ?? [], true), 'App slug already assigned');
        Native::require(!$sameCheckout || $app === null, 'Select one checkout or a separate repository');
        foreach ($data['projects'] as $peer) {
            Native::require(
                $peer['namespace'] !== $zone || ($peer['app'] ?? null) !== $slug,
                'App slug already assigned'
            );
        }
        $data['version'] = max($data['version'], $sameCheckout ? (isset($project['named_apps']) ? 4 : 3) : 2);
        $project['repository_id'] = $ownerId;
        $project['primary_project'] = $owner->project;
        $project['reserved'] ??= [];
        if ($sameCheckout) {
            $project['named_apps'][] = $slug;
        } elseif ($app === null) {
            $project['reserved'][] = $slug;
        } else {
            $currentRepositoryId = self::native($app)[2];
            Native::require(
                $appRepositoryId !== null && self::uuid($appRepositoryId)
                && ($currentRepositoryId === null || $currentRepositoryId === $appRepositoryId),
                'Invalid assignee repository identity'
            );
            $data['projects'][$app->main] = [
                'namespace'       => $zone,
                'app'             => $slug,
                'repository_id'   => $appRepositoryId,
                'primary_project' => $app->project,
                'bindings'        => []
            ];
        }
        $data['projects'][$owner->main] = $project;
        DomainTool::inventory($data['projects']);

        return $data;
    }

    /**
     * Reads the Checkout identifier from its native Git directory
     *
     * @return array{string,string,string|null,string}
     */
    public static function native(Installation $installation): array
    {
        $checkout = $installation->checkout;
        $commonPath = Native::text(['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'], $checkout);
        $common = Native::canonical($commonPath);
        $gitDirectory = Native::canonical(Native::text(['git', 'rev-parse', '--absolute-git-dir'], $checkout));
        Native::require(
            Native::beneath($gitDirectory, $common),
            'Git administrative directory is outside this repository'
        );
        [$marker, $id] = self::marker($gitDirectory);

        return [$gitDirectory === $common ? '.' : substr($gitDirectory, strlen($common) + 1), $marker, $id, $common];
    }

    /**
     * Writes the planned native identity without replacing an existing marker
     */
    public static function claim(string $marker, ?string $previous, string $id): void
    {
        Native::require($previous === null || $previous === $id, 'Checkout identity is immutable');
        if ($previous === null) {
            $stream = @fopen($marker, 'xb');
            Native::require(is_resource($stream), 'Cannot exclusively create Checkout identity');
            try {
                Native::require(fwrite($stream, $id."\n") === 37, 'Cannot write Checkout identity');
            } finally {
                fclose($stream);
            }
        }
    }

    /**
     * Writes the existing shared registry format
     *
     * @phpstan-param Registry $data
     */
    public static function write(string $supplier, array $data): void
    {
        if (!isset($data['registry_id'])) {
            $data['registry_id'] = Native::uuid();
            $data['retirements'] = [];
            foreach ($data['projects'] as &$project) {
                foreach ($project['bindings'] as &$binding) {
                    $binding['instance'] ??= Native::uuid();
                }
                unset($binding);
            }
            unset($project);
        }
        Native::writePrivate(self::registry($supplier), self::document($data)."\n");
    }

    /**
     * Checks the canonical spelling of a Checkout UUID
     */
    public static function uuid(string $id): bool
    {
        return preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $id) === 1;
    }

    /**
     * Validates one selected binding against the native checkout identity
     *
     * @phpstan-param Project $project
     * @phpstan-param array{string,string,string|null,string} $native
     * @return Binding|null
     */
    private static function selected(
        Installation $installation,
        array $project,
        array $native,
        bool $remove = false
    ): ?array {
        [$key, , $id, $common] = $native;
        if (isset($project['repository_id'])) {
            self::qualifyRepository($project, $installation, $key === '.' ? $id : self::marker($common)[1]);
        }
        $binding = $project['bindings'][$key] ?? null;
        Native::require(
            $binding === null || $binding['id'] === $id
            || ($remove && $installation->isolated && $installation->enrolledLocatorPin === null),
            'Checkout identity changed; explicitly retire stale registration'
        );

        return $binding === null ? null : $binding + [
            'named_apps' => self::namedHosts($project, $binding)
        ];
    }

    /**
     * Checks the enrolled repository and primary runtime, using the primary binding at initial opt-in
     *
     * @phpstan-param Project $project
     */
    private static function qualifyRepository(array $project, Installation $installation, ?string $id): void
    {
        $expected = $project['repository_id'] ?? $project['bindings']['.']['id'] ?? null;
        Native::require(
            $expected !== null && $id === $expected,
            'Enrolled repository identity is missing or changed; explicitly re-enroll the repository'
        );
        $primaryProject = $project['primary_project'] ?? $installation->project;
        Native::require(
            $installation->isolated || $primaryProject === $installation->project,
            'Enrolled primary Compose project changed; explicitly re-enroll the repository'
        );
    }

    /**
     * Reads a native marker from the selected Git directory
     *
     * @return array{string,string|null}
     */
    private static function marker(string $gitDirectory): array
    {
        $marker = $gitDirectory.'/fight-local-checkout-id';
        Native::require(!is_link($marker), 'Aliased Checkout identity refused');
        $id = file_exists($marker) ? trim(Native::read($marker)) : null;
        Native::require($id === null || self::uuid($id), 'Invalid Checkout UUID');

        return [$marker, $id];
    }

    /**
     * Checks an app label with room for the standard TASK prefix
     */
    private static function appSlug(string $slug): bool
    {
        return preg_match('/^[a-z0-9](?:[a-z0-9-]{0,39}[a-z0-9])?$/D', $slug) === 1
            && $slug !== 'local' && $slug !== 'mail' && !str_starts_with($slug, 'mail-')
            && !preg_match('/^'.self::TASK_LABEL.'(?:-|$)/D', $slug);
    }

    /**
     * Qualifies a slug for both primary and longest TASK names in this zone
     */
    private static function validApp(string $zone, string $slug): bool
    {
        return self::appSlug($slug) && strlen('task-00000-0000000000-'.$slug.'.'.$zone) <= 253;
    }

    /**
     * Derives the exact name from the namespace and native Checkout UUID
     */
    private static function host(string $zone, ?string $task, string $id, ?string $app): string
    {
        Native::require(
            $task === null || preg_match('/^TASK-[0-9]{5}$/D', $task) === 1,
            'Expected an actual TASK-NNNNN identity'
        );
        $suffix = $app === null ? '' : '-'.$app;
        $label = $task === null ? $app : strtolower($task).'-'.substr(hash('sha256', $id), 0, 10).$suffix;
        $host = $label === null ? $zone : $label.'.'.$zone;
        Native::require(self::namespace($host) === $zone, 'Invalid registered hostname');

        return $host;
    }

    /**
     * Checks the canonical relative POSIX key contract of the shared registry reader
     */
    private static function administrativeKey(string $key): bool
    {
        return $key === '.' || array_intersect(['', '.', '..'], explode('/', $key)) === [];
    }
}
