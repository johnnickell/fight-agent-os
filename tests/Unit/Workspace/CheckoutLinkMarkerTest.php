<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutLinkMarker;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\FirstLinkMarkerState;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Protects the accepted exact-byte marker contract without relying on Git mutation
 */
final class CheckoutLinkMarkerTest extends TestCase
{
    /**
     * Preserves the historical on-disk spelling and order without adding a WorktreeId
     */
    public function testCanonicalValue(): void
    {
        $workspace = WorkspaceId::generate();
        $project = ProjectId::generate();
        $host = HostId::generate();
        $checkout = CheckoutId::generate();
        $operation = CheckoutLinkOperationId::generate();
        $marker = new CheckoutLinkMarker($workspace, $project, $host, $checkout, 2, $operation);
        self::assertSame('fightagentos.checkoutlink', CheckoutLinkMarker::CONFIG_KEY);
        $format = '{"version":1,"workspace_id":"%s","repository_id":"%s","host_id":"%s",';
        $format .= '"checkout_id":"%s","link_generation":2,"operation_id":"%s"}';
        $exact = sprintf(
            $format,
            $workspace->toString(),
            $project->toString(),
            $host->toString(),
            $checkout->toString(),
            $operation->toString()
        );
        self::assertSame($exact, $marker->value());
        self::assertSame(FirstLinkMarkerState::ABSENT, $marker->observeFirstLink([], []));
        self::assertSame(FirstLinkMarkerState::INTENDED, $marker->observeFirstLink([$exact], []));
        self::assertSame(FirstLinkMarkerState::CONFLICT, $marker->observeFirstLink([$exact], [$exact]));
        self::assertSame(FirstLinkMarkerState::CONFLICT, $marker->observeFirstLink([], ['']));
        $other = new CheckoutLinkMarker($workspace, $project, $host, $checkout, 2, CheckoutLinkOperationId::generate());
        $conflicts = [[$exact, $exact], [''], ["$exact\n"], ['{"version":1,'.substr($exact, 1)], [$other->value()]];
        foreach ($conflicts as $values) {
            self::assertSame(FirstLinkMarkerState::CONFLICT, $marker->observeFirstLink($values, []));
        }
    }

    /**
     * Refuses an invalid intended generation before it can produce any bytes
     */
    public function testRejectsNonPositiveGeneration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CheckoutLinkMarker(
            WorkspaceId::generate(),
            ProjectId::generate(),
            HostId::generate(),
            CheckoutId::generate(),
            0,
            CheckoutLinkOperationId::generate()
        );
    }

    /**
     * Refuses the reserved nil identity even if constructed through the supplier's UUID parser
     */
    public function testRejectsNilIdentity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CheckoutLinkMarker(
            WorkspaceId::generate(),
            ProjectId::generate(),
            HostId::generate(),
            CheckoutId::fromString('00000000-0000-0000-0000-000000000000'),
            1,
            CheckoutLinkOperationId::generate()
        );
    }
}
