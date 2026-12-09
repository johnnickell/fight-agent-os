<?php

declare(strict_types=1);

namespace Tests\Unit\Planning;

use App\Application\Planning\WayfinderCreationPreview;
use App\Application\Planning\WayfinderMap\QueryHandler\GetWayfinderMapHandler;
use App\Application\Planning\WayfinderMap\QueryHandler\ListWayfinderMapsHandler;
use App\Application\Planning\WayfinderMap\QueryHandler\PreviewWayfinderMapCreationHandler;
use App\Application\Planning\WayfinderMap\View\WayfinderMapPage;
use App\Application\Planning\WayfinderMap\View\WayfinderMapSummary;
use App\Application\Planning\WayfinderMap\View\WayfinderMapView;
use App\Application\Planning\WayfinderTicket\QueryHandler\GetWayfinderTicketHandler;
use App\Application\Planning\WayfinderTicket\QueryHandler\PreviewWayfinderTicketCreationHandler;
use App\Application\Planning\WayfinderTicket\View\WayfinderTicketSummary;
use App\Application\Planning\WayfinderTicket\View\WayfinderTicketView;
use App\Application\Planning\WayfinderViews;
use App\Domain\Planning\WayfinderMap\Query\GetWayfinderMap;
use App\Domain\Planning\WayfinderMap\Query\ListWayfinderMaps;
use App\Domain\Planning\WayfinderMap\Query\PreviewWayfinderMapCreation;
use App\Domain\Planning\WayfinderMap\WayfinderMapContent;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderMap\WayfinderMapSlug;
use App\Domain\Planning\WayfinderTicket\Query\GetWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\Query\PreviewWayfinderTicketCreation;
use App\Domain\Planning\WayfinderTicket\WayfinderReference;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketContent;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\Query;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Protects typed Wayfinder read dispatch and absence behavior
 */
final class WayfinderReadsTest extends TestCase
{
    /**
     * Preserves the entire query scope and reports absent required reads consistently
     *
     * @phpstan-param class-string<QueryHandler> $handlerType
     */
    #[DataProvider('reads')]
    public function testReadContract(string $operation, string $handlerType, string $outcome): void
    {
        $workspace = WorkspaceId::generate();
        $project = ProjectId::generate();
        $map = WayfinderMapId::generate();
        $ticket = WayfinderTicketId::generate();
        $query = match ($operation) {
            'map'   => new GetWayfinderMap($workspace, $project, $map, 12),
            'maps'  => new ListWayfinderMaps($workspace, $project, 12),
            'previewMapCreation' => new PreviewWayfinderMapCreation(
                $workspace,
                $project,
                new WayfinderMapSlug('Path'),
                new WayfinderMapContent('Decide', 'One answer')
            ),
            'previewTicketCreation' => new PreviewWayfinderTicketCreation(
                $workspace,
                $project,
                $map,
                new WayfinderTicketContent('Which path?', 'This Project')
            ),
            default => new GetWayfinderTicket($workspace, $project, $ticket)
        };
        $scope = ['workspace_id' => $workspace->toString(), 'project_id' => $project->toString()];
        $expectedData = $scope + match ($operation) {
            'map'   => ['map_id' => $map->toString(), 'offset' => 12],
            'maps'  => ['offset' => 12],
            'previewMapCreation' => ['slug' => 'path', 'destination' => 'Decide', 'done_condition' => 'One answer'],
            'previewTicketCreation' => [
                'map_id' => $map->toString(), 'question' => 'Which path?', 'boundary' => 'This Project'
            ],
            default => ['ticket_id' => $ticket->toString()]
        };
        self::assertSame($expectedData, $query->toArray());
        $decoded = $query::fromArray($expectedData);
        self::assertEquals($query, $decoded);
        self::assertSame($query::class, $handlerType::queryRegistration());

        $view = match ($operation) {
            'map' => new WayfinderMapView(
                new WayfinderMapSummary($map, 'path', 1),
                'Decide',
                'One answer',
                [],
                null,
                []
            ),
            'maps' => new WayfinderMapPage([], null),
            'previewMapCreation', 'previewTicketCreation' => new WayfinderCreationPreview(false),
            default => new WayfinderTicketView(
                new WayfinderTicketSummary($ticket, new WayfinderReference(1), 1),
                $map,
                'Which path?',
                'This Project',
                []
            )
        };
        $views = $this->createMock(WayfinderViews::class);
        if ($outcome === 'unrelated') {
            $views->expects(self::never())->method($operation);
            $this->expectException(InvalidArgumentException::class);
            $decoded = $this->createStub(Query::class);
        } else {
            $views->expects(self::once())->method($operation)->with(self::identicalTo($decoded))
                ->willReturn($outcome === 'found' ? $view : null);
            if ($outcome === 'absent') {
                $this->expectException(ResourceNotFound::class);
            }
        }

        self::assertSame($view, new $handlerType($views)->handle(QueryMessage::create($decoded)));
    }

    /**
     * Supplies successful, absent and unrelated requests for each query type
     *
     * @return iterable<string, array{string, class-string<QueryHandler>, string}>
     */
    public static function reads(): iterable
    {
        $handlers = [
            'map'                   => GetWayfinderMapHandler::class,
            'maps'                  => ListWayfinderMapsHandler::class,
            'ticket'                => GetWayfinderTicketHandler::class,
            'previewMapCreation'    => PreviewWayfinderMapCreationHandler::class,
            'previewTicketCreation' => PreviewWayfinderTicketCreationHandler::class
        ];
        foreach ($handlers as $operation => $handlerType) {
            foreach (['found', 'absent', 'unrelated'] as $outcome) {
                yield "$operation $outcome" => [$operation, $handlerType, $outcome];
            }
        }
    }

    /**
     * Refuses negative pagination for either paged query
     */
    #[DataProvider('pagedReads')]
    public function testNegativeOffsetIsNotAValidRead(bool $detail): void
    {
        $workspace = WorkspaceId::generate();
        $project = ProjectId::generate();
        $this->expectException(InvalidArgumentException::class);
        if ($detail) {
            new GetWayfinderMap($workspace, $project, WayfinderMapId::generate(), -1);
        } else {
            new ListWayfinderMaps($workspace, $project, -1);
        }
    }

    /**
     * Supplies hierarchy and root-page queries
     *
     * @return iterable<array{bool}>
     */
    public static function pagedReads(): iterable
    {
        yield [true];
        yield [false];
    }
}
