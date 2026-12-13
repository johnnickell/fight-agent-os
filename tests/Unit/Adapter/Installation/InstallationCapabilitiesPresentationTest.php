<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Installation;

use App\Adapter\Http\Action\Api\V1\Installation\GetInstallationCapabilitiesAction;
use App\Adapter\Http\Responder\Api\V1\Installation\InstallationCapabilitiesResponder;
use App\Application\Installation\ApprovedRootCapability;
use App\Application\Installation\Capability;
use App\Application\Installation\CapabilityReading;
use App\Application\Installation\CapabilityReason;
use App\Application\Installation\View\CapabilityView;
use App\Application\Installation\View\InstallationCapabilitiesView;
use DateTimeImmutable;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Messaging\Query\QueryBus;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Checks presentation without a second authority model or reliance on infrastructure
 */
final class InstallationCapabilitiesPresentationTest extends TestCase
{
    /**
     * Keeps all reason messages safe and uses the same field allowlist in both representations
     */
    public function testSafeRepresentations(): void
    {
        $now = new DateTimeImmutable('2026-01-01T00:00:00Z');
        $rows = [];
        foreach (CapabilityReason::cases() as $reason) {
            $reading = new CapabilityReading($reason, roots: [
                new ApprovedRootCapability('root:demo', true, true, true, true, $reason)
            ]);
            $stale = $reason === CapabilityReason::STALE;
            $rows[] = new CapabilityView(Capability::APPROVED_ROOTS, $reading, $now, $stale);
        }
        $queryBus = $this->createStub(QueryBus::class);
        $queryBus->method('fetch')->willReturn(new InstallationCapabilitiesView($now, $rows));
        $action = new GetInstallationCapabilitiesAction($queryBus, self::responder());
        $getRequest = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/installation/capabilities');
        $json = $action->handle($getRequest);
        $report = json_decode((string) $json->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $text = (string) $action->handle($getRequest->withHeader('Accept', 'TEXT/PLAIN'))->getBody();
        $states = ['healthy', 'not_checkable', 'unavailable', 'degraded', 'unsupported', 'stale'];
        foreach ($report['data']['capabilities'] as $index => $item) {
            self::assertSame(CapabilityReason::cases()[$index]->value, $item['reason_code']);
            self::assertContains($item['observed_state'], $states);
            self::assertNotSame('', $item['explanation']);
            self::assertStringContainsString($item['explanation'], $text);
        }
        self::assertStringContainsString('write_granted=yes, writable=yes', $text);
    }

    /**
     * Rejects the wrong internal query result rather than sending an unsafe object
     */
    public function testUnexpectedViewFailsClosed(): void
    {
        $queryBus = $this->createStub(QueryBus::class);
        $queryBus->method('fetch')->willReturn('private exception marker');
        $action = new GetInstallationCapabilitiesAction($queryBus, self::responder());
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Installation diagnostics are unavailable.');
        $action->handle(new ServerRequestFactory()->createServerRequest('GET', '/api/v1/installation/capabilities'));
    }

    /**
     * Rejects input that is not the supplier's safe locator
     */
    public function testInvalidRootLocatorDoesNotReflectAPath(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid approved-root locator.');
        $reason = CapabilityReason::NOT_MOUNTED;
        new ApprovedRootCapability('/private/fixture-marker', false, false, false, false, $reason);
    }

    /**
     * Preserves the maximum root inventory even for an injected probe
     */
    public function testBoundsRootCount(): void
    {
        $root = new ApprovedRootCapability('root:demo', true, false, false, false, CapabilityReason::UNHEALTHY);
        $this->expectException(InvalidArgumentException::class);
        new CapabilityReading(CapabilityReason::UNHEALTHY, roots: array_fill(0, 17, $root));
    }

    /**
     * Builds the actual response factories without a test-specific transport
     */
    private static function responder(): InstallationCapabilitiesResponder
    {
        $responseFactory = new ResponseFactory();

        return new InstallationCapabilitiesResponder(
            new JSendResponseFactory($responseFactory, new StreamFactory()),
            $responseFactory
        );
    }
}
