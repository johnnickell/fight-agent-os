<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use App\Application\Workspace\Project\ProjectChangeAudit;
use App\Application\Workspace\Project\QueryHandler\FindActiveProjectByIdHandler;
use App\Application\Workspace\Project\QueryHandler\GetProjectByIdHandler;
use App\Application\Workspace\Project\QueryHandler\ListProjectHistoryHandler;
use App\Application\Workspace\Project\QueryHandler\ListProjectsHandler;
use App\Application\Workspace\Project\QueryHandler\PreviewProjectConflictsHandler;
use App\Application\Workspace\Project\QueryHandler\PreviewProjectSourceChangeHandler;
use App\Application\Workspace\Project\View\ProjectView;
use App\Domain\Workspace\Project\Command\ArchiveProject;
use App\Domain\Workspace\Project\Command\ChangeProjectSource;
use App\Domain\Workspace\Project\Command\RegisterProject;
use App\Domain\Workspace\Project\Command\RestoreProject;
use App\Domain\Workspace\Project\Event\ProjectArchived;
use App\Domain\Workspace\Project\Event\ProjectRegistered;
use App\Domain\Workspace\Project\Event\ProjectRestored;
use App\Domain\Workspace\Project\Event\ProjectSourceChanged;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Project\ProjectLifecycle;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\Query\FindActiveProjectById;
use App\Domain\Workspace\Project\Query\GetProjectById;
use App\Domain\Workspace\Project\Query\ListProjectHistory;
use App\Domain\Workspace\Project\Query\ListProjects;
use App\Domain\Workspace\Project\Query\PreviewProjectConflicts;
use App\Domain\Workspace\Project\Query\PreviewProjectSourceChange;
use App\Domain\Workspace\Project\SourceChangeReason;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\Query\FindInitialWorkspace;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\AccessClock;

/**
 * Proves owned Project coordination and intentional typed reads independently of transport admission
 */
final class ProjectApplicationTest extends TestCase
{
    /**
     * Projects complete safe detail without writing
     */
    public function testProjectDetail(): void
    {
        $command = $this->command();
        $project = Project::register(
            $command->getProjectId(),
            $command->getWorkspaceId(),
            $command->getMetadata(),
            $command->getSources(),
            $command->getActorId(),
            $this->clock()->now()
        );
        $projectRepository = $this->createMock(ProjectRepository::class);
        $projectRepository->expects(self::never())->method('add');
        $projectRepository->method('getById')->with($command->getWorkspaceId(), $command->getProjectId())
            ->willReturn($project);
        $get = new GetProjectById($command->getWorkspaceId(), $command->getProjectId());
        $view = (new GetProjectByIdHandler($projectRepository))->handle(QueryMessage::create($get));
        $this->assertProjectFacts($command, $view);
    }

    /**
     * Checks the facts a Project read delivers to its caller
     */
    private function assertProjectFacts(RegisterProject $command, ProjectView $view): void
    {
        self::assertEquals($command->getProjectId(), $view->getProjectId());
        self::assertEquals($command->getWorkspaceId(), $view->getWorkspaceId());
        self::assertEquals('Project', $view->getDisplayName());
        self::assertEquals('project', $view->getSlug());
        self::assertEquals($command->getSources()->getPrimary(), $view->getPrimarySource());
        self::assertEquals($command->getSources()->getEquivalent(), $view->getEquivalentSources());
        self::assertEquals($command->getActorId(), $view->getCreatedBy());
        self::assertEquals($command->getActorId(), $view->getUpdatedBy());
        self::assertEquals(new DateTimeImmutable('2026-11-08T05:00:00Z'), $view->getCreatedAt());
        self::assertEquals(new DateTimeImmutable('2026-11-08T05:00:00Z'), $view->getUpdatedAt());
        self::assertEquals(1, $view->getMetadataRevision());
        self::assertEquals(1, $view->getSourceRevision());
        self::assertEquals(1, $view->getLifecycleRevision());
        self::assertEquals(ProjectLifecycle::ACTIVE, $view->getLifecycle());
        self::assertEquals(null, $view->getUpstreamSource());
        self::assertEquals(null, $view->getRestoreConflicts());
    }

    /**
     * Keeps an archived Project inspectable and reveals only whether its retained claims are taken
     */
    public function testArchivedProjectDetailPreviewsRestoreConflicts(): void
    {
        $command = $this->command();
        $now = $this->clock()->now();
        $archived = Project::register(
            $command->getProjectId(),
            $command->getWorkspaceId(),
            $command->getMetadata(),
            $command->getSources(),
            $command->getActorId(),
            $now
        )->archive(1, false, $command->getActorId(), $now);
        $projectRepository = $this->createMock(ProjectRepository::class);
        $projectRepository->expects(
            self::once()
        )->method('getById')->with($archived->getWorkspaceId(), $archived->getId())
            ->willReturn($archived);
        $projectRepository->expects(self::once())->method('hasActiveSlug')
            ->with($archived->getWorkspaceId(), $archived->getSlug())->willReturn(false);
        $projectRepository->expects(self::once())->method('countActiveSourceOwners')
            ->with($archived->getWorkspaceId(), $archived->getSources()->all())->willReturn(1);
        $view = new GetProjectByIdHandler($projectRepository)->handle(QueryMessage::create(
            new GetProjectById($archived->getWorkspaceId(), $archived->getId())
        ));
        self::assertSame($archived->getId(), $view->getProjectId());
        self::assertSame(ProjectLifecycle::ARCHIVED, $view->getLifecycle());
        self::assertNotNull($view->getRestoreConflicts());
        self::assertFalse($view->getRestoreConflicts()->isSlugClaimed());
        self::assertTrue($view->getRestoreConflicts()->isSourceClaimed());
    }

    /**
     * Refuses absent Projects and unrelated queries before reading private history or claims
     */
    #[DataProvider('unavailableReconciliationReads')]
    public function testReconciliationReadRefusesMissingScope(bool $history, bool $wrongMessage): void
    {
        $command = $this->command();
        $projectRepository = $this->createMock(ProjectRepository::class);
        $projectRepository->expects($wrongMessage ? self::never() : self::once())->method('getById')
            ->with($command->getWorkspaceId(), $command->getProjectId())->willReturn(null);
        $projectRepository->expects(self::never())->method('countActiveSourceOwners');
        $audit = $this->createMock(ProjectChangeAudit::class);
        $audit->expects(self::never())->method('slice');
        $handler = match ($history) {
            true    => new ListProjectHistoryHandler($projectRepository, $audit),
            false   => new PreviewProjectSourceChangeHandler($projectRepository)
        };
        $query = match (true) {
            $wrongMessage => new FindInitialWorkspace(),
            $history => new ListProjectHistory($command->getWorkspaceId(), $command->getProjectId()),
            default => new PreviewProjectSourceChange(
                $command->getWorkspaceId(),
                $command->getProjectId(),
                $command->getSources()
            )
        };

        $this->expectException($wrongMessage ? InvalidArgumentException::class : ResourceNotFound::class);
        $handler->handle(QueryMessage::create($query));
    }

    /**
     * Supplies absent-scope and mismatched-message cases for reconciliation reads
     *
     * @return iterable<array{bool,bool}>
     */
    public static function unavailableReconciliationReads(): iterable
    {
        foreach ([true, false] as $history) {
            yield [$history, true];
            yield [$history, false];
        }
    }

    /**
     * Refuses an invalid history page before a repository can read it
     */
    public function testRejectsUnboundedHistory(): void
    {
        $this->expectException(ProjectInputRejected::class);
        new ListProjectHistory(WorkspaceId::generate(), ProjectId::generate(), 0, 101);
    }

    /**
     * Returns a complete bounded page and detects the extra-item sentinel without writing
     */
    public function testPopulatedProjectPage(): void
    {
        $command = $this->command();
        $project = Project::register(
            $command->getProjectId(),
            $command->getWorkspaceId(),
            $command->getMetadata(),
            $command->getSources(),
            $command->getActorId(),
            $this->clock()->now()
        );
        $projectRepository = $this->createMock(ProjectRepository::class);
        $projectRepository->expects(self::never())->method('add');
        $list = new ListProjects($command->getWorkspaceId(), 2, 1);
        $projectRepository->expects(self::once())->method('slice')->with($command->getWorkspaceId(), 2, 2)
            ->willReturn([$project, $project]);
        $page = (new ListProjectsHandler($projectRepository))->handle(QueryMessage::create($list));
        self::assertCount(1, $page->getItems());
        $this->assertProjectFacts($command, $page->getItems()[0]);
        self::assertTrue($page->hasMore());
        self::assertSame([2, 1], [$page->getOffset(), $page->getLimit()]);
    }

    /**
     * Returns an empty page with the requested bounds and no further items or writes
     */
    public function testEmptyProjectPage(): void
    {
        $workspaceId = WorkspaceId::generate();
        $projectRepository = $this->createMock(ProjectRepository::class);
        $projectRepository->expects(self::never())->method('add');
        $projectRepository->expects(self::once())->method('slice')->with($workspaceId, 0, 26)->willReturn([]);
        $page = (new ListProjectsHandler($projectRepository))->handle(QueryMessage::create(
            new ListProjects($workspaceId)
        ));
        self::assertSame([], $page->getItems());
        self::assertFalse($page->hasMore());
        self::assertSame([0, 25], [$page->getOffset(), $page->getLimit()]);
    }

    /**
     * Reports claimed and clear advisory source membership without writing
     */
    #[DataProvider('conflictClaims')]
    public function testAdvisoryConflicts(bool $claimed): void
    {
        $command = $this->command();
        $preview = new PreviewProjectConflicts(
            $command->getWorkspaceId(),
            $command->getMetadata(),
            $command->getSources()
        );
        $projectRepository = $this->createMock(ProjectRepository::class);
        $projectRepository->expects(self::never())->method('add');
        $projectRepository->method('hasActiveSlug')->willReturn($claimed);
        $projectRepository->method('hasActiveSource')->willReturn($claimed);
        $conflicts = (new PreviewProjectConflictsHandler($projectRepository))->handle(QueryMessage::create($preview));
        self::assertSame($claimed, $conflicts->isSlugClaimed());
        self::assertSame($claimed, $conflicts->isSourceClaimed());
    }

    /**
     * Supplies occupied and available advisory claims
     *
     * @return iterable<string, array{bool}>
     */
    public static function conflictClaims(): iterable
    {
        yield 'claimed' => [true];
        yield 'clear' => [false];
    }

    /**
     * Preserves the Project message wire fields and typed values
     *
     * @param CommandMessage|QueryMessage|EventMessage $message
     * @param array<string, mixed>                     $expectedPayload
     */
    #[DataProvider('projectMessages')]
    public function testProjectMessagesAreFullySerializable(
        CommandMessage|QueryMessage|EventMessage $message,
        array $expectedPayload
    ): void {
        $json = $message->toString();
        $envelope = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($expectedPayload, $envelope['payload']);
        $restored = $message::arrayDeserialize($envelope);
        self::assertEquals($message->payload(), $restored->payload());
    }

    /**
     * Supplies complete expected payloads independently of message serialization
     *
     * @return iterable<string, array{CommandMessage|QueryMessage|EventMessage, array<string, mixed>}>
     */
    public static function projectMessages(): iterable
    {
        $workspaceId = WorkspaceId::generate();
        $projectId = ProjectId::generate();
        $actorId = UserId::generate();
        $metadata = new ProjectMetadata('Project', 'project');
        $sources = new ProjectSources(SourceDescriptor::fromInput([
            'type'    => 'git_network_v1',
            'locator' => 'https://github.com/team/project'
        ]), []);
        $identity = ['workspace_id' => $workspaceId->toString(), 'project_id' => $projectId->toString()];
        $transition = [...$identity, 'actor_id' => $actorId->toString(), 'expected_revision' => 2];
        $primarySource = [
            'type'       => 'github_repository_v1',
            'authority'  => 'github.com',
            'owner'      => 'team',
            'repository' => 'project'
        ];
        $sourceFields = ['primary' => $primarySource, 'equivalent' => [], 'upstream' => null];
        $nameFields = ['display_name' => 'Project', 'slug' => 'project'];
        foreach ([null, $primarySource] as $primary) {
            $descriptors = $primary === null ? new ProjectSources() : $sources;
            $sourceSummary = ['primary_source' => $primary, 'equivalent_sources' => []];
            $variant = $primary === null ? 'without source' : 'with source';
            yield 'register '.$variant => [
                CommandMessage::create(new RegisterProject(
                    $projectId,
                    $workspaceId,
                    $actorId,
                    $metadata,
                    $descriptors
                )),
                [
                    'project_id'   => $projectId->toString(),
                    'workspace_id' => $workspaceId->toString(),
                    'actor_id'     => $actorId->toString(),
                    ...$nameFields,
                    ...$sourceSummary
                ]
            ];
            yield 'preview conflicts '.$variant => [
                QueryMessage::create(new PreviewProjectConflicts($workspaceId, $metadata, $descriptors)),
                ['workspace_id' => $workspaceId->toString(), ...$nameFields, ...$sourceSummary]
            ];
        }
        yield 'archive' => [
            CommandMessage::create(new ArchiveProject($workspaceId, $projectId, $actorId, 2)),
            $transition
        ];
        yield 'restore' => [
            CommandMessage::create(new RestoreProject($workspaceId, $projectId, $actorId, 2, 3)),
            [...$transition, 'expected_source_revision' => 3]
        ];
        yield 'change source' => [
            CommandMessage::create(new ChangeProjectSource(
                $workspaceId,
                $projectId,
                $actorId,
                2,
                4,
                $sources,
                SourceChangeReason::CORRECTION
            )),
            [...$transition, 'expected_lifecycle_revision' => 4, 'sources' => $sourceFields, 'reason' => 'correction']
        ];
        yield 'detail' => [QueryMessage::create(new GetProjectById($workspaceId, $projectId)), $identity];
        yield 'active detail' => [QueryMessage::create(new FindActiveProjectById($workspaceId, $projectId)), $identity];
        yield 'history page defaults' => [
            QueryMessage::create(new ListProjectHistory($workspaceId, $projectId)),
            [...$identity, 'offset' => 0, 'limit' => 25]
        ];
        yield 'project page' => [
            QueryMessage::create(new ListProjects($workspaceId, 2, 1)),
            ['workspace_id' => $workspaceId->toString(), 'offset' => 2, 'limit' => 1]
        ];
        yield 'preview source change' => [
            QueryMessage::create(new PreviewProjectSourceChange($workspaceId, $projectId, $sources)),
            [...$identity, 'sources' => $sourceFields]
        ];
        yield 'registered' => [EventMessage::create(new ProjectRegistered($workspaceId, $projectId)), $identity];
        yield 'archived' => [EventMessage::create(new ProjectArchived($workspaceId, $projectId)), $identity];
        yield 'restored' => [EventMessage::create(new ProjectRestored($workspaceId, $projectId)), $identity];
        yield 'source changed' => [EventMessage::create(new ProjectSourceChanged($workspaceId, $projectId)), $identity];
    }

    /**
     * Distinguishes required absence from infrastructure failure
     */
    public function testRequiredAbsence(): void
    {
        $projectRepository = $this->createStub(ProjectRepository::class);
        $projectRepository->method('getById')->willReturn(null);
        $this->expectException(ResourceNotFound::class);
        (new GetProjectByIdHandler($projectRepository))->handle(QueryMessage::create(new GetProjectById(
            WorkspaceId::generate(),
            ProjectId::generate()
        )));
    }

    /**
     * Preserves an unknown lookup failure instead of returning required absence
     */
    public function testUnknownLookupFailure(): void
    {
        $projectRepository = $this->createStub(ProjectRepository::class);
        $projectRepository->method('getById')->willThrowException(new RuntimeException('unavailable'));
        $this->expectException(RuntimeException::class);
        (new GetProjectByIdHandler($projectRepository))->handle(QueryMessage::create(new GetProjectById(
            WorkspaceId::generate(),
            ProjectId::generate()
        )));
    }

    /**
     * Rejects unbounded direct query requests
     */
    #[DataProvider('invalidPages')]
    public function testBoundedPages(int $offset, int $limit): void
    {
        $this->expectException(ProjectInputRejected::class);
        new ListProjects(WorkspaceId::generate(), $offset, $limit);
    }

    /**
     * Supplies rejected pagination bounds
     *
     * @return iterable<array{int, int}>
     */
    public static function invalidPages(): iterable
    {
        yield [-1, 25];
        yield [100001, 25];
        yield [0, 0];
        yield [0, 101];
    }

    /**
     * Rejects mismatched queries without writing
     *
     * @param string $handlerClass
     *
     * @phpstan-param class-string<QueryHandler> $handlerClass
     */
    #[DataProvider('mismatchedQueryHandlers')]
    public function testQueryRejectsMismatchedMessage(string $handlerClass): void
    {
        $projectRepository = $this->createMock(ProjectRepository::class);
        $projectRepository->expects(self::never())->method('add');
        $handler = new $handlerClass($projectRepository);
        $this->expectException(InvalidArgumentException::class);
        $handler->handle(QueryMessage::create(new FindInitialWorkspace()));
    }

    /**
     * Names every Project query rejection scenario
     *
     * @return iterable<string, array{class-string<QueryHandler>}>
     */
    public static function mismatchedQueryHandlers(): iterable
    {
        yield 'active lookup rejects initial Workspace lookup' => [FindActiveProjectByIdHandler::class];
        yield 'detail rejects initial Workspace lookup' => [GetProjectByIdHandler::class];
        yield 'pagination rejects initial Workspace lookup' => [ListProjectsHandler::class];
        yield 'conflict preview rejects initial Workspace lookup' => [PreviewProjectConflictsHandler::class];
    }

    /**
     * Supplies a source-bearing creation intent with owning generated identities
     */
    private function command(): RegisterProject
    {
        return new RegisterProject(
            ProjectId::generate(),
            WorkspaceId::generate(),
            UserId::generate(),
            new ProjectMetadata('Project', 'project'),
            new ProjectSources(
                SourceDescriptor::fromInput([
                    'type' => 'git_network_v1', 'locator' => 'https://github.com/team/project'
                ]),
                [SourceDescriptor::fromInput([
                    'type' => 'git_network_v1', 'locator' => 'https://mirror.test/team/project'
                ])]
            )
        );
    }

    /**
     * Supplies deterministic business time
     */
    private function clock(): AccessClock
    {
        return new AccessClock(new DateTimeImmutable('2026-11-08T05:00:00Z'));
    }
}
