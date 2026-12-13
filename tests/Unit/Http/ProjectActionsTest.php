<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Adapter\Http\Action\Api\V1\Projects\ArchiveProjectAction;
use App\Adapter\Http\Action\Api\V1\Projects\ChangeProjectSourceAction;
use App\Adapter\Http\Action\Api\V1\Projects\DesignateWorktreeAction;
use App\Adapter\Http\Action\Api\V1\Projects\ExplainCheckoutMatchAction;
use App\Adapter\Http\Action\Api\V1\Projects\GetProjectAction;
use App\Adapter\Http\Action\Api\V1\Projects\LinkCheckoutAction;
use App\Adapter\Http\Action\Api\V1\Projects\ListProjectCheckoutsAction;
use App\Adapter\Http\Action\Api\V1\Projects\ListProjectHistoryAction;
use App\Adapter\Http\Action\Api\V1\Projects\ListProjectsAction;
use App\Adapter\Http\Action\Api\V1\Projects\PreviewCheckoutLinkAction;
use App\Adapter\Http\Action\Api\V1\Projects\PreviewProjectConflictsAction;
use App\Adapter\Http\Action\Api\V1\Projects\PreviewProjectSourceChangeAction;
use App\Adapter\Http\Action\Api\V1\Projects\RegisterProjectAction;
use App\Adapter\Http\Action\Api\V1\Projects\RelinkCheckoutAction;
use App\Adapter\Http\Action\Api\V1\Projects\RestoreProjectAction;
use App\Adapter\Http\Action\Api\V1\References\GenerateExceptionalReferenceAction;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\QueryString;
use App\Adapter\Http\Responder\Api\V1\Projects\CheckoutMatchResponder;
use App\Adapter\Http\Responder\Api\V1\Projects\GetProjectResponder;
use App\Adapter\Http\Responder\Api\V1\Projects\ListProjectsResponder;
use App\Adapter\Http\Responder\Api\V1\Projects\PreviewCheckoutLinkResponder;
use App\Adapter\Http\Responder\Api\V1\Projects\PreviewProjectConflictsResponder;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectCheckoutsResponder;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectMutationResponder;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectReconciliationReadsResponder;
use App\Adapter\Http\Responder\Api\V1\Projects\RegisterProjectResponder;
use App\Adapter\Http\Responder\Api\V1\References\GenerateExceptionalReferenceResponder;
use App\Adapter\Reference\ExceptionalReferences;
use App\Application\Workspace\Checkout\View\CheckoutLinkImpact;
use App\Application\Workspace\Checkout\View\CheckoutLinkPreview;
use App\Application\Workspace\Checkout\View\CheckoutMatchView;
use App\Application\Workspace\Checkout\View\ProjectCheckoutsView;
use App\Application\Workspace\Project\ProjectChangeAudit;
use App\Application\Workspace\Project\QueryHandler\ListProjectHistoryHandler;
use App\Application\Workspace\Project\QueryHandler\PreviewProjectSourceChangeHandler;
use App\Application\Workspace\Project\View\ProjectChange;
use App\Application\Workspace\Project\View\ProjectConflicts;
use App\Application\Workspace\Project\View\ProjectPage;
use App\Application\Workspace\Project\View\ProjectView;
use App\Application\Workspace\Workspace\View\WorkspaceView;
use App\Application\Workspace\Worktree\View\ProjectWorktreeView;
use App\Domain\Authorization\InstallationManagedPolicy;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Checkout\Command\RelinkCheckout;
use App\Domain\Workspace\Checkout\Query\ExplainCheckoutMatch;
use App\Domain\Workspace\Checkout\Query\ListProjectCheckouts;
use App\Domain\Workspace\Checkout\Query\PreviewCheckoutLink;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\Command\ArchiveProject;
use App\Domain\Workspace\Project\Command\ChangeProjectSource;
use App\Domain\Workspace\Project\Command\RegisterProject;
use App\Domain\Workspace\Project\Command\RestoreProject;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Project\ProjectLifecycle;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\Query\GetProjectById;
use App\Domain\Workspace\Project\Query\ListProjectHistory;
use App\Domain\Workspace\Project\Query\ListProjects;
use App\Domain\Workspace\Project\Query\PreviewProjectConflicts;
use App\Domain\Workspace\Project\Query\PreviewProjectSourceChange;
use App\Domain\Workspace\Project\SourceChangeReason;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\Query\FindInitialWorkspace;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\Command\DesignateWorktree;
use App\Domain\Workspace\Worktree\WorktreeId;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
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
use Fight\Common\Adapter\Messaging\Query\Routing\InMemoryQueryRouter;
use Fight\Common\Adapter\Messaging\Query\RoutingQueryBus;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Messaging\Command\Command;
use Fight\Common\Domain\Messaging\Query\Query;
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
use Tests\Support\AccessClock;

/**
 * Protects scoped Project dispatch and the public response contracts
 */
final class ProjectActionsTest extends TestCase
{
    private DateTimeImmutable $at;
    private WorkspaceId $workspace;
    private ProjectId $project;
    private User $actor;
    private RoleId $managedRole;
    private JSendResponseFactory $jsendResponseFactory;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-10-20T12:00:00.123456Z');
        $this->workspace = WorkspaceId::generate();
        $this->project = ProjectId::generate();
        $this->managedRole = RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID);
        $email = EmailAddress::fromString('project-admin@example.test');
        $this->actor = User::invite(UserId::generate(), $email, $this->at);
        $this->actor->activate(
            PasswordHash::fromString('$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
            $this->at
        );
        $this->actor->assignRole($this->managedRole, $this->at);
        $this->jsendResponseFactory = new JSendResponseFactory(new ResponseFactory(), new StreamFactory());
    }

    /**
     * Returns only a private, unreserved reference after charging the authenticated actor
     */
    public function testReferenceDoesNotConveyReservationOrCreationAuthority(): void
    {
        $database = $this->createMock(Connection::class);
        $database->expects(self::once())->method('transactional')
            ->willReturnCallback(static fn (Closure $consume): mixed => $consume());
        $database->expects(self::exactly(2))->method('fetchOne')->willReturnCallback(
            function (string $sql, array $parameters): int {
                if (str_starts_with($sql, 'INSERT')) {
                    self::assertSame([$this->actor->getId()->toString(), $this->at->getTimestamp()], $parameters);
                } else {
                    self::assertSame([$this->actor->getId()->toString()], $parameters);
                }

                return 1;
            }
        );

        $response = $this->referenceAction($database)->handle($this->request());

        self::assertSame(200, $response->getStatusCode());
        $data = $this->data($response);
        self::assertSame(['reference', 'reserved'], array_keys($data));
        self::assertIsString($data['reference']);
        self::assertMatchesRegularExpression('/\\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\\z/', $data['reference']);
        self::assertFalse($data['reserved']);
    }

    /**
     * Does not charge an attempt or issue a reference for a different Workspace
     */
    #[DataProvider('referenceDenials')]
    public function testReferenceAdmissionPrecedesQuotaConsumption(string $denial): void
    {
        $database = $this->createMock(Connection::class);
        $database->expects(self::never())->method('transactional');
        $workspace = $denial === 'scope' ? WorkspaceId::generate() : $this->workspace;

        $this->expectException(PermissionDenied::class);
        $this->referenceAction($database, $denial)->handle($this->request($workspace));
    }

    /**
     * Supplies admission failures that must not consume quota
     *
     * @return iterable<array{string}>
     */
    public static function referenceDenials(): iterable
    {
        yield 'other Workspace' => ['scope'];
        yield 'missing current role' => ['role'];
        yield 'missing current user' => ['user'];
        yield 'missing membership' => ['membership'];
    }

    /**
     * Uses real reference policy and response mapping with isolated authority and storage
     */
    private function referenceAction(Connection $database, string $denial = ''): GenerateExceptionalReferenceAction
    {
        $queryBus = $this->createQueryBus(static fn (Query $query): never => self::fail('Unexpected query.'), $denial);

        return new GenerateExceptionalReferenceAction(
            new ExceptionalReferences($database, new AccessClock($this->at)),
            $this->admission($queryBus),
            new GenerateExceptionalReferenceResponder($this->jsendResponseFactory)
        );
    }

    /**
     * Uses a generated command identity in the committed response and trusts only the authenticated actor
     */
    public function testRegistrationReturnsTheDispatchedIdentity(): void
    {
        $commandBus = $this->createMock(CommandBus::class);
        $dispatched = null;
        $commandBus->expects(self::once())->method('execute')->willReturnCallback(
            function (RegisterProject $command) use (&$dispatched): void {
                self::assertTrue($this->workspace->equals($command->getWorkspaceId()));
                self::assertTrue($this->actor->getId()->equals($command->getActorId()));
                self::assertSame('project-alpha', $command->getMetadata()->getSlug());
                self::assertSame([], $command->getSources()->all());
                $dispatched = $command->getProjectId()->toString();
            }
        );
        $queryBus = $this->createQueryBus(static fn (Query $query): never => self::fail('Unexpected query.'));
        $admission = $this->admission($queryBus);
        $action = new RegisterProjectAction(
            $commandBus,
            $admission,
            new RegisterProjectResponder($this->jsendResponseFactory)
        );
        $request = $this->request()->withAttribute(JsonBody::class, [
            'display_name' => 'Project Alpha', 'slug' => 'project-alpha', 'actor_id' => UserId::generate()->toString()
        ]);

        $response = $action->handle($request);

        self::assertNotNull($dispatched);
        self::assertSame(201, $response->getStatusCode());
        self::assertSame(['project_id' => $dispatched], $this->data($response));
    }

    /**
     * Denies registration outside the currently admitted workspace without dispatching the command
     */
    public function testRegistrationDoesNotDispatchForOtherWorkspace(): void
    {
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::never())->method('execute');
        $queryBus = $this->createQueryBus(static fn (Query $query): never => self::fail('Unexpected query.'));
        $action = new RegisterProjectAction(
            $commandBus,
            $this->admission($queryBus),
            new RegisterProjectResponder($this->jsendResponseFactory)
        );
        $request = $this->request(WorkspaceId::generate())->withAttribute(JsonBody::class, [
            'display_name' => 'Project Alpha', 'slug' => 'project-alpha'
        ]);

        $this->expectException(PermissionDenied::class);
        $action->handle($request);
    }

    /**
     * Returns a scoped current view with canonical source evidence, not physical checkout details
     */
    public function testDetailReturnsSafeProjectFacts(): void
    {
        $queryBus = $this->createQueryBus(function (Query $query): ProjectView {
            self::assertInstanceOf(GetProjectById::class, $query);
            self::assertTrue($this->workspace->equals($query->getWorkspaceId()));
            self::assertTrue($this->project->equals($query->getProjectId()));

            return $this->view();
        });
        $action = new GetProjectAction(
            $queryBus,
            $this->admission($queryBus),
            new GetProjectResponder($this->jsendResponseFactory)
        );

        $response = $action->handle($this->request());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            'workspace_id'       => $this->workspace->toString(),
            'project_id'         => $this->project->toString(),
            'display_name'       => 'Project Alpha',
            'slug'               => 'project-alpha',
            'lifecycle'          => 'active',
            'primary_source'     => [
                'type' => 'github_repository_v1', 'authority' => 'github.com', 'owner' => 'team', 'repository' => 'app'
            ],
            'equivalent_sources' => [[
                'type'       => 'github_repository_v1',
                'authority'  => 'github.com',
                'owner'      => 'team',
                'repository' => 'mirror'
            ]],
            'upstream_source'    => null,
            'metadata_revision'  => 1,
            'source_revision'    => 1,
            'lifecycle_revision' => 1,
            'restore_conflicts'  => null,
            'actor_type'         => 'user',
            'created_by'         => $this->actor->getId()->toString(),
            'updated_by'         => $this->actor->getId()->toString(),
            'created_at'         => '2026-10-20T12:00:00.123456+00:00',
            'updated_at'         => '2026-10-20T12:00:00.123456+00:00'
        ], $this->data($response));
    }

    /**
     * Keeps pagination defaults and a truthful page continuation instead of inferring totals
     */
    public function testListPreservesPaginationAndReturnedPage(): void
    {
        $queryBus = $this->createQueryBus(function (Query $query): ProjectPage {
            self::assertInstanceOf(ListProjects::class, $query);
            self::assertTrue($this->workspace->equals($query->getWorkspaceId()));
            self::assertSame([0, 25], [$query->getOffset(), $query->getLimit()]);

            return new ProjectPage([$this->view()], true, 0, 25);
        });
        $action = new ListProjectsAction(
            $queryBus,
            $this->admission($queryBus),
            new ListProjectsResponder($this->jsendResponseFactory)
        );

        $data = $this->data($action->handle($this->request()->withAttribute(QueryString::class, [])));

        self::assertSame(['items', 'has_more', 'offset', 'limit'], array_keys($data));
        self::assertSame([true, 0, 25], [$data['has_more'], $data['offset'], $data['limit']]);
        self::assertIsArray($data['items']);
        self::assertCount(1, $data['items']);
    }

    /**
     * Reveals only the advisory conflict kinds, never another Project's identity
     */
    public function testConflictPreviewDoesNotRevealAnotherProject(): void
    {
        $queryBus = $this->createQueryBus(function (Query $query): ProjectConflicts {
            self::assertInstanceOf(PreviewProjectConflicts::class, $query);
            self::assertTrue($this->workspace->equals($query->getWorkspaceId()));
            self::assertSame('project-alpha', $query->getMetadata()->getSlug());

            return new ProjectConflicts(false, true);
        });
        $action = new PreviewProjectConflictsAction(
            $queryBus,
            $this->admission($queryBus),
            new PreviewProjectConflictsResponder($this->jsendResponseFactory)
        );
        $request = $this->request()->withAttribute(JsonBody::class, [
            'display_name' => 'Project Alpha', 'slug' => 'project-alpha'
        ]);

        self::assertSame(['conflicts' => ['source']], $this->data($action->handle($request)));
    }

    /**
     * Inspects exactly the approved root when no relative path is submitted
     */
    public function testCheckoutPreviewMapsSafeRequestAndEnvelope(): void
    {
        $host = HostId::generate();
        $queryBus = $this->createQueryBus(function (Query $query) use ($host): CheckoutLinkPreview {
            self::assertInstanceOf(PreviewCheckoutLink::class, $query);
            self::assertSame([
                'workspace_id'  => $this->workspace->toString(),
                'project_id'    => $this->project->toString(),
                'host_id'       => $host->toString(),
                'root_locator'  => 'root:fixtures',
                'relative_path' => '',
                'actor_id'      => $this->actor->getId()->toString()
            ], $query->toArray());

            return new CheckoutLinkPreview('no_approved_source_match', 'root:fixtures', '', '.git', 1, 2, 'branch');
        });
        $action = new PreviewCheckoutLinkAction(
            $queryBus,
            $this->admission($queryBus),
            new PreviewCheckoutLinkResponder($this->jsendResponseFactory)
        );
        $response = $action->handle($this->request()->withAttribute(JsonBody::class, [
            'host_id' => $host->toString(), 'root_locator' => 'root:fixtures'
        ]));
        self::assertSame([
            'reason'                       => 'no_approved_source_match',
            'root'                         => 'root:fixtures',
            'worktree'                     => '',
            'common_directory'             => '.git',
            'available_linked_worktrees'   => 1,
            'unavailable_linked_worktrees' => 2,
            'head_kind'                    => 'branch',
            'confirmation'                 => null
        ], $this->data($response));
    }

    /**
     * Dispatches the exact actor and location only after explicit confirmation
     */
    #[DataProvider('confirmationChoices')]
    public function testLinkRequiresExplicitConfirmation(bool $confirm): void
    {
        $host = HostId::generate();
        $proof = '1700000000.'.str_repeat('a', 64);
        $queryBus = $this->createQueryBus(static fn (Query $query): never => self::fail('Unexpected query.'));
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects($confirm ? self::once() : self::never())->method('execute')->willReturnCallback(
            function (LinkCheckout $command) use ($host, $proof): void {
                self::assertEquals($this->workspace, $command->getWorkspaceId());
                self::assertEquals($this->project, $command->getProjectId());
                self::assertEquals($host, $command->getHostId());
                self::assertEquals($this->actor->getId(), $command->getActorId());
                self::assertSame(['root:fixtures', '', $proof], [
                    $command->getRootLocator(), $command->getRelativePath(), $command->getConfirmation()
                ]);
            }
        );
        $action = new LinkCheckoutAction(
            $commandBus,
            $this->admission($queryBus),
            new ProjectCheckoutsResponder($this->jsendResponseFactory)
        );
        if (!$confirm) {
            $this->expectException(ProjectInputRejected::class);
        }
        $this->assertAcknowledged($action->handle($this->request()->withAttribute(JsonBody::class, [
            'host_id'      => $host->toString(),
            'root_locator' => 'root:fixtures',
            'confirmation' => $proof,
            'confirm'      => $confirm
        ])));
    }

    /**
     * Supplies both explicit consent choices
     *
     * @return iterable<array{bool}>
     */
    public static function confirmationChoices(): iterable
    {
        yield 'confirmed' => [true];
        yield 'refused' => [false];
    }

    /**
     * Dispatches the current actor, exact Worktree and valid expected revision and refuses malformed choices
     */
    #[DataProvider('designationChoices')]
    public function testDesignationMapsExpectedRevision(int $revision, bool $validId): void
    {
        $worktree = WorktreeId::generate();
        $queryBus = $this->createQueryBus(static fn (Query $query): never => self::fail('Unexpected query.'));
        $commandBus = $this->createMock(CommandBus::class);
        $valid = $validId && $revision >= 1 && $revision <= 2147483647;
        $commandBus->expects($valid ? self::once() : self::never())->method('execute')->willReturnCallback(
            function (DesignateWorktree $command) use ($worktree, $revision): void {
                self::assertEquals($this->workspace, $command->getWorkspaceId());
                self::assertEquals($this->project, $command->getProjectId());
                self::assertEquals($this->actor->getId(), $command->getActorId());
                self::assertEquals($worktree, $command->getWorktreeId());
                self::assertSame($revision, $command->getExpectedRevision());
            }
        );
        $action = new DesignateWorktreeAction(
            $commandBus,
            $this->admission($queryBus),
            new ProjectCheckoutsResponder($this->jsendResponseFactory)
        );
        if (!$valid) {
            $this->expectException(ProjectInputRejected::class);
        }
        $this->assertAcknowledged($action->handle($this->request()->withAttribute(JsonBody::class, [
            'worktree_id' => $validId ? $worktree->toString() : 'invalid', 'expected_revision' => $revision
        ])));
    }

    /**
     * Supplies the valid and invalid selection inputs
     *
     * @return iterable<array{int,bool}>
     */
    public static function designationChoices(): iterable
    {
        yield 'valid' => [2, true];
        yield 'too small' => [0, true];
        yield 'too large' => [2147483648, true];
        yield 'invalid ID' => [2, false];
    }

    /**
     * Returns the requested scope's safe list and revision without inferring a selection
     */
    public function testCheckoutListReturnsOnlyCurrentView(): void
    {
        $host = HostId::generate();
        $active = new ProjectWorktreeView(
            CheckoutId::generate(),
            WorktreeId::generate(),
            $host,
            'root:fixtures',
            'checkout',
            true,
            false,
            false,
            'branch',
            'develop'
        );
        $retained = new ProjectWorktreeView(
            CheckoutId::generate(),
            WorktreeId::generate(),
            $host,
            'root:fixtures',
            'checkout',
            false,
            true,
            true,
            null,
            null
        );
        $queryBus = $this->createQueryBus(function (Query $query) use ($active, $retained): ProjectCheckoutsView {
            self::assertInstanceOf(ListProjectCheckouts::class, $query);
            self::assertEquals($this->workspace, $query->getWorkspaceId());
            self::assertEquals($this->project, $query->getProjectId());

            return new ProjectCheckoutsView(2, [$active, $retained], []);
        });
        $action = new ListProjectCheckoutsAction(
            $queryBus,
            $this->admission($queryBus),
            new ProjectCheckoutsResponder($this->jsendResponseFactory)
        );
        $expectedWorktrees = [
            [
                'checkout_id'   => $active->getCheckoutId()->toString(),
                'worktree_id'   => $active->getWorktreeId()->toString(),
                'host_id'       => $host->toString(),
                'root_locator'  => 'root:fixtures',
                'relative_path' => 'checkout',
                'availability'  => 'available',
                'superseded'    => false,
                'designated'    => false,
                'head_kind'     => 'branch',
                'branch'        => 'develop'
            ],
            [
                'checkout_id'   => $retained->getCheckoutId()->toString(),
                'worktree_id'   => $retained->getWorktreeId()->toString(),
                'host_id'       => $host->toString(),
                'root_locator'  => 'root:fixtures',
                'relative_path' => 'checkout',
                'availability'  => 'unavailable',
                'superseded'    => true,
                'designated'    => true,
                'head_kind'     => null,
                'branch'        => null
            ]
        ];
        self::assertSame(
            ['revision' => 2, 'worktrees' => $expectedWorktrees, 'recent_history' => []],
            $this->data($action->handle($this->request()))
        );
    }

    /**
     * Uses the authenticated actor and expected state for each Project transition
     */
    #[DataProvider('projectTransitions')]
    public function testProjectTransitionMapsExactIntent(string $operation, bool $valid): void
    {
        $queryBus = $this->createQueryBus(static fn (Query $query): never => self::fail('Unexpected query.'));
        $admission = $this->admission($queryBus);
        $commandBus = $this->createMock(CommandBus::class);
        $responder = new ProjectMutationResponder($this->jsendResponseFactory);
        $worktree = WorktreeId::generate();
        $host = HostId::generate();
        $proof = '1700000000.'.str_repeat('b', 64);
        $descriptor = (object) ['type' => 'git_network_v1', 'locator' => 'https://github.com/Team/Project.git'];
        $upstream = (object) ['type' => 'git_network_v1', 'locator' => 'https://github.com/Origin/Project.git'];
        $input = ['expected_revision' => 3, 'actor_id' => UserId::generate()->toString()];
        [$action, $extra] = match ($operation) {
            'source' => [new ChangeProjectSourceAction($commandBus, $admission, $responder), [
                'expected_lifecycle_revision' => 2,
                'reason'                      => $valid ? 'upstream_changed' : 'unknown',
                'primary_source'              => $descriptor,
                'upstream_source'             => $upstream
            ]],
            'archive' => [new ArchiveProjectAction($commandBus, $admission, $responder), []],
            'restore' => [new RestoreProjectAction($commandBus, $admission, $responder), [
                'expected_source_revision' => $valid ? 2 : 0
            ]],
            default => [new RelinkCheckoutAction($commandBus, $admission, $responder), [
                'host_id'      => $host->toString(),
                'worktree_id'  => $worktree->toString(),
                'root_locator' => 'root:fixtures',
                'confirmation' => $proof,
                'confirm'      => $valid
            ]]
        };
        if (!$valid) {
            $commandBus->expects(self::never())->method('execute');
            $this->expectException(ProjectInputRejected::class);
        } else {
            $commandBus->expects(self::once())->method('execute')->willReturnCallback(function (Command $command) use (
                $operation,
                $host,
                $proof,
                $worktree
            ): void {
                $data = $command->toArray();
                self::assertSame($this->workspace->toString(), $data['workspace_id']);
                self::assertSame($this->project->toString(), $data['project_id']);
                self::assertSame($this->actor->getId()->toString(), $data['actor_id']);
                self::assertSame(3, $data['expected_revision']);
                if ($operation === 'source') {
                    self::assertInstanceOf(ChangeProjectSource::class, $command);
                    self::assertSame(2, $command->getExpectedLifecycleRevision());
                    self::assertSame('team', $command->getSources()->getPrimary()?->toArray()['owner']);
                    self::assertSame('origin', $command->getSources()->getUpstream()?->toArray()['owner']);
                    self::assertCount(1, $command->getSources()->all());
                    self::assertSame('upstream_changed', $command->getReason()->value);
                } elseif ($operation === 'restore') {
                    self::assertInstanceOf(RestoreProject::class, $command);
                    self::assertSame(2, $command->getExpectedSourceRevision());
                } elseif ($operation === 'archive') {
                    self::assertInstanceOf(ArchiveProject::class, $command);
                } else {
                    self::assertInstanceOf(RelinkCheckout::class, $command);
                    self::assertEquals($host, $command->getHostId());
                    self::assertEquals($worktree, $command->getWorktreeId());
                    self::assertSame(['root:fixtures', '', $proof], [
                        $command->getRootLocator(), $command->getRelativePath(), $command->getConfirmation()
                    ]);
                }
            });
        }
        $this->assertAcknowledged($action->handle($this->request()->withAttribute(JsonBody::class, $input + $extra)));
    }

    /**
     * Supplies authorized transitions and refusals before mutation dispatch
     *
     * @return iterable<string, array{string, bool}>
     */
    public static function projectTransitions(): iterable
    {
        yield 'archive' => ['archive', true];
        foreach (['source', 'restore', 'relink'] as $operation) {
            yield $operation => [$operation, true];
            yield $operation.' refused' => [$operation, false];
        }
    }

    /**
     * Returns a safe ambiguous outcome for the explicitly selected location
     */
    public function testExplainCheckoutMatchMapsSafeEvidence(): void
    {
        $host = HostId::generate();
        $worktree = WorktreeId::generate();
        $queryBus = $this->createQueryBus(function (Query $query) use ($host, $worktree): CheckoutMatchView {
            self::assertInstanceOf(ExplainCheckoutMatch::class, $query);
            self::assertEquals($host, $query->getHostId());
            self::assertEquals($this->project, $query->getProjectId());
            self::assertEquals($this->actor->getId(), $query->getActorId());
            self::assertContains($worktree->toString(), $query->toArray());

            return new CheckoutMatchView('refused', 'ambiguous_source', 'select_source', 2);
        });
        $action = new ExplainCheckoutMatchAction(
            $queryBus,
            $this->admission($queryBus),
            new CheckoutMatchResponder($this->jsendResponseFactory)
        );
        $response = $action->handle($this->request()->withAttribute(JsonBody::class, [
            'host_id' => $host->toString(), 'root_locator' => 'root:fixtures', 'worktree_id' => $worktree->toString()
        ]));
        self::assertSame([
            'outcome'            => 'refused',
            'reason'             => 'ambiguous_source',
            'next_action'        => 'select_source',
            'revision'           => 2,
            'checkout_id'        => null,
            'worktree_id'        => null,
            'previous_root'      => null,
            'previous_path'      => null,
            'candidate_root'     => null,
            'candidate_path'     => null,
            'confirmation'       => null,
            'replacement_impact' => [],
            'relink_impact'      => []
        ], $this->data($response));
    }

    /**
     * Presents typed shared impact with a safe locator and no persistence evidence
     */
    public function testCheckoutMatchPresentsTypedImpact(): void
    {
        $worktree = WorktreeId::generate();
        $view = new CheckoutMatchView(
            'confirmation_required',
            'moved_link',
            'confirm_relink',
            2,
            relinkImpact: [new CheckoutLinkImpact($worktree, 'root:fixtures', 'linked', 'unverified', true)]
        );
        $response = new CheckoutMatchResponder($this->jsendResponseFactory)->respond($view);
        $data = $this->data($response);
        self::assertSame([], $data['replacement_impact']);
        self::assertSame([[
            'worktree_id'        => $worktree->toString(),
            'root_locator'       => 'root:fixtures',
            'relative_path'      => 'linked',
            'availability_after' => 'unverified',
            'designated'         => true
        ]], $data['relink_impact']);
    }

    /**
     * Reports claims using normalized descriptors, excluding the selected Project and upstream
     */
    public function testSourcePreviewReturnsSafeAdvisoryFacts(): void
    {
        $source = SourceDescriptor::fromInput([
            'type' => 'git_network_v1', 'locator' => 'https://github.com/Team/Project.git'
        ]);
        $repository = $this->createMock(ProjectRepository::class);
        $repository->expects(self::once())->method('getById')->with($this->workspace, $this->project)
            ->willReturn($this->projectRecord());
        $repository->expects(self::once())->method('countActiveSourceOwners')
            ->with($this->workspace, [$source], $this->project)->willReturn(1);
        $handler = new PreviewProjectSourceChangeHandler($repository);
        $queryRouter = new InMemoryQueryRouter();
        $queryRouter->registerHandler($handler::queryRegistration(), $handler);
        $realQueryBus = new RoutingQueryBus($queryRouter);
        $queryBus = $this->createQueryBus(static function (Query $query) use ($realQueryBus): mixed {
            self::assertInstanceOf(PreviewProjectSourceChange::class, $query);
            self::assertEquals($query, PreviewProjectSourceChange::fromArray($query->toArray()));

            return $realQueryBus->fetch($query);
        });
        $action = new PreviewProjectSourceChangeAction(
            $queryBus,
            $this->admission($queryBus),
            new ProjectReconciliationReadsResponder($this->jsendResponseFactory)
        );
        $response = $action->handle($this->request()->withAttribute(JsonBody::class, [
            'primary_source'  => (object) [
                'type' => 'git_network_v1', 'locator' => 'https://github.com/Team/Project.git'
            ],
            'upstream_source' => (object) [
                'type' => 'git_network_v1', 'locator' => 'https://github.com/Origin/Project.git'
            ]
        ]));
        $data = $this->data($response);
        self::assertSame(
            ['sources', 'lifecycle', 'source_revision', 'lifecycle_revision', 'source_claimed'],
            array_keys($data)
        );
        self::assertSame($source->toArray(), $data['sources']['primary']);
        self::assertSame('origin', $data['sources']['upstream']['owner']);
        self::assertSame(['active', 1, 1, true], array_slice(array_values($data), 1));
    }

    /**
     * Returns a bounded history page without action IDs, raw requests or a new authority grant
     */
    public function testProjectHistoryReturnsOnlySafeTransitionFacts(): void
    {
        $project = $this->projectRecord();
        $actor = $this->actor->getId();
        $repository = $this->createMock(ProjectRepository::class);
        $repository->expects(self::once())->method('getById')->with($this->workspace, $this->project)
            ->willReturn($project);
        $audit = $this->createMock(ProjectChangeAudit::class);
        $audit->expects(self::once())->method('slice')->with($this->workspace, $this->project, 4, 3)->willReturn([
            new ProjectChange($actor, $this->at, 2, 3, ProjectLifecycle::ARCHIVED, ProjectLifecycle::ACTIVE),
            new ProjectChange(
                $actor,
                $this->at,
                1,
                2,
                new ProjectSources(),
                $project->getSources(),
                SourceChangeReason::LOCATOR_CHANGED
            ),
            new ProjectChange($actor, $this->at, 1, 2, ProjectLifecycle::ACTIVE, ProjectLifecycle::ARCHIVED)
        ]);
        $handler = new ListProjectHistoryHandler($repository, $audit);
        $queryRouter = new InMemoryQueryRouter();
        $queryRouter->registerHandler($handler::queryRegistration(), $handler);
        $realQueryBus = new RoutingQueryBus($queryRouter);
        $queryBus = $this->createQueryBus(static function (Query $query) use ($realQueryBus): mixed {
            self::assertInstanceOf(ListProjectHistory::class, $query);
            self::assertEquals($query, ListProjectHistory::fromArray($query->toArray()));

            return $realQueryBus->fetch($query);
        });
        $action = new ListProjectHistoryAction(
            $queryBus,
            $this->admission($queryBus),
            new ProjectReconciliationReadsResponder($this->jsendResponseFactory)
        );
        $data = $this->data($action->handle($this->request()->withAttribute(QueryString::class, [
            'offset' => '4', 'limit' => '2'
        ])));
        self::assertSame(['items', 'offset', 'limit', 'has_more'], array_keys($data));
        self::assertSame([4, 2, true], array_slice(array_values($data), 1));
        self::assertSame(['restored', 'source_changed'], array_column($data['items'], 'kind'));
        self::assertSame([
            'kind'            => 'restored',
            'actor_id'        => $actor->toString(),
            'at'              => '2026-10-20T12:00:00.123456+00:00',
            'before_revision' => 2,
            'after_revision'  => 3,
            'before'          => 'archived',
            'after'           => 'active',
            'reason'          => null
        ], $data['items'][0]);
        self::assertSame('locator_changed', $data['items'][1]['reason']);
        self::assertSame('app', $data['items'][1]['after']['primary']['repository']);
    }

    /**
     * Keeps a mutation acknowledgement separate from physical link reads
     */
    private function assertAcknowledged(ResponseInterface $response): void
    {
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(['status' => 'success', 'data' => null], json_decode(
            (string) $response->getBody(),
            true,
            32,
            JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Supplies the initial scope and substitutes the queried application boundary
     *
     * @param callable(Query): mixed $projectQuery
     */
    private function createQueryBus(callable $projectQuery, string $denial = ''): QueryBus
    {
        $queryBus = $this->createStub(QueryBus::class);
        $queryBus->method('fetch')->willReturnCallback(function (Query $query) use ($projectQuery, $denial): mixed {
            if ($query instanceof FindInitialWorkspace) {
                return new WorkspaceView($this->workspace, $this->at);
            }
            if ($query instanceof GetRoleById) {
                self::assertEquals($this->managedRole, $query->getRoleId());
                if ($denial === 'role') {
                    throw new ResourceNotFound('Unavailable role');
                }

                return RoleView::fromRole(
                    Role::defineManaged($this->managedRole, RoleName::fromString('ROLE_SUPER_ADMIN'), [], $this->at)
                );
            }
            if ($query instanceof GetUserById) {
                self::assertEquals($this->actor->getId(), $query->getUserId());
                if ($denial === 'user') {
                    throw new ResourceNotFound('Unavailable user');
                }
                if ($denial === 'membership') {
                    $this->actor->removeRole($this->managedRole, $this->at);
                }

                return UserView::fromUser($this->actor);
            }

            return $projectQuery($query);
        });

        return $queryBus;
    }

    /**
     * Uses the actual scope check with an authoritative current user and role result
     */
    private function admission(QueryBus $queryBus): ProjectWorkspaceAdmission
    {
        return new ProjectWorkspaceAdmission($queryBus);
    }

    /**
     * Builds an already authenticated request with separate route identities
     */
    private function request(?WorkspaceId $workspace = null): ServerRequestInterface
    {
        $route = $this->createStub(RouteInterface::class);
        $route->method('getArgument')->willReturnMap([
            ['workspace_id', null, ($workspace ?? $this->workspace)->toString()],
            ['project_id', null, $this->project->toString()]
        ]);
        $authentication = new AuthenticationContext(
            $this->actor->getId(),
            RefreshSessionId::generate(),
            $this->actor->getAuthenticationVersion()
        );

        return new ServerRequestFactory()->createServerRequest('GET', '/projects')
            ->withAttribute(RouteContext::ROUTE, $route)
            ->withAttribute(RouteContext::ROUTE_PARSER, $this->createStub(RouteParserInterface::class))
            ->withAttribute(RouteContext::ROUTING_RESULTS, $this->createStub(RoutingResults::class))
            ->withAttribute(AuthenticationContext::class, $authentication);
    }

    /**
     * Supplies safe Project facts with explicit primary and equivalent source evidence
     */
    private function view(): ProjectView
    {
        return ProjectView::fromProject($this->projectRecord());
    }

    /**
     * Supplies the current Project in the admitted scope
     */
    private function projectRecord(): Project
    {
        $source = static fn (string $name): SourceDescriptor => SourceDescriptor::fromInput([
            'type' => 'github_repository_v1', 'locator' => 'https://github.com/team/'.$name
        ]);

        return Project::register(
            $this->project,
            $this->workspace,
            new ProjectMetadata('Project Alpha', 'project-alpha'),
            new ProjectSources($source('app'), [$source('mirror')]),
            $this->actor->getId(),
            $this->at
        );
    }

    /**
     * Checks that the success envelope is private and returns only its public data fields
     *
     * @return array<string, mixed>
     */
    private function data(ResponseInterface $response): array
    {
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertFalse($response->hasHeader('Set-Cookie'));
        $body = json_decode((string) $response->getBody(), true, 32, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('success', $body['status']);
        self::assertIsArray($body['data']);

        return $body['data'];
    }
}
