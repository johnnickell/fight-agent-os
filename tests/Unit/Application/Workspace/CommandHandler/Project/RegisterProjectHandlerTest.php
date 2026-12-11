<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Workspace\CommandHandler\Project;

use App\Application\Workspace\CommandHandler\Project\RegisterProjectHandler;
use App\Application\Workspace\Project\ProjectRegistrationAudit;
use App\Domain\Workspace\Project\Command\RegisterProject;
use App\Domain\Workspace\Project\Event\ProjectRegistered;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\Command\BootstrapWorkspace;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\AccessClock;

/**
 * Class RegisterProjectHandlerTest
 */
final class RegisterProjectHandlerTest extends TestCase
{
    private bool $insideTransaction = false;

    /**
     * Preserves entry identity and explicitly audits before post-commit publication
     */
    public function testAtomicCoordinationAndPostCommitEvent(): void
    {
        $command = $this->command();
        $transactionalUnitOfWork = $this->transactions();
        $projectRepository = $this->createMock(ProjectRepository::class);
        $projectRegistrationAudit = $this->createMock(ProjectRegistrationAudit::class);
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $stored = null;
        $projectRepository->expects(self::once())->method('add')->willReturnCallback(function (Project $project) use (
            &$stored,
            $command
        ): void {
            self::assertTrue($this->insideTransaction);
            self::assertSame($command->getProjectId(), $project->getId());
            self::assertSame($command->getActorId(), $project->getCreatedBy());
            self::assertSame($command->getSources(), $project->getSources());
            $stored = $project;
        });
        $projectRegistrationAudit->expects(self::once())->method('record')->willReturnCallback(function (
            Project $project
        ) use (&$stored): void {
            self::assertTrue($this->insideTransaction);
            self::assertSame($stored, $project);
        });
        $eventDispatcher->expects(self::once())->method('trigger')->willReturnCallback(function (
            ProjectRegistered $event
        ) use ($command): void {
            self::assertFalse($this->insideTransaction);
            self::assertSame([
                'workspace_id' => $command->getWorkspaceId()->toString(),
                'project_id'   => $command->getProjectId()->toString()
            ], $event->toArray());
        });
        (new RegisterProjectHandler(
            $projectRepository,
            $projectRegistrationAudit,
            $transactionalUnitOfWork,
            $this->clock(),
            $eventDispatcher
        ))->handle(CommandMessage::create($command));
    }

    /**
     * Emits no success fact when required audit refuses creation
     */
    public function testAuditFailureHasNoSuccessEvent(): void
    {
        $projectRepository = $this->createMock(ProjectRepository::class);
        $projectRepository->expects(self::once())->method('add');
        $audit = $this->createStub(ProjectRegistrationAudit::class);
        $audit->method('record')->willThrowException(new RuntimeException('unavailable'));
        $events = $this->createMock(EventDispatcher::class);
        $events->expects(self::never())->method('trigger');
        $this->expectException(RuntimeException::class);
        (new RegisterProjectHandler($projectRepository, $audit, $this->transactions(), $this->clock(), $events))
            ->handle(CommandMessage::create($this->command()));
    }

    /**
     * Rejects mismatched dispatch without interpreting another owner's intent
     */
    public function testRegisterProjectRejectsMismatchedCommand(): void
    {
        $projectRepository = $this->createMock(ProjectRepository::class);
        $projectRepository->expects(self::never())->method('add');
        $handler = new RegisterProjectHandler(
            $projectRepository,
            $this->createStub(ProjectRegistrationAudit::class),
            $this->transactions(),
            $this->clock(),
            $this->createStub(EventDispatcher::class)
        );
        $this->expectException(InvalidArgumentException::class);
        $handler->handle(CommandMessage::create(new BootstrapWorkspace(WorkspaceId::generate(), UserId::generate())));
    }

    /**
     * Supplies creation intent with source evidence and generated identities
     */
    private function command(): RegisterProject
    {
        return new RegisterProject(
            ProjectId::generate(),
            WorkspaceId::generate(),
            UserId::generate(),
            new ProjectMetadata('Project', 'project'),
            new ProjectSources(SourceDescriptor::fromInput([
                'type'    => 'git_network_v1',
                'locator' => 'https://github.com/team/project'
            ]), [])
        );
    }

    /**
     * Supplies deterministic business time
     */
    private function clock(): AccessClock
    {
        return new AccessClock(new DateTimeImmutable('2026-11-08T05:00:00Z'));
    }

    /**
     * Models the generic transaction boundary without claiming database rollback evidence
     */
    private function transactions(): TransactionalUnitOfWork
    {
        $transactionalUnitOfWork = $this->createStub(TransactionalUnitOfWork::class);
        $transactionalUnitOfWork->method('commitTransactional')->willReturnCallback(function (
            callable $operation
        ): mixed {
            $this->insideTransaction = true;
            try {
                return $operation();
            } finally {
                $this->insideTransaction = false;
            }
        });

        return $transactionalUnitOfWork;
    }
}
