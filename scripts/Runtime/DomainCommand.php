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
            $mailpit === null || (!$remove && $primary && in_array($mailpit, ['on', 'off'], true)),
            'Select --mailpit on or --mailpit off with --primary only'
        );
        $wasEnabled = (bool) ($current['mailpit'] ?? false);
        $enable = $mailpit === null ? (isset($current['mailpit']) ? $wasEnabled : null) : $mailpit === 'on';
        $desired = $remove ? null : DomainBinding::desired(
            $target,
            $zone,
            $primary,
            $task,
            $id ?? Native::uuid(),
            $enable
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
        $inbox = 'mail.'.$zone;
        $url = DomainBinding::mailNamespace($inbox) === null ? null : 'https://'.$inbox;
        echo Native::json([
            'plan'                => $path,
            'checkout'            => $target->checkout,
            'previous_host'       => $current['host'] ?? null,
            'next_host'           => $desired['host'] ?? null,
            ...($primary || $wasEnabled ? [
                'mailpit_url'                => $url,
                'mailpit_previously_enabled' => $wasEnabled,
                'mailpit_enabled'            => $willBeEnabled
            ] : []),
            'effects'             => $effects,
            'separate_operations' => ['DNS enrollment', 'Project leaf preparation', 'Supplier and app startup']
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
                ($proposal['version'] ?? null) === 1 && ($proposal['owner'] ?? null) === $supplier,
                'Foreign or unknown proposal'
            );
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
                    isset($desired['mailpit']) ? $desired['mailpit'] !== false : null
                ), 'Invalid planned binding');
            }
            DomainBinding::persist($supplier, $data, $target, $zone, $desired);
            Native::require(unlink($path), 'Registration applied but consumed plan could not be removed');
        });
        echo "Local registration applied; DNS, trust, proxy and application state were not changed.\n";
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
