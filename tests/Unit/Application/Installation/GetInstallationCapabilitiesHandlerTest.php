<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Installation;

use App\Adapter\Http\Responder\Api\V1\Installation\InstallationCapabilitiesData;
use App\Application\Installation\Capability;
use App\Application\Installation\CapabilityReading;
use App\Application\Installation\CapabilityReason;
use App\Application\Installation\InstallationProbe;
use App\Application\Installation\Query\GetInstallationCapabilities;
use App\Application\Installation\QueryHandler\GetInstallationCapabilitiesHandler;
use App\Domain\Workspace\Workspace\Query\FindInitialWorkspace;
use DateTimeImmutable;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Checks the finite inventory, fresh observations and explicit stale presentation
 */
final class GetInstallationCapabilitiesHandlerTest extends TestCase
{
    /**
     * Collects each capability once and distinguishes old reads from current other failures
     */
    public function testAggregatesTheInventoryWithOneFreshPass(): void
    {
        $probe = new class implements InstallationProbe {
            /** @var list<Capability> */
            public array $observed = [];

            /**
             * @inheritDoc
             */
            public function observe(Capability $capability): CapabilityReading
            {
                $this->observed[] = $capability;

                return new CapabilityReading(match ($capability) {
                    Capability::PLANNING_STORAGE => CapabilityReason::TIMEOUT,
                    Capability::APPROVED_ROOTS => CapabilityReason::NOT_MOUNTED,
                    Capability::MIGRATIONS => CapabilityReason::MIGRATION_REQUIRED,
                    default => CapabilityReason::AVAILABLE,
                });
            }
        };
        $start = new DateTimeImmutable('2026-01-01T12:00:00Z');
        $active = $start->modify('+8 seconds');
        $reported = $start->modify('+15 seconds');
        $clockCalls = 0;
        $handler = new GetInstallationCapabilitiesHandler(
            $probe,
            static function () use (&$clockCalls, $start, $active, $reported): DateTimeImmutable {
                return match ($clockCalls++) {
                    0 => $start,
                    8 => $reported,
                    default => $active,
                };
            }
        );
        $request = GetInstallationCapabilities::fromArray([]);
        self::assertSame([], $request->toArray());
        self::assertSame(GetInstallationCapabilities::class, GetInstallationCapabilitiesHandler::queryRegistration());
        $query = QueryMessage::create($request);
        $result = $handler->handle($query);
        $data = new InstallationCapabilitiesData($result)->toArray();
        self::assertSame(Capability::cases(), $probe->observed);
        self::assertSame(1, $data['schema_version']);
        self::assertSame('2026-01-01T12:00:15+00:00', $data['reported_at']);
        self::assertSame('stale', $data['capabilities'][0]['observed_state']);
        self::assertSame('stale', $data['capabilities'][0]['reason_code']);
        self::assertSame('2026-01-01T12:00:00+00:00', $data['capabilities'][0]['observed_at']);
        self::assertSame('fresh', $data['capabilities'][2]['freshness']);
        self::assertSame('degraded', $data['capabilities'][2]['observed_state']);
        self::assertSame('migration_required', $data['capabilities'][2]['reason_code']);
        self::assertSame('not_mounted', $data['capabilities'][4]['reason_code']);
        self::assertSame('unavailable', $data['capabilities'][5]['observed_state']);
        self::assertSame('timeout', $data['capabilities'][5]['reason_code']);
        $handler->handle($query);
        self::assertSame([...Capability::cases(), ...Capability::cases()], $probe->observed);
    }

    /**
     * Rejects a mismatched bus message before running any probe
     */
    public function testRejectsUnexpectedQuery(): void
    {
        $handler = new GetInstallationCapabilitiesHandler(
            $this->createStub(InstallationProbe::class),
            static fn(): never => self::fail('Unexpected query reached the clock.')
        );
        $this->expectException(InvalidArgumentException::class);
        $handler->handle(QueryMessage::create(new FindInitialWorkspace()));
    }
}
