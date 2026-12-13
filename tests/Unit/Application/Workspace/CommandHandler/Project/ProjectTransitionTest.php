<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Workspace\CommandHandler\Project;

use App\Application\Workspace\CommandHandler\Project\ArchiveProjectHandler;
use App\Application\Workspace\CommandHandler\Project\ChangeProjectSourceHandler;
use App\Application\Workspace\CommandHandler\Project\RestoreProjectHandler;
use App\Application\Workspace\Project\ProjectArchiveReferences;
use App\Application\Workspace\Project\ProjectChangeAudit;
use App\Application\Workspace\Project\ProjectReferenceOwner;
use App\Domain\Workspace\Project\Command\ArchiveProject;
use App\Domain\Workspace\Project\Command\ChangeProjectSource;
use App\Domain\Workspace\Project\Command\RestoreProject;
use App\Domain\Workspace\Project\Event\ProjectArchived;
use App\Domain\Workspace\Project\Event\ProjectRestored;
use App\Domain\Workspace\Project\Event\ProjectSourceChanged;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\SourceChangeReason;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\Command\BootstrapWorkspace;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\InMemoryCommandRouter;
use Fight\Common\Adapter\Messaging\Command\Sync\RoutingCommandBus;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use Fight\Common\Domain\Messaging\Event\Event;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\AccessClock;
use Throwable;

/**
 * Protects Project transition and success event ordering
 */
final class ProjectTransitionTest extends TestCase
{
    private bool $inside = false;

    /**
     * Coordinates scoped changes and required audit without announcing an uncommitted result
     */
    #[DataProvider('transitions')]
    public function testTransition(string $operation, string $outcome): void
    {
        $at = new DateTimeImmutable('2026-12-07T12:00:00Z');
        $actor = UserId::generate();
        $project = Project::register(
            ProjectId::generate(),
            WorkspaceId::generate(),
            new ProjectMetadata('Project', 'project'),
            new ProjectSources(),
            UserId::generate(),
            $at->modify('-2 days')
        );
        if ($operation === 'restore') {
            $project = $project->archive(1, false, $actor, $at->modify('-1 day'));
        }
        $sources = new ProjectSources(SourceDescriptor::fromInput([
            'type' => 'git_network_v1', 'locator' => 'https://github.com/team/project.git'
        ]));
        $reason = $operation === 'source' ? SourceChangeReason::LOCATOR_CHANGED : null;
        $command = match ($operation) {
            'source' => new ChangeProjectSource($project->getWorkspaceId(), $project->getId(), $actor, 1, 1, $sources,
                SourceChangeReason::LOCATOR_CHANGED),
            'archive' => new ArchiveProject($project->getWorkspaceId(), $project->getId(), $actor, 1),
            default => new RestoreProject($project->getWorkspaceId(), $project->getId(), $actor, 2, 1)
        };
        $eventClass = match ($operation) {
            'source' => ProjectSourceChanged::class,
            'archive' => ProjectArchived::class,
            default => ProjectRestored::class
        };
        $auditFailure = new RuntimeException('Required audit unavailable');
        $publicationFailure = new RuntimeException('Event delivery unavailable');
        $transactionalUnitOfWork = $this->createMock(TransactionalUnitOfWork::class);
        $transactionalUnitOfWork->expects($outcome === 'wrong_command' ? self::never() : self::once())
            ->method('commitTransactional')->willReturnCallback(function (callable $work): mixed {
                $this->inside = true;
                try {
                    return $work();
                } finally {
                    $this->inside = false;
                }
            });
        $repository = $this->createMock(ProjectRepository::class);
        $repository->expects($outcome === 'wrong_command' ? self::never() : self::once())->method('lock')
            ->with($project->getWorkspaceId(), $project->getId())->willReturnCallback(
                function () use ($outcome, $project): ?Project {
                    self::assertTrue($this->inside);

                    return $outcome === 'missing' ? null : $project;
                }
            );
        $attemptsWrite = in_array($outcome, ['committed', 'audit_failure', 'event_failure'], true);
        $stored = null;
        $repository->expects($attemptsWrite ? self::once() : self::never())->method('saveTransition')
            ->willReturnCallback(function (
                Project $before,
                Project $after
            ) use (
                &$stored,
                $project,
                $actor,
                $at,
                $operation,
                $sources
            ): void {
                self::assertTrue($this->inside);
                self::assertSame($project, $before);
                self::assertEquals($project->getId(), $after->getId());
                self::assertEquals($actor, $after->getUpdatedBy());
                self::assertEquals($at, $after->getUpdatedAt());
                self::assertSame($operation !== 'archive', $after->isActive());
                self::assertEquals($operation === 'source' ? $sources : $before->getSources(), $after->getSources());
                self::assertSame($operation === 'source' ? 2 : 1, $after->getSourceRevision());
                self::assertSame(
                    $operation === 'source' ? 1 : $before->getLifecycleRevision() + 1,
                    $after->getLifecycleRevision()
                );
                $stored = $after;
            });
        $audit = $this->createMock(ProjectChangeAudit::class);
        $audit->expects($attemptsWrite ? self::once() : self::never())->method('record')
            ->willReturnCallback(function (
                Project $before,
                Project $after,
                ?SourceChangeReason $recorded = null
            ) use (
                &$stored,
                $project,
                $reason,
                $outcome,
                $auditFailure
            ): void {
                self::assertTrue($this->inside);
                self::assertSame($project, $before);
                self::assertSame($stored, $after);
                self::assertSame($reason, $recorded);
                if ($outcome === 'audit_failure') {
                    throw $auditFailure;
                }
            });
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $notifications = [];
        $transactionStates = [];
        $eventDispatcher->method('trigger')->willReturnCallback(function (Event $event) use (
            &$notifications,
            &$transactionStates,
            $eventClass,
            $outcome,
            $publicationFailure
        ): void {
            $notifications[] = $event;
            $transactionStates[] = $this->inside;
            if ($event instanceof $eventClass && $outcome === 'event_failure') {
                throw $publicationFailure;
            }
            if ($event instanceof CommandFailedEvent && $outcome === 'audit_failure') {
                throw new RuntimeException('Report unavailable.');
            }
        });
        $references = $this->createStub(ProjectReferenceOwner::class);
        $references->method('hasNonterminalReferences')->willReturn($outcome === 'open_reference');
        $clock = new AccessClock($at);
        $handler = match ($operation) {
            'source' => new ChangeProjectSourceHandler(
                $repository,
                $audit,
                $transactionalUnitOfWork,
                $clock,
                $eventDispatcher
            ),
            'archive' => new ArchiveProjectHandler(
                $repository,
                $audit,
                $transactionalUnitOfWork,
                $clock,
                $eventDispatcher,
                new ProjectArchiveReferences([$references])
            ),
            default => new RestoreProjectHandler(
                $repository,
                $audit,
                $transactionalUnitOfWork,
                $clock,
                $eventDispatcher
            )
        };
        $exception = match ($outcome) {
            'wrong_command' => InvalidArgumentException::class,
            'missing' => ResourceNotFound::class,
            'open_reference' => ProjectConflict::class,
            'audit_failure', 'event_failure' => RuntimeException::class,
            default => null
        };
        $failure = null;
        try {
            if ($outcome === 'wrong_command') {
                $handler->handle(CommandMessage::create(new BootstrapWorkspace($project->getWorkspaceId(), $actor)));
            } else {
                $router = new InMemoryCommandRouter();
                $router->registerHandler($handler::commandRegistration(), $handler);
                new RoutingCommandBus($router)->execute($command);
            }
        } catch (Throwable $caught) {
            $failure = $caught;
        }
        if ($exception === null) {
            self::assertNull($failure);
        } else {
            self::assertInstanceOf($exception, $failure);
        }
        if ($outcome === 'audit_failure' || $outcome === 'event_failure') {
            self::assertSame($outcome === 'audit_failure' ? $auditFailure : $publicationFailure, $failure);
        }
        $expectedEvents = match ($outcome) {
            'wrong_command' => [],
            'committed' => [$eventClass],
            'event_failure' => [$eventClass, CommandFailedEvent::class],
            default => [CommandFailedEvent::class]
        };
        self::assertSame($expectedEvents, array_map(static fn(Event $event): string => $event::class, $notifications));
        self::assertSame(array_fill(0, count($expectedEvents), false), $transactionStates);
        foreach ($notifications as $event) {
            if ($event instanceof CommandFailedEvent) {
                self::assertSame($command, $event->getCommand());
                $expectedDescription = match ($outcome) {
                    'event_failure' => 'Project committed; event delivery failed.',
                    default => 'Project change failed.'
                };
                self::assertSame($expectedDescription, $event->getErrorMessage());
            } else {
                self::assertSame([
                    'workspace_id' => $project->getWorkspaceId()->toString(),
                    'project_id'   => $project->getId()->toString()
                ], $event->toArray());
            }
        }
    }

    /**
     * Supplies common failures and the archive-specific downstream refusal
     *
     * @return iterable<string, array{string, string}>
     */
    public static function transitions(): iterable
    {
        foreach (['source', 'archive', 'restore'] as $operation) {
            foreach (['committed', 'missing', 'wrong_command', 'audit_failure', 'event_failure'] as $outcome) {
                yield $operation.' '.$outcome => [$operation, $outcome];
            }
        }
        yield 'archive open reference' => ['archive', 'open_reference'];
    }
}
