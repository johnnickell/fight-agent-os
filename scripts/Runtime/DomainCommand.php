<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class DomainCommand
 *
 * Previews and applies explicit checkout registration changes
 */
final class DomainCommand
{
    /**
     * Writes a preview bound to the registry and exact checkout identity
     */
    public static function plan(
        string $supplier,
        Installation $target,
        ?string $zone,
        ?string $task,
        bool $primary,
        bool $remove,
        ?string $mailpit
    ): void {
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
        $willBeEnabled = (bool) ($desired['mailpit'] ?? false);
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
            'desired'   => $desired
        ];
        $path = self::plans($supplier).'/'.Native::uuid().'.json';
        Native::writePrivate($path, Native::json($proposal, JSON_PRETTY_PRINT)."\n");
        $effects = [$remove ? 'Remove selected hostname binding' : 'Register project namespace and Checkout UUID'];
        if ($wasEnabled !== $willBeEnabled) {
            $effects[] = $willBeEnabled ? 'Authorize the Mailpit HTTPS inbox' : 'Withdraw Mailpit HTTPS authorization';
        }
        $inbox = DomainBinding::mailHost($desired['host'] ?? $current['host'] ?? '');
        echo Native::json([
            'plan'                       => $path,
            'checkout'                   => $target->checkout,
            'previous_host'              => $current['host'] ?? null,
            'next_host'                  => $desired['host'] ?? null,
            'mailpit_url'                => $inbox === null ? null : 'https://'.$inbox,
            'mailpit_previously_enabled' => $wasEnabled,
            'mailpit_enabled'            => $willBeEnabled,
            'effects'                    => $effects,
            'separate_operations'        => ['DNS enrollment', 'Project leaf preparation', 'Supplier and app startup']
        ], JSON_PRETTY_PRINT)."\n";
    }

    /**
     * Writes an assignment or reservation preview from the enrolled zone owner
     */
    public static function planApp(string $supplier, Installation $owner, string $slug, ?string $appRoot): void
    {
        $data = DomainBinding::inventory($supplier);
        $app = $appRoot === null ? null : IngressClient::target($appRoot);
        $appId = $app === null ? null : (DomainBinding::native($app)[2] ?? Native::uuid());
        DomainBinding::withApp($data, $owner, $slug, $app, $appId);
        $zone = $data['projects'][$owner->main]['namespace'];
        $path = self::plans($supplier).'/'.Native::uuid().'.json';
        Native::writePrivate($path, Native::json([
            'version'    => 2,
            'owner'      => $supplier,
            'zone_owner' => self::identity($owner),
            'namespace'  => $zone,
            'app'        => $app === null ? null : self::identity($app),
            'app_id'     => $appId,
            'slug'       => $slug,
            'previous'   => hash('sha256', DomainBinding::document($data))
        ], JSON_PRETTY_PRINT)."\n");
        echo Native::json([
            'plan'             => $path,
            'zone_owner'       => $owner->main,
            'namespace'        => $zone,
            'app_project_root' => $app?->main,
            'app_slug'         => $slug,
            'primary_name'     => $slug.'.'.$zone,
            'worktree_name'    => '{wt-slug}-'.$slug.'.'.$zone,
            'effect'           => $app === null ? 'Reserve an unbound name' : 'Enroll app without a checkout binding'
        ], JSON_PRETTY_PRINT)."\n";
    }

    /**
     * Validates and applies the prepared plan to the registry
     */
    public static function apply(string $supplier, string $path): void
    {
        Native::require(
            dirname($path) === self::plans($supplier) && realpath($path) === $path && is_file($path),
            'Apply requires the exact prepared local-domain plan path'
        );
        DomainBinding::locked($supplier, static function () use ($supplier, $path): void {
            $proposal = json_decode(Native::read($path), true, flags: JSON_THROW_ON_ERROR);
            Native::require(
                in_array($proposal['version'] ?? null, [1, 2], true) && ($proposal['owner'] ?? null) === $supplier,
                'Foreign or unknown proposal'
            );
            if ($proposal['version'] === 2) {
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
                $appId = $proposal['app_id'] ?? null;
                $next = DomainBinding::withApp($data, $owner, $proposal['slug'], $app, $appId);
                if ($app !== null && $appId !== null) {
                    [, $marker, $previous] = DomainBinding::native($app);
                    DomainBinding::claim($marker, $previous, $appId);
                }
                DomainBinding::write($supplier, $next);
                Native::require(unlink($path), 'Registration applied but consumed plan could not be removed');

                return;
            }
            $root = $proposal['root'];
            $checkout = $proposal['checkout'];
            $target = IngressClient::target($root, $root === $checkout ? null : $checkout);
            $data = DomainBinding::inventory($supplier);
            [$key, , $id] = DomainBinding::native($target);
            Native::require(
                $target->checkout === $checkout && $target->project === $proposal['project']
                && $key === $proposal['git_admin'] && $id === $proposal['marker']
                && Native::text(['git', 'rev-parse', 'HEAD'], $target->checkout) === $proposal['head']
                && hash('sha256', DomainBinding::document($data)) === $proposal['previous'],
                'Registrations or checkout changed since preview; prepare a fresh plan'
            );
            $zone = $proposal['namespace'];
            $desired = $proposal['desired'];
            if ($desired !== null) {
                Native::require($desired === DomainBinding::desired(
                    $target,
                    $zone,
                    $desired['task'] === null,
                    $desired['task'],
                    $desired['id'],
                    isset($desired['mailpit']) ? $desired['mailpit'] !== false : null,
                    $data['projects'][$root]['app'] ?? null
                ), 'Invalid planned binding');
            }
            DomainBinding::persist($supplier, $data, $target, $zone, $desired);
            Native::require(unlink($path), 'Registration applied but consumed plan could not be removed');
        });
        echo "Local registration applied; DNS, trust, proxy and application state were not changed.\n";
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
