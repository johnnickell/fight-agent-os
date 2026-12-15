<?php

declare(strict_types=1);

namespace Fight\Runtime;

use RuntimeException;
use Throwable;

/**
 * Class DomainRetirement
 *
 * Verifies committed local-domain retirement separately from cleanup eligibility
 *
 * @phpstan-import-type Binding from DomainBinding
 * @phpstan-import-type Registry from DomainBinding
 */
final class DomainRetirement
{
    /**
     * Checks for a usable registry without treating missing state as empty
     *
     * @return array{string,Registry|null}
     */
    public static function inventory(string $supplier, ?string $expected = null): array
    {
        try {
            $path = DomainBinding::registry($supplier);
            if (self::absent($path)) {
                return ['missing', null];
            }
            if (!is_file($path)) {
                return ['invalid', null];
            }
            if (!is_readable($path)) {
                return ['unreadable', null];
            }
            $data = DomainBinding::inventory($supplier, required: true);
        } catch (RuntimeException $error) {
            return [str_starts_with($error->getMessage(), 'Cannot read ') ? 'unreadable' : 'invalid', null];
        } catch (Throwable) {
            return ['invalid', null];
        }
        if ($expected !== null && ($data['registry_id'] ?? null) !== $expected) {
            return ['replaced', null];
        }

        return [isset($data['registry_id']) ? 'available' : 'legacy', $data];
    }

    /**
     * Records the exact registry, repository, checkout and binding before retirement
     *
     * @phpstan-param Binding $binding
     * @phpstan-return array<string,string>
     */
    public static function proof(
        string $supplier,
        string $registryId,
        string $operation,
        Installation $target,
        array $binding
    ): array {
        [$key, $marker, $id] = DomainBinding::native($target);
        Native::require(isset($binding['instance']), 'Initialize the original registry before planning retirement');

        return [
            'operation'   => $operation,
            'registry_id' => $registryId,
            'supplier'    => $supplier,
            'root'        => $target->main,
            'checkout'    => $target->checkout,
            'git_admin'   => $key,
            'repository'  => self::repositoryPin(DomainBinding::native(IngressClient::target($target->main))),
            'native'      => self::nativePin($target->checkout, dirname($marker), $id),
            'checkout_id' => $binding['id'],
            'host'        => $binding['host'],
            'instance'    => $binding['instance'],
            'mode'        => !$target->isolated ? 'primary' : ($id === $binding['id'] ? 'exact' : 'stale')
        ];
    }

    /**
     * Validates the supported proof shape without treating an input as evidence of retirement
     *
     * @phpstan-assert-if-true array<string,string> $proof
     */
    public static function valid(mixed $proof): bool
    {
        if (!is_array($proof) || count($proof) !== 12) {
            return false;
        }
        foreach (['operation', 'registry_id', 'checkout_id', 'instance'] as $key) {
            if (!is_string($proof[$key] ?? null) || !DomainBinding::uuid($proof[$key])) {
                return false;
            }
        }
        foreach (['supplier', 'root', 'checkout'] as $key) {
            if (!is_string($proof[$key] ?? null) || !str_starts_with($proof[$key], '/')) {
                return false;
            }
        }
        foreach (['repository', 'native'] as $key) {
            if (!is_string($proof[$key] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $proof[$key]) !== 1) {
                return false;
            }
        }

        return is_string($proof['host'] ?? null) && DomainBinding::namespace($proof['host']) !== null
            && is_string($proof['git_admin'] ?? null) && ($proof['git_admin'] === '.'
                || array_intersect(['', '.', '..'], explode('/', $proof['git_admin'])) === [])
            && in_array($proof['mode'] ?? null, ['exact', 'primary', 'stale'], true);
    }

    /**
     * Reports durable retirement and whether the exact native checkout still qualifies
     *
     * @phpstan-param array<string,string> $proof
     * @phpstan-return array{state: string, cleanup: string}
     */
    public static function result(string $supplier, array $proof): array
    {
        $hold = ['cleanup' => 'hold'];
        if ($supplier !== $proof['supplier']) {
            return ['state' => 'foreign'] + $hold;
        }
        [$availability, $data] = self::inventory($supplier, $proof['registry_id']);
        if ($availability !== 'available') {
            return ['state' => $availability] + $hold;
        }
        $entry = $data['retirements'][$proof['operation']] ?? null;
        if ($entry === null) {
            return ['state' => 'uncommitted'] + $hold;
        }
        $recorded = $entry['proof'];
        ksort($recorded);
        ksort($proof);
        if ($recorded !== $proof) {
            return ['state' => 'foreign'] + $hold;
        }
        $cleanup = 'hold';
        if (!$entry['superseded'] && $proof['mode'] === 'exact') {
            try {
                $cleanup = self::checkoutState($proof);
            } catch (Throwable) {
                // Git or filesystem uncertainty must not erase the historical retirement.
            }
        }

        return ['state' => 'retired', 'cleanup' => $cleanup];
    }

    /**
     * Runs the consumer's synchronous guarded command while holding the registry writer lock
     *
     * @phpstan-param array<string,string> $proof
     * @phpstan-param list<string> $command
     */
    public static function guard(string $supplier, array $proof, string $phase, array $command): void
    {
        Native::require(in_array($phase, ['registered', 'removed'], true), 'Select registered or removed cleanup');
        Native::require(str_starts_with($command[0] ?? '', '/'), 'Select an absolute guarded command');
        DomainBinding::locked($supplier, static function ($lock) use ($supplier, $proof, $phase, $command): void {
            $result = self::result($supplier, $proof);
            Native::require(
                $result['cleanup'] === $phase,
                'Retirement does not authorize this cleanup phase ('.$result['state'].', '.$result['cleanup'].')'
            );
            // Inherit the lock so interruption of this parent cannot release it while the child is still acting.
            $process = @proc_open($command, [STDIN, STDOUT, STDERR, $lock], $pipes);
            Native::require(is_resource($process), 'Cannot start guarded cleanup command');
            $exit = proc_close($process);
            Native::require(
                $exit === 0,
                'Guarded cleanup did not confirm success (exit '.$exit.'); reconcile before retry'
            );
        }, readOnly: true);
    }

    /**
     * Verifies the original repository and either the live original checkout or its complete absence
     *
     * @param array<string,string> $proof
     */
    private static function checkoutState(array $proof): string
    {
        $root = $proof['root'];
        $checkout = $proof['checkout'];
        $repository = DomainBinding::native(IngressClient::target($root));
        $common = $repository[3];
        if (self::repositoryPin($repository) !== $proof['repository']) {
            return 'hold';
        }
        $registrations = Native::registrations($root);
        if (in_array($checkout, array_column($registrations, 'path'), true)) {
            $target = IngressClient::target($root, $checkout, bindingRemoval: true);
            [$key, $marker, $id] = DomainBinding::native($target);
            $matches = $key === $proof['git_admin']
                && self::nativePin($checkout, dirname($marker), $id) === $proof['native'];

            return $matches ? 'registered' : 'hold';
        }

        return self::absent($checkout) && self::absent($common.'/'.$proof['git_admin']) ? 'removed' : 'hold';
    }

    /**
     * Checks absence only through a searchable ancestor
     */
    private static function absent(string $path): bool
    {
        if (Native::exists($path)) {
            return false;
        }
        Native::require(Native::canonical($path) === $path, 'Aliased absence refused');
        $parent = dirname($path);
        while (!Native::exists($parent) && dirname($parent) !== $parent) {
            $parent = dirname($parent);
        }
        Native::require(is_dir($parent) && !is_link($parent) && is_executable($parent), 'Cannot read path ancestry');
        for ($ancestor = dirname($parent); $ancestor !== dirname($ancestor); $ancestor = dirname($ancestor)) {
            Native::require(is_executable($ancestor), 'Cannot read path ancestry');
        }

        return true;
    }

    /**
     * Identifies the native directories and marker independently of branch or HEAD
     */
    private static function nativePin(string $checkout, string $git, ?string $marker): string
    {
        return hash('sha256', Native::json([self::directory($checkout), self::directory($git), $marker]));
    }

    /**
     * Identifies the canonical repository and its primary native UUID when present
     *
     * @param array{string,string,string|null,string} $repository
     */
    private static function repositoryPin(array $repository): string
    {
        return hash('sha256', Native::json([self::directory($repository[3]), $repository[2]]));
    }

    /**
     * Identifies a canonical native directory without depending on its contents
     */
    private static function directory(string $path): string
    {
        clearstatcache(true, $path);
        Native::require(realpath($path) === $path && is_dir($path), 'Native directory unavailable');
        $stat = stat($path);
        Native::require($stat !== false, 'Native directory identity unavailable');

        return hash('sha256', Native::json([$path, $stat['dev'], $stat['ino']]));
    }
}
