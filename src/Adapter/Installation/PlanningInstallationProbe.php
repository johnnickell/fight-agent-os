<?php

declare(strict_types=1);

namespace App\Adapter\Installation;

use App\Application\Installation\ApprovedRootCapability;
use App\Application\Installation\Capability;
use App\Application\Installation\CapabilityReading;
use App\Application\Installation\CapabilityReason;
use App\Application\Installation\CapabilityVersion;
use App\Application\Installation\InstallationProbe;
use Closure;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Class PlanningInstallationProbe
 *
 * Observes only the declared services without credentials on HTTP, retries, redirects or corrective operations
 */
final readonly class PlanningInstallationProbe implements InstallationProbe
{
    private const float TIMEOUT_SECONDS = 1.5;

    /**
     * Constructs PlanningInstallationProbe
     *
     * @phpstan-param Closure(list<string>, float): Process $processFactory
     */
    public function __construct(
        private string $worker,
        private string $httpsOrigin,
        private Closure $processFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function observe(Capability $capability): CapabilityReading
    {
        try {
            return match ($capability) {
                Capability::APPLICATION => new CapabilityReading(
                    CapabilityReason::AVAILABLE,
                    CapabilityVersion::read(PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'.'.PHP_RELEASE_VERSION)
                ),
                Capability::POSTGRESQL, Capability::MIGRATIONS => $this->database($capability),
                Capability::HTTPS_INGRESS => $this->ingress(),
                Capability::APPROVED_ROOTS => $this->approvedRoots(),
                Capability::PLANNING_STORAGE => $this->http('http://seaweedfs:8333/', 403),
                Capability::MAILPIT => $this->http('http://mailcatcher:8025/readyz', 200),
                Capability::PERSISTENCE => new CapabilityReading(CapabilityReason::PERSISTENCE_NOT_VERIFIED),
            };
        } catch (ProcessTimedOutException) {
            return new CapabilityReading(CapabilityReason::TIMEOUT);
        }
    }

    /**
     * Returns only the isolated database check's release number or fixed reason
     */
    private function database(Capability $capability): CapabilityReading
    {
        $value = $this->runWorker($capability);
        if ($value === null) {
            return new CapabilityReading(CapabilityReason::INTERNAL_UNAVAILABLE);
        }
        $version = $capability === Capability::POSTGRESQL ? CapabilityVersion::read($value) : null;
        $migrations = $capability === Capability::MIGRATIONS;
        $reason = match ($value) {
            'not_configured' => CapabilityReason::NOT_CONFIGURED,
            'unreachable' => CapabilityReason::UNREACHABLE,
            'available', 'not_checkable', 'migration_required', 'migration_mismatch' =>
                $migrations ? CapabilityReason::from($value) : CapabilityReason::MALFORMED_RESPONSE,
            default => CapabilityReason::MALFORMED_RESPONSE,
        };

        return new CapabilityReading($version === null ? $reason : CapabilityReason::AVAILABLE, $version);
    }

    /**
     * Checks only the configured origin, without reflecting it or accepting an override from the caller
     */
    private function ingress(): CapabilityReading
    {
        if ($this->httpsOrigin === '') {
            return new CapabilityReading(CapabilityReason::NOT_CONFIGURED);
        }
        if ($this->httpsOrigin === 'https://localhost:18443') {
            // Container localhost is not the operator's host port.
            return new CapabilityReading(CapabilityReason::NOT_CHECKABLE);
        }
        if (preg_match('/\Ahttps:\/\/[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?\z/', $this->httpsOrigin) !== 1) {
            return new CapabilityReading(CapabilityReason::UNSUPPORTED);
        }

        return $this->http($this->httpsOrigin.'/', 200, 'text/html');
    }

    /**
     * Reads only a status and the expected media type from a declared HTTP target
     */
    private function http(string $url, int $expected, ?string $mediaType = null): CapabilityReading
    {
        $process = ($this->processFactory)([
            'curl', '-q', '--silent', '--noproxy', '*', '--proto', '=http,https', '--max-time', '1.25',
            '--max-filesize', '32768', '--output', '/dev/null', '--write-out', '%{http_code} %{content_type}',
            '--url', $url
        ], self::TIMEOUT_SECONDS);
        $exit = $process->run();
        if ($exit !== 0) {
            return new CapabilityReading(match ($exit) {
                5, 6, 7, 52, 55, 56 => CapabilityReason::UNREACHABLE,
                28 => CapabilityReason::TIMEOUT,
                35, 51, 60, 77 => CapabilityReason::HTTPS_UNVERIFIED,
                1, 8, 18, 63 => CapabilityReason::MALFORMED_RESPONSE,
                default => CapabilityReason::INTERNAL_UNAVAILABLE,
            });
        }
        if (preg_match('/\A([1-5][0-9]{2}) ([^\r\n]{0,255})\z/', $process->getOutput(), $matches) !== 1) {
            return new CapabilityReading(CapabilityReason::MALFORMED_RESPONSE);
        }
        if ((int) $matches[1] !== $expected) {
            return new CapabilityReading(CapabilityReason::UNHEALTHY);
        }
        if ($expected === 403) {
            $mediaType = 'application/xml';
        }
        if ($mediaType !== null && strtolower(trim(explode(';', $matches[2], 2)[0])) !== $mediaType) {
            return new CapabilityReading(CapabilityReason::MALFORMED_RESPONSE);
        }

        return new CapabilityReading(
            $expected === 403 ? CapabilityReason::STORAGE_RESPONDING : CapabilityReason::AVAILABLE
        );
    }

    /**
     * Projects the approved-root supplier's bounded metadata without paths, descendants or raw errors
     */
    private function approvedRoots(): CapabilityReading
    {
        $raw = $this->runWorker(Capability::APPROVED_ROOTS);
        if ($raw === null) {
            return new CapabilityReading(CapabilityReason::INTERNAL_UNAVAILABLE);
        }
        $facts = strlen($raw) <= 8192 ? json_decode($raw, true, 8) : null;
        if (
            !is_array($facts) || !array_key_exists('reason', $facts)
            || !isset($facts['roots']) || !is_array($facts['roots']) || !array_is_list($facts['roots'])
            || count($facts['roots']) > 16
        ) {
            return new CapabilityReading(CapabilityReason::MALFORMED_RESPONSE);
        }
        if ($facts['reason'] === 'no_configuration_mount' || ($facts['reason'] === null && $facts['roots'] === [])) {
            return new CapabilityReading(CapabilityReason::NOT_CONFIGURED);
        }
        $reason = match ($facts['reason']) {
            null => CapabilityReason::AVAILABLE,
            'configuration_unavailable' => CapabilityReason::MALFORMED_RESPONSE,
            default => CapabilityReason::NOT_CHECKABLE,
        };
        $roots = [];
        foreach ($facts['roots'] as $root) {
            if (
                !is_array($root) || !array_key_exists('reason', $root)
                || !is_string($root['locator'] ?? null) || !is_bool($root['mounted'] ?? null)
                || !is_bool($root['readable'] ?? null) || !is_bool($root['writeGranted'] ?? null)
                || !is_bool($root['writable'] ?? null)
            ) {
                return new CapabilityReading(CapabilityReason::MALFORMED_RESPONSE);
            }
            $rootReason = match ($root['reason']) {
                null => CapabilityReason::AVAILABLE,
                'exact_mount_not_observed' => CapabilityReason::NOT_MOUNTED,
                'mount_table_unavailable' => CapabilityReason::NOT_CHECKABLE,
                'unexpected_mount', 'access_unavailable' => CapabilityReason::UNHEALTHY,
                default => CapabilityReason::MALFORMED_RESPONSE,
            };
            if ($reason === CapabilityReason::AVAILABLE && $rootReason !== CapabilityReason::AVAILABLE) {
                $reason = $rootReason;
            }
            $roots[] = new ApprovedRootCapability(
                $root['locator'],
                $root['mounted'],
                $root['readable'],
                $root['writeGranted'],
                $root['writable'],
                $rootReason
            );
        }

        return new CapabilityReading($reason, roots: $roots);
    }

    /**
     * Bounds local filesystem and database calls, including connection and statement waits
     */
    private function runWorker(Capability $capability): ?string
    {
        $process = ($this->processFactory)([
            PHP_BINDIR.'/php', '-d', 'display_errors=0', '-d', 'log_errors=0', $this->worker, $capability->value
        ], self::TIMEOUT_SECONDS);

        return $process->run() === 0 ? $process->getOutput() : null;
    }
}
