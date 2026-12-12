<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Installation;

use App\Application\Installation\ApprovedRootCapability;
use App\Application\Installation\CapabilityReason;
use App\Application\Installation\View\CapabilityView;
use App\Application\Installation\View\InstallationCapabilitiesView;
use DateTimeInterface;
use Fight\Common\Domain\Type\Arrayable;

/**
 * Class InstallationCapabilitiesData
 *
 * Projects the same allowlisted data into both installation diagnostic representations
 *
 * @phpstan-type Root array{locator: string, configured: true, mounted: bool, readable: bool, write_granted: bool,
 *     writable: bool, reason_code: string}
 * @phpstan-type Reading array{key: string, support_state: string, observed_state: string, version: ?string,
 *     observed_at: string, freshness: string, reason_code: string, explanation: string, approved_roots: list<Root>}
 */
final readonly class InstallationCapabilitiesData implements Arrayable
{
    /**
     * Constructs InstallationCapabilitiesData
     */
    public function __construct(private InstallationCapabilitiesView $view)
    {
    }

    /**
     * Returns the complete safe report
     *
     * @phpstan-return array{schema_version: int, reported_at: string, capabilities: list<Reading>}
     */
    public function toArray(): array
    {
        return [
            'schema_version' => InstallationCapabilitiesView::VERSION,
            'reported_at'    => $this->view->reportedAt()->format(DateTimeInterface::ATOM),
            'capabilities'   => array_map(self::reading(...), $this->view->capabilities())
        ];
    }

    /**
     * Maps one reading without serializing application or runtime objects
     *
     * @return Reading
     */
    private static function reading(CapabilityView $capability): array
    {
        $reading = $capability->reading();
        $reason = $capability->stale() ? CapabilityReason::STALE : $reading->reason();
        $supported = $reading->reason() !== CapabilityReason::UNSUPPORTED;

        return [
            'key'            => $capability->capability()->value,
            'support_state'  => $supported ? 'supported' : 'unsupported',
            'observed_state' => $reason->state(),
            'version'        => $reading->version()?->number(),
            'observed_at'    => $capability->observedAt()->format(DateTimeInterface::ATOM),
            'freshness'      => $capability->stale() ? 'stale' : 'fresh',
            'reason_code'    => $reason->value,
            'explanation'    => $reason->explanation(),
            'approved_roots' => array_map(static fn(ApprovedRootCapability $root): array => [
                'locator'       => $root->locator(),
                'configured'    => true,
                'mounted'       => $root->mounted(),
                'readable'      => $root->readable(),
                'write_granted' => $root->writeGranted(),
                'writable'      => $root->writable(),
                'reason_code'   => $root->reason()->value
            ], $reading->roots())
        ];
    }
}
