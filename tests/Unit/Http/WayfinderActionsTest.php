<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Adapter\Http\Action\Api\V1\Wayfinder\CreateWayfinderMapAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\CreateWayfinderTicketAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\GetWayfinderMapAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\GetWayfinderTicketAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\ListWayfinderMapsAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\PreviewWayfinderMapCreationAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\PreviewWayfinderTicketCreationAction;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Api\V1\Wayfinder\WayfinderAdmission;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\QueryString;
use App\Adapter\Http\Middleware\Api\ApiResponseBoundary;
use App\Adapter\Http\Responder\Api\V1\Wayfinder\WayfinderResponder;
use App\Application\Planning\WayfinderCreationPreview;
use App\Application\Planning\WayfinderHistoryEntry;
use App\Application\Planning\WayfinderMap\View\WayfinderMapSummary;
use App\Application\Planning\WayfinderMap\View\WayfinderMapView;
use App\Application\Planning\WayfinderTicket\View\WayfinderTicketSummary;
use App\Application\Planning\WayfinderTicket\View\WayfinderTicketView;
use App\Application\Workspace\Project\QueryHandler\FindActiveProjectByIdHandler;
use App\Application\Workspace\Workspace\View\WorkspaceView;
use App\Domain\Authorization\InstallationManagedPolicy;
use App\Domain\Planning\PlanningActor;
use App\Domain\Planning\WayfinderMap\Command\CreateWayfinderMap;
use App\Domain\Planning\WayfinderMap\Query\GetWayfinderMap;
use App\Domain\Planning\WayfinderMap\Query\ListWayfinderMaps;
use App\Domain\Planning\WayfinderMap\Query\PreviewWayfinderMapCreation;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderTicket\Command\CreateWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\Query\GetWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\Query\PreviewWayfinderTicketCreation;
use App\Domain\Planning\WayfinderTicket\WayfinderReference;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\Query\FindActiveProjectById;
use App\Domain\Workspace\Workspace\Query\FindInitialWorkspace;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthenticationContext;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Error\Exception\RuleViolation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Messaging\Query\Query;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Interfaces\RouteInterface;
use Slim\Interfaces\RouteParserInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Routing\RouteContext;
use Slim\Routing\RoutingResults;

/**
 * Protects Wayfinder HTTP command admission and explicit public responses
 */
final class WayfinderActionsTest extends TestCase
{
    private DateTimeImmutable $at;
    private Project $project;
    private User $actor;
    private RoleId $managedRole;
    private WayfinderMapId $map;
    private WayfinderTicketId $ticket;
    private WayfinderResponder $responder;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-01T12:00:00.123456Z');
        $this->managedRole = RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID);
        $this->actor = User::invite(UserId::generate(), EmailAddress::fromString('admin@example.test'), $this->at);
        $this->actor->activate(
            PasswordHash::fromString('$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
            $this->at
        );
        $this->actor->assignRole($this->managedRole, $this->at);
        $this->project = Project::register(
            ProjectId::generate(),
            WorkspaceId::generate(),
            new ProjectMetadata('Wayfinder', 'wayfinder'),
            new ProjectSources(null, []),
            $this->actor->getId(),
            $this->at
        );
        $this->map = WayfinderMapId::generate();
        $this->ticket = WayfinderTicketId::generate();
        $this->responder = new WayfinderResponder(new JSendResponseFactory(new ResponseFactory(), new StreamFactory()));
    }

    /**
     * Returns only the server-generated identity carried by the successfully dispatched command
     */
    #[DataProvider('creationKinds')]
    public function testCreateAcknowledgementUsesDispatchedIdentity(bool $ticket): void
    {
        $commandBus = $this->createMock(CommandBus::class);
        $id = null;
        $commandBus->expects(self::once())->method('execute')->willReturnCallback(function (
            CreateWayfinderMap|CreateWayfinderTicket $command
        ) use (
            &$id,
            $ticket
        ): void {
            self::assertSame($this->project->getId(), $command->getProjectId());
            self::assertSame($this->project->getWorkspaceId(), $command->getWorkspaceId());
            self::assertEquals($this->actor->getId(), $command->getActor()->getId());
            self::assertNull($command->getCorrelationId());
            self::assertSame(str_repeat('a', 32), $command->getRequestCorrelationId());
            if ($ticket) {
                self::assertInstanceOf(CreateWayfinderTicket::class, $command);
                self::assertEquals($this->map, $command->getMapId());
                self::assertSame('Which path?', $command->getContent()->getQuestion());
                $id = $command->getTicketId()->toString();
            } else {
                self::assertInstanceOf(CreateWayfinderMap::class, $command);
                self::assertSame('new-map', $command->getSlug()->toString());
                self::assertSame('Decide', $command->getContent()->getDestination());
                $id = $command->getMapId()->toString();
            }
        });
        $input = $ticket ? ['question' => 'Which path?', 'boundary' => 'This Project'] : [
            'slug' => 'New-Map', 'destination' => 'Decide', 'done_condition' => 'One answer'
        ];
        $request = $this->request()->withAttribute(JsonBody::class, $input)
            ->withAttribute(ApiResponseBoundary::CORRELATION_ATTRIBUTE, str_repeat('a', 32));

        $response = $this->createAction($ticket, $commandBus)->handle($request);

        self::assertNotNull($id);
        $this->assertEnvelope(201, ['id' => $id], $response);
    }

    /**
     * Does not dispatch when bounded narrative fails its domain rules
     */
    #[DataProvider('creationKinds')]
    public function testInvalidNarrativeCannotDispatchACommand(bool $ticket): void
    {
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::never())->method('execute');
        $input = $ticket ? ['question' => ' ', 'boundary' => 'This Project'] : [
            'slug' => 'new-map', 'destination' => ' ', 'done_condition' => 'One answer'
        ];
        $this->expectException(RuleViolation::class);
        $this->createAction($ticket, $commandBus)->handle($this->request()->withAttribute(JsonBody::class, $input));
    }

    /**
     * Dispatches a prospective query with canonical input and returns no reserved identity or reference
     */
    #[DataProvider('creationKinds')]
    public function testCreationPreviewReturnsOnlyEligibility(bool $ticket): void
    {
        $input = $ticket ? ['question' => 'Which path?', 'boundary' => 'This Project'] : [
            'slug' => 'New-Map', 'destination' => 'Decide', 'done_condition' => 'One answer'
        ];
        $queryBus = $this->createMock(QueryBus::class);
        $queryBus->expects(self::once())->method('fetch')->willReturnCallback(function (
            PreviewWayfinderMapCreation|PreviewWayfinderTicketCreation $query
        ) use ($ticket): WayfinderCreationPreview {
            self::assertSame($this->project->getId(), $query->getProjectId());
            self::assertSame($this->project->getWorkspaceId(), $query->getWorkspaceId());
            if ($ticket) {
                self::assertInstanceOf(PreviewWayfinderTicketCreation::class, $query);
                self::assertEquals($this->map, $query->getMapId());
                self::assertSame('Which path?', $query->getContent()->getQuestion());
            } else {
                self::assertInstanceOf(PreviewWayfinderMapCreation::class, $query);
                self::assertSame('new-map', $query->getSlug()->toString());
                self::assertSame('Decide', $query->getContent()->getDestination());
            }

            return new WayfinderCreationPreview($ticket);
        });
        $admission = $this->admission();
        $action = match ($ticket) {
            true => new PreviewWayfinderTicketCreationAction($queryBus, $admission, $this->responder),
            false => new PreviewWayfinderMapCreationAction($queryBus, $admission, $this->responder)
        };

        $response = $action->handle($this->request()->withAttribute(JsonBody::class, $input));

        $this->assertEnvelope(200, ['eligible' => $ticket], $response);
    }

    /**
     * Rejects unrepresentable pages rather than changing the requested page
     */
    public function testOutOfRangePageDoesNotDispatch(): void
    {
        $queryBus = $this->createMock(QueryBus::class);
        $queryBus->expects(self::never())->method('fetch');
        $action = new ListWayfinderMapsAction($queryBus, $this->admission(), $this->responder);
        $this->expectException(RuleViolation::class);
        $action->handle($this->request()->withAttribute(QueryString::class, ['page' => PHP_INT_MAX.'0']));
    }

    /**
     * Supplies both HTTP create operations
     *
     * @return iterable<array{bool}>
     */
    public static function creationKinds(): iterable
    {
        yield [false];
        yield [true];
    }

    /**
     * Treats a malformed child identifier as unavailable before query dispatch
     */
    public function testInvalidTicketIdDoesNotDispatchAQuery(): void
    {
        $queryBus = $this->createMock(QueryBus::class);
        $queryBus->expects(self::never())->method('fetch');
        $action = new GetWayfinderTicketAction($queryBus, $this->admission(), $this->responder);
        $this->expectException(ResourceNotFound::class);
        $action->handle($this->request('not-a-ticket-id'));
    }

    /**
     * Does not return views for an absent or archived Project
     */
    #[DataProvider('unavailableProjects')]
    public function testUnavailableProjectDoesNotDispatchAWayfinderQuery(string $availability): void
    {
        $queryBus = $this->createMock(QueryBus::class);
        $queryBus->expects(self::never())->method('fetch');
        $action = new ListWayfinderMapsAction($queryBus, $this->admission($availability), $this->responder);
        $this->expectException(ResourceNotFound::class);
        $action->handle($this->request());
    }

    /**
     * Supplies Project states that must look unavailable to Wayfinder
     *
     * @return iterable<array{string}>
     */
    public static function unavailableProjects(): iterable
    {
        yield ['absent'];
        yield ['archived'];
    }

    /**
     * Dispatches the exact scoped query and exposes only the declared public fields
     */
    #[DataProvider('readKinds')]
    public function testReadResponse(string $kind): void
    {
        $workspace = $this->project->getWorkspaceId();
        $project = $this->project->getId();
        $map = new WayfinderMapSummary($this->map, 'path', 1);
        $ticket = new WayfinderTicketSummary($this->ticket, new WayfinderReference(4), 1);
        $mapData = ['id' => $this->map->toString(), 'slug' => 'path', 'version' => 1];
        $ticketData = ['id' => $this->ticket->toString(), 'reference' => 'WF-004', 'version' => 1];
        $event = MessageId::generate();
        $command = MessageId::generate();
        $cause = MessageId::generate();
        $name = 'planning.wayfinder_'.$kind.'_created';
        $history = [new WayfinderHistoryEntry(
            $name,
            1,
            1,
            $event,
            $command,
            $cause,
            null,
            $this->at,
            new PlanningActor($this->actor->getId())
        )];
        $historyData = [[
            'actor_kind'             => 'user',
            'actor_id'               => $this->actor->getId()->toString(),
            'name'                   => $name,
            'version'                => 1,
            'schema_version'         => 1,
            'event_id'               => $event->toString(),
            'command_id'             => $command->toString(),
            'causation_id'           => $cause->toString(),
            'correlation_id'         => null,
            'request_correlation_id' => null,
            'occurred_at'            => '2026-12-01T12:00:00.123456+00:00'
        ]];
        $queryBus = $this->createMock(QueryBus::class);
        $admission = $this->admission();
        $pagination = Pagination::strict(3, 2, ['ID' => 'DESC']);
        $pageData = ['page' => 3, 'per_page' => 2, 'total_pages' => 3, 'total_records' => 5];
        [$query, $view, $data, $action] = match ($kind) {
            'map' => [
                new GetWayfinderMap($workspace, $project, $this->map, $pagination),
                new WayfinderMapView(
                    $map,
                    'Decide',
                    'One answer',
                    ResultSet::strict(3, 2, 5, ArrayList::of(WayfinderTicketSummary::class)->replace([$ticket])),
                    $history
                ),
                [
                    'map'            => $mapData,
                    'destination'    => 'Decide',
                    'done_condition' => 'One answer',
                    'tickets'        => $pageData + ['records' => [$ticketData]],
                    'history'        => $historyData
                ],
                new GetWayfinderMapAction($queryBus, $admission, $this->responder)
            ],
            'maps' => [
                new ListWayfinderMaps($workspace, $project, $pagination),
                ResultSet::strict(3, 2, 5, ArrayList::of(WayfinderMapSummary::class)->replace([$map])),
                $pageData + ['records' => [$mapData]],
                new ListWayfinderMapsAction($queryBus, $admission, $this->responder)
            ],
            default => [
                new GetWayfinderTicket($workspace, $project, $this->ticket),
                new WayfinderTicketView($ticket, $this->map, 'Which path?', 'This Project', $history),
                [
                    'ticket'   => $ticketData,
                    'map_id'   => $this->map->toString(),
                    'question' => 'Which path?',
                    'boundary' => 'This Project',
                    'history'  => $historyData
                ],
                new GetWayfinderTicketAction($queryBus, $admission, $this->responder)
            ]
        };
        $queryBus->expects(self::once())->method('fetch')->with(self::equalTo($query))->willReturn($view);

        $response = $action->handle($this->request()->withAttribute(QueryString::class, [
            'page' => '003', 'per_page' => '2', 'sort' => 'ID', 'order' => 'desc'
        ]));

        $this->assertEnvelope(200, $data, $response);
    }

    /**
     * Supplies all Wayfinder read shapes
     *
     * @return iterable<array{string}>
     */
    public static function readKinds(): iterable
    {
        yield ['map'];
        yield ['maps'];
        yield ['ticket'];
    }

    /**
     * Uses the owning Action for each create operation
     */
    private function createAction(
        bool $ticket,
        CommandBus $commandBus
    ): CreateWayfinderMapAction|CreateWayfinderTicketAction {
        $admission = $this->admission();

        if ($ticket) {
            return new CreateWayfinderTicketAction($commandBus, $admission, $this->responder);
        }

        return new CreateWayfinderMapAction($commandBus, $admission, $this->responder);
    }

    /**
     * Uses real admission with isolated current identities and scope
     */
    private function admission(string $availability = 'active'): WayfinderAdmission
    {
        $project = match ($availability) {
            'absent'   => null,
            'archived' => $this->project->archive(1, false, $this->actor->getId(), $this->at),
            default    => $this->project
        };
        $projectRepository = $this->createMock(ProjectRepository::class);
        $projectRepository->expects(self::once())->method('getById')
            ->with($this->project->getWorkspaceId(), $this->project->getId())->willReturn($project);
        $projectRepository->expects(self::never())->method('hasActiveSlug');
        $projectRepository->expects(self::never())->method('countActiveSourceOwners');
        $handler = new FindActiveProjectByIdHandler($projectRepository);
        $queryBus = $this->createStub(QueryBus::class);
        $queryBus->method('fetch')->willReturnCallback(fn (Query $query): mixed => match (true) {
            $query instanceof FindInitialWorkspace => new WorkspaceView($this->project->getWorkspaceId(), $this->at),
            $query instanceof GetRoleById => RoleView::fromRole(
                Role::defineManaged($this->managedRole, RoleName::fromString('ROLE_SUPER_ADMIN'), [], $this->at)
            ),
            $query instanceof GetUserById => UserView::fromUser($this->actor),
            $query instanceof FindActiveProjectById => $handler->handle(QueryMessage::create($query)),
            default => self::fail('Unexpected admission query.')
        });

        return new WayfinderAdmission(new ProjectWorkspaceAdmission($queryBus), $queryBus);
    }

    /**
     * Constructs a request after the authentication and route middleware boundaries
     */
    private function request(?string $ticket = null): ServerRequestInterface
    {
        $route = $this->createStub(RouteInterface::class);
        $route->method('getArgument')->willReturnMap([
            ['workspace_id', null, $this->project->getWorkspaceId()->toString()],
            ['project_id', null, $this->project->getId()->toString()],
            ['map_id', null, $this->map->toString()],
            ['ticket_id', null, $ticket ?? $this->ticket->toString()]
        ]);
        $authentication = new AuthenticationContext(
            $this->actor->getId(),
            RefreshSessionId::generate(),
            $this->actor->getAuthenticationVersion()
        );

        return new ServerRequestFactory()->createServerRequest('GET', '/wayfinder')
            ->withAttribute(RouteContext::ROUTE, $route)
            ->withAttribute(RouteContext::ROUTE_PARSER, $this->createStub(RouteParserInterface::class))
            ->withAttribute(RouteContext::ROUTING_RESULTS, $this->createStub(RoutingResults::class))
            ->withAttribute(AuthenticationContext::class, $authentication);
    }

    /**
     * Expects an exact noncacheable JSend success response
     *
     * @phpstan-param array<string, mixed> $data
     */
    private function assertEnvelope(int $status, array $data, ResponseInterface $response): void
    {
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(['status' => 'success', 'data' => $data], json_decode(
            (string) $response->getBody(),
            true,
            32,
            JSON_THROW_ON_ERROR
        ));
    }
}
