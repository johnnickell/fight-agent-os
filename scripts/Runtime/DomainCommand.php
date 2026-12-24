<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class DomainCommand
 *
 * Previews and applies explicit checkout registration changes
 *
 * @phpstan-import-type Binding from DomainBinding
 */
final class DomainCommand
{
    /**
     * Writes a preview bound to the registry and exact checkout identity
     *
     * @phpstan-param array<string,string>|null $originalRetirement
     * @return array<string,mixed>
     */
    public static function plan(
        string $supplier,
        Installation $target,
        ?string $zone,
        ?string $task,
        bool $primary,
        bool $remove,
        ?string $mailpit,
        ?string $tool,
        ?string $toolState,
        bool $report = true,
        ?array $originalRetirement = null
    ): array {
        $data = DomainBinding::inventory($supplier);
        $zone ??= $data['projects'][$target->main]['namespace'] ?? '';
        DomainBinding::qualifyZone($data['projects'], $target->main, $zone);
        [$key, , $id] = DomainBinding::native($target);
        $current = DomainBinding::current($target, $supplier, $remove);
        Native::require(
            $remove ? !$primary && $task === null && $current !== null : $primary !== ($task !== null),
            'Select --primary, --task TASK-NNNNN, or --remove for a bound checkout'
        );
        Native::require(
            $mailpit === null || (!$remove && in_array($mailpit, ['on', 'off'], true)),
            'Select --mailpit on or --mailpit off with --primary or --task'
        );
        $wasEnabled = (bool) ($current['mailpit'] ?? false);
        $enable = $mailpit === null ? (isset($current['mailpit']) ? $wasEnabled : null) : $mailpit === 'on';
        $desired = $remove ? null : DomainBinding::desired(
            $target,
            $zone,
            $primary,
            $task,
            $id ?? Native::uuid(),
            $enable,
            $data['projects'][$target->main]['app'] ?? null
        );
        Native::require(
            ($tool === null && $toolState === null) || (!$remove && $mailpit === null && $tool !== null
                && in_array($toolState, ['on', 'off'], true) && $current !== null),
            'Select --tool NAME --tool-state on|off for an enrolled checkout, separately from Mailpit or removal'
        );
        $choice = $tool === null ? null : [
            'name'        => $tool,
            'state'       => $toolState,
            'declaration' => $toolState === 'on' ? DomainTool::declaration($target, $tool) : null
        ];
        if ($desired !== null) {
            $desired = self::withTools($target, $current, $desired, $choice);
            $projects = $data['projects'];
            $projects[$target->main] ??= ['namespace' => $zone, 'bindings' => []];
            $projects[$target->main]['bindings'][$key] = $desired;
            DomainTool::inventory($projects);
        }
        $willBeEnabled = (bool) ($desired['mailpit'] ?? false);
        $operation = $originalRetirement['operation'] ?? Native::uuid();
        $retirement = null;
        if ($remove) {
            Native::require(
                isset($data['registry_id']),
                'Initialize the original registry before planning retirement'
            );
            $retirement = DomainRetirement::proof($supplier, $data['registry_id'], $operation, $target, $current);
        }
        $proposal = [
            'version'   => 1,
            'owner'     => $supplier,
            'root'      => $target->main,
            'checkout'  => $target->checkout,
            'project'   => $target->project,
            'namespace' => $zone,
            'git_admin' => $key,
            'head'      => Native::text(['git', 'rev-parse', 'HEAD'], $target->checkout),
            'previous'  => hash('sha256', DomainBinding::document($data)),
            'marker'    => $id,
            'desired'   => $desired,
            'tool'      => $choice
        ];
        if ($target->enrolledLocatorPin !== null) {
            $proposal['enrolled_locator'] = $target->enrolledLocatorPin;
        }
        if ($retirement !== null) {
            $proposal['retirement'] = $retirement;
        }
        Native::require(
            $originalRetirement === null || $retirement === $originalRetirement,
            'Original binding or registry changed; retirement retained'
        );
        $path = self::plans($supplier).'/'.$operation.'.json';
        Native::writePrivate($path, Native::json($proposal, JSON_PRETTY_PRINT)."\n");
        $effects = [$remove ? 'Remove selected hostname binding' : 'Register project namespace and Checkout UUID'];
        if ($wasEnabled !== $willBeEnabled) {
            $effects[] = $willBeEnabled ? 'Authorize the Mailpit HTTPS inbox' : 'Withdraw Mailpit HTTPS authorization';
        }
        $host = $desired['host'] ?? $current['host'] ?? '';
        $inbox = DomainBinding::mailHost($host);
        $toolUrl = null;
        if ($choice !== null) {
            $toolUrl = 'https://'.DomainTool::host($choice['name'], $host);
            $effects = [$toolState === 'on' ? 'Authorize the selected browser tool' : 'Withdraw tool authorization'];
        }
        $project = $data['projects'][$target->main] ?? null;
        $nextNamedHosts = $desired === null || $project === null ? [] : DomainBinding::namedHosts($project, $desired);
        $result = [
            'plan'                       => $path,
            'checkout'                   => $target->checkout,
            'previous_host'              => $current['host'] ?? null,
            'next_host'                  => $desired['host'] ?? null,
            'previous_named_apps'        => (object) ($current['named_apps'] ?? []),
            'next_named_apps'            => (object) $nextNamedHosts,
            'mailpit_url'                => $inbox === null ? null : 'https://'.$inbox,
            'mailpit_previously_enabled' => $wasEnabled,
            'mailpit_enabled'            => $willBeEnabled,
            'tool_url'                   => $toolUrl,
            'previous_tool_urls'         => self::toolUrls($current),
            'next_tool_urls'             => self::toolUrls($desired),
            'effects'                    => $effects,
            'separate_operations'        => ['DNS enrollment', 'Project leaf preparation', 'Supplier and app startup']
        ] + ($retirement === null ? [] : ['retirement' => $retirement]);
        if ($report) {
            echo Native::json($result, JSON_PRETTY_PRINT)."\n";
        }

        return $result;
    }

    /**
     * Writes an assignment or reservation preview from the enrolled zone owner
     */
    public static function planApp(
        string $supplier,
        Installation $owner,
        string $slug,
        ?string $appRoot,
        bool $sameCheckout
    ): void {
        $data = DomainBinding::inventory($supplier);
        $app = $appRoot === null ? null : IngressClient::target($appRoot);
        $appRepositoryId = $app === null ? null : (DomainBinding::native($app)[2] ?? Native::uuid());
        DomainBinding::withApp($data, $owner, $slug, $app, $appRepositoryId, $sameCheckout);
        $project = $data['projects'][$owner->main];
        $zone = $project['namespace'];
        $names = [];
        if ($sameCheckout) {
            foreach ($project['bindings'] as $binding) {
                $names[$binding['host']] = DomainBinding::namedHost($zone, $binding, $slug);
            }
        }
        $path = self::plans($supplier).'/'.Native::uuid().'.json';
        Native::writePrivate($path, Native::json([
            'version'    => $sameCheckout ? 3 : 2,
            'owner'      => $supplier,
            'zone_owner' => self::identity($owner),
            'namespace'  => $zone,
            'app'        => $app === null ? null : self::identity($app),
            'app_id'     => $appRepositoryId,
            'slug'       => $slug,
            'previous'   => hash('sha256', DomainBinding::document($data))
        ], JSON_PRETTY_PRINT)."\n");
        $otherEffect = $app === null ? 'Reserve an unbound name' : 'Enroll app without a checkout binding';
        $effect = $sameCheckout ? 'Assign an app to the zone owner’s existing checkout bindings' : $otherEffect;
        echo Native::json([
            'plan'             => $path,
            'zone_owner'       => $owner->main,
            'namespace'        => $zone,
            'app_project_root' => $sameCheckout ? $owner->main : $app?->main,
            'app_slug'         => $slug,
            'primary_name'     => $slug.'.'.$zone,
            'worktree_name'    => '{wt-slug}-'.$slug.'.'.$zone,
            'checkout_names'   => (object) $names,
            'effect'           => $effect
        ], JSON_PRETTY_PRINT)."\n";
    }

    /**
     * Validates and applies the prepared plan to the registry
     *
     * @phpstan-param array<string,string>|null $expectedRetirement
     */
    public static function apply(string $supplier, string $path, ?array $expectedRetirement = null): void
    {
        Native::require(
            dirname($path) === self::plans($supplier) && realpath($path) === $path && is_file($path),
            'Apply requires the exact prepared local-domain plan path'
        );
        DomainBinding::locked($supplier, static function () use ($supplier, $path, $expectedRetirement): void {
            $proposal = json_decode(Native::read($path), true, flags: JSON_THROW_ON_ERROR);
            Native::require(
                $expectedRetirement === null || (($proposal['retirement'] ?? null) === $expectedRetirement
                    && ($proposal['version'] ?? null) === 1
                    && array_key_exists('desired', $proposal) && $proposal['desired'] === null),
                'Prepared plan does not match the original binding retirement'
            );
            Native::require(
                in_array($proposal['version'] ?? null, [1, 2, 3], true) && ($proposal['owner'] ?? null) === $supplier,
                'Foreign or unknown proposal'
            );
            if ($proposal['version'] !== 1) {
                $owner = IngressClient::target($proposal['zone_owner']['root']);
                $app = $proposal['app'] === null ? null : IngressClient::target($proposal['app']['root']);
                $data = DomainBinding::inventory($supplier);
                Native::require(
                    self::identity($owner) === $proposal['zone_owner']
                    && ($app === null ? null : self::identity($app)) === $proposal['app']
                    && ($data['projects'][$owner->main]['namespace'] ?? null) === $proposal['namespace']
                    && hash('sha256', DomainBinding::document($data)) === $proposal['previous'],
                    'Registrations or checkout changed since preview; prepare a fresh plan'
                );
                $appRepositoryId = $proposal['app_id'] ?? null;
                $next = DomainBinding::withApp(
                    $data,
                    $owner,
                    $proposal['slug'],
                    $app,
                    $appRepositoryId,
                    $proposal['version'] === 3
                );
                if (
                    $next['version'] === 4 && $data['version'] !== 4
                    && Native::exists(Ingress::state($supplier).'/compose.json')
                ) {
                    Ingress::validate($supplier);
                }
                if ($app !== null && $appRepositoryId !== null) {
                    [, $marker, $previous] = DomainBinding::native($app);
                    DomainBinding::claim($marker, $previous, $appRepositoryId);
                }
                DomainBinding::write($supplier, $next);
                Native::require(unlink($path), 'Registration applied but consumed plan could not be removed');

                return;
            }
            Native::require(array_key_exists('desired', $proposal), 'Missing planned binding');
            $root = $proposal['root'];
            $checkout = $proposal['checkout'];
            $target = IngressClient::target(
                $root,
                $root === $checkout ? null : $checkout,
                bindingRemoval: isset($proposal['enrolled_locator']) && $proposal['desired'] === null
            );
            $data = DomainBinding::inventory($supplier);
            [$key, , $id] = DomainBinding::native($target);
            Native::require(
                $target->checkout === $checkout && $target->project === $proposal['project']
                && $target->enrolledLocatorPin === ($proposal['enrolled_locator'] ?? null)
                && $key === $proposal['git_admin'] && $id === $proposal['marker']
                && Native::text(['git', 'rev-parse', 'HEAD'], $target->checkout) === $proposal['head']
                && hash('sha256', DomainBinding::document($data)) === $proposal['previous'],
                'Registrations or checkout changed since preview; prepare a fresh plan'
            );
            $zone = $proposal['namespace'];
            $desired = $proposal['desired'];
            $choice = $proposal['tool'] ?? null;
            Native::require(
                $choice === null || ($desired !== null && is_array($choice)),
                'Invalid browser tool plan'
            );
            if ($desired !== null) {
                $recomputed = DomainBinding::desired(
                    $target,
                    $zone,
                    $desired['task'] === null,
                    $desired['task'],
                    $desired['id'],
                    isset($desired['mailpit']) ? $desired['mailpit'] !== false : null,
                    $data['projects'][$root]['app'] ?? null
                );
                $current = DomainBinding::current($target, $supplier);
                Native::require(
                    $desired === self::withTools($target, $current, $recomputed, $choice),
                    'Invalid planned binding'
                );
            }
            $retirement = $proposal['retirement'] ?? null;
            if ($desired === null) {
                $current = DomainBinding::current($target, $supplier, remove: true);
                Native::require(isset($data['registry_id']) && $current !== null && DomainRetirement::valid($retirement)
                    && basename($path) === $retirement['operation'].'.json'
                    && $retirement === DomainRetirement::proof(
                        $supplier,
                        $data['registry_id'],
                        $retirement['operation'],
                        $target,
                        $current
                    ), 'Retirement identity changed; prepare a fresh plan');
            }
            DomainBinding::persist($supplier, $data, $target, $zone, $desired, $retirement);
            Native::require(unlink($path), 'Registration applied but consumed plan could not be removed');
        });
        echo "Local registration applied; DNS, trust, proxy and application state were not changed.\n";
    }

    /**
     * Changes only the selected tool, preserving the exact origins of existing authorizations
     *
     * @phpstan-param Binding|null $current
     * @phpstan-param Binding $desired
     * @phpstan-param array<array-key,mixed>|null $choice
     * @phpstan-return Binding
     */
    private static function withTools(Installation $target, ?array $current, array $desired, ?array $choice): array
    {
        $tools = $current['tools'] ?? [];
        Native::require(
            ($tools === [] && $choice === null) || ($current !== null && $current['host'] === $desired['host']),
            'Bind the checkout first; withdraw existing browser tools before changing its hostname'
        );
        if ($choice !== null) {
            Native::require(
                ($current['mailpit'] ?? null) === ($desired['mailpit'] ?? null),
                'Plan the browser tool change separately from Mailpit'
            );
            $name = $choice['name'] ?? null;
            $state = $choice['state'] ?? null;
            Native::require(is_string($name) && in_array($state, ['on', 'off'], true), 'Invalid browser tool plan');
            DomainTool::host($name, $desired['host']);
            if ($state === 'on') {
                Native::require(
                    DomainTool::declaration($target, $name) === ($choice['declaration'] ?? null),
                    'Browser tool declaration changed since preview; prepare a fresh plan'
                );
                $tools[$name] = $target->project;
            } else {
                if (!isset($tools[$name])) {
                    DomainTool::declaration($target, $name);
                }
                unset($tools[$name]);
            }
        }
        ksort($tools);

        return $tools === [] ? $desired : $desired + ['tools' => $tools];
    }

    /**
     * Lists the exact authorized tool URLs for approval and retirement
     *
     * @phpstan-param Binding|null $binding
     * @return list<string>
     */
    private static function toolUrls(?array $binding): array
    {
        return $binding === null ? [] : array_map(
            static fn (string $host): string => 'https://'.$host,
            array_keys(DomainTool::routes($binding))
        );
    }

    /**
     * Identifies the primary checkout and its native Git metadata for apply
     *
     * @return array{
     *     root: string, project: string, git_dir: string, device: int, inode: int, marker: string|null, head: string
     * }
     */
    private static function identity(Installation $target): array
    {
        [, $marker, $id] = DomainBinding::native($target);
        $git = dirname($marker);
        clearstatcache(true, $git);
        $stat = stat($git);
        Native::require($stat !== false, 'Cannot inspect native Git directory');

        return [
            'root'    => $target->main,
            'project' => $target->project,
            'git_dir' => $git,
            'device'  => $stat['dev'],
            'inode'   => $stat['ino'],
            'marker'  => $id,
            'head'    => Native::text(['git', 'rev-parse', 'HEAD'], $target->checkout)
        ];
    }

    /**
     * Resolves the supplier's owned preview directory
     */
    private static function plans(string $supplier): string
    {
        $path = dirname(DomainBinding::registry($supplier)).'/domains/plans';
        Native::require(Native::canonical($path) === $path && !is_link($path), 'Aliased plan directory refused');

        return $path;
    }
}
