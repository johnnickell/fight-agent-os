<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use App\Application\Workspace\Workspace\CommandHandler\BootstrapWorkspaceHandler;
use App\Application\Workspace\Workspace\QueryHandler\FindInitialWorkspaceHandler;
use App\Application\Workspace\Workspace\QueryHandler\GetWorkspaceByIdHandler;
use App\Application\Workspace\Workspace\View\WorkspaceView;
use App\Application\Workspace\Workspace\WorkspaceBootstrapAudit;
use App\Domain\Workspace\Workspace\Command\BootstrapWorkspace;
use App\Domain\Workspace\Workspace\Query\FindInitialWorkspace;
use App\Domain\Workspace\Workspace\Query\GetWorkspaceById;
use App\Domain\Workspace\Workspace\Workspace;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Workspace\WorkspaceRepository;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\Command\AssignRoleToUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\AccessClock;

/**
 * Proves owned bootstrap coordination and safe current-state read semantics
 */
final class WorkspaceApplicationTest extends TestCase
{
    private bool $insideTransaction = false;

    /**
     * Preserves the entry-supplied identity and explicitly audits inside the same generic transaction
     */
    public function testBootstrapCoordinatesStateAndAudit(): void
    {
        $command = new BootstrapWorkspace(WorkspaceId::generate(), UserId::generate());
        $clock = new AccessClock(new DateTimeImmutable('2026-11-07T12:00:00Z'));
        $transactionalUnitOfWork = $this->createStub(TransactionalUnitOfWork::class);
        $transactionalUnitOfWork->method('commitTransactional')->willReturnCallback(
            function (callable $operation): mixed {
                $this->insideTransaction = true;
                try {
                    return $operation();
                } finally {
                    $this->insideTransaction = false;
                }
            }
        );
        $stored = null;
        $workspaceRepository = $this->createMock(WorkspaceRepository::class);
        $workspaceRepository->expects(self::once())->method('add')->willReturnCallback(
            function (Workspace $workspace) use (&$stored, $command, $clock): void {
                self::assertTrue($this->insideTransaction);
                self::assertTrue($command->getWorkspaceId()->equals($workspace->getId()));
                self::assertSame($clock->now(), $workspace->getCreatedAt());
                $stored = $workspace;
            }
        );
        $audit = $this->createMock(WorkspaceBootstrapAudit::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(
            function (Workspace $workspace, UserId $operator) use (&$stored, $command): void {
                self::assertTrue($this->insideTransaction);
                self::assertSame($stored, $workspace);
                self::assertTrue($command->getOperatorId()->equals($operator));
            }
        );
        (new BootstrapWorkspaceHandler(
            $workspaceRepository,
            $audit,
            $transactionalUnitOfWork,
            $clock,
            $this->createStub(EventDispatcher::class)
        ))->handle(CommandMessage::create($command));
        self::assertFalse($this->insideTransaction);
    }

    /**
     * Projects current facts rather than an original-response snapshot and never writes on reads
     */
    public function testCurrentWorkspaceReads(): void
    {
        $workspace = new Workspace(WorkspaceId::generate(), new DateTimeImmutable('2026-11-07T12:00:00Z'));
        $workspaceRepository = $this->createMock(WorkspaceRepository::class);
        $workspaceRepository->expects(self::never())->method('add');
        $workspaceRepository->method('findInitial')->willReturnOnConsecutiveCalls(null, $workspace);
        $workspaceRepository->method('getById')->with($workspace->getId())->willReturn($workspace);
        $find = new FindInitialWorkspace();
        $optional = new FindInitialWorkspaceHandler($workspaceRepository);
        self::assertNull($optional->handle(QueryMessage::create($find)));
        $current = $optional->handle(QueryMessage::create($find));
        self::assertInstanceOf(WorkspaceView::class, $current);
        self::assertTrue($workspace->getId()->equals($current->getId()));
        self::assertSame($workspace->getCreatedAt(), $current->getCreatedAt());
        $get = new GetWorkspaceById($workspace->getId());
        self::assertEquals($current, (new GetWorkspaceByIdHandler($workspaceRepository))->handle(
            QueryMessage::create($get)
        ));
    }

    /**
     * Reconstructs each Workspace command and query without changing its payload fields
     */
    public function testWorkspaceMessagesAreFullySerializable(): void
    {
        $workspaceId = WorkspaceId::generate();
        $operatorId = UserId::generate();
        $identity = ['workspace_id' => $workspaceId->toString()];
        $messages = [
            [CommandMessage::create(new BootstrapWorkspace($workspaceId, $operatorId)), [
                ...$identity,
                'operator_id' => $operatorId->toString()
            ]],
            [QueryMessage::create(new FindInitialWorkspace()), []],
            [QueryMessage::create(new GetWorkspaceById($workspaceId)), $identity]
        ];
        foreach ($messages as [$message, $expectedPayload]) {
            $envelope = json_decode($message->toString(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($expectedPayload, $envelope['payload']);
            self::assertEquals($message->payload(), $message::arrayDeserialize($envelope)->payload());
        }
    }

    /**
     * Reports failed bootstrap once and preserves the original exception
     */
    public function testBootstrapReportsAndRethrowsTheOriginalFailure(): void
    {
        $command = new BootstrapWorkspace(WorkspaceId::generate(), UserId::generate());
        $originalFailure = new RuntimeException('Private transaction error');
        $transactionalUnitOfWork = $this->createStub(TransactionalUnitOfWork::class);
        $transactionalUnitOfWork->method('commitTransactional')->willThrowException($originalFailure);
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $eventDispatcher->expects(self::once())->method('trigger')
            ->with(new CommandFailedEvent($command, 'Workspace bootstrap failed.'))
            ->willThrowException(new RuntimeException('Report unavailable.'));
        $handler = new BootstrapWorkspaceHandler(
            $this->createStub(WorkspaceRepository::class),
            $this->createStub(WorkspaceBootstrapAudit::class),
            $transactionalUnitOfWork,
            new AccessClock(new DateTimeImmutable()),
            $eventDispatcher
        );
        try {
            $handler->handle(CommandMessage::create($command));
            self::fail('Expected the original bootstrap failure.');
        } catch (RuntimeException $failure) {
            self::assertSame($originalFailure, $failure);
        }
    }

    /**
     * Distinguishes a required absent identity from an internal unavailable lookup
     */
    public function testRequiredAbsence(): void
    {
        $workspaceRepository = $this->createStub(WorkspaceRepository::class);
        $workspaceRepository->method('getById')->willReturn(null);
        $this->expectException(ResourceNotFound::class);
        (new GetWorkspaceByIdHandler($workspaceRepository))->handle(QueryMessage::create(
            new GetWorkspaceById(WorkspaceId::generate())
        ));
    }

    /**
     * Preserves unavailable lookup failures instead of inventing absence
     */
    public function testLookupFailureIsNotAbsence(): void
    {
        $workspaceRepository = $this->createStub(WorkspaceRepository::class);
        $workspaceRepository->method('findInitial')->willThrowException(new RuntimeException('unavailable'));
        $this->expectException(RuntimeException::class);
        (new FindInitialWorkspaceHandler($workspaceRepository))->handle(
            QueryMessage::create(new FindInitialWorkspace())
        );
    }

    /**
     * Rejects mismatched dispatch without interpreting a different message as bootstrap or a read
     */
    public function testBootstrapRejectsMismatchedCommand(): void
    {
        $workspaceRepository = $this->createMock(WorkspaceRepository::class);
        $workspaceRepository->expects(self::never())->method('add');
        $bootstrap = new BootstrapWorkspaceHandler(
            $workspaceRepository,
            $this->createStub(WorkspaceBootstrapAudit::class),
            $this->createStub(TransactionalUnitOfWork::class),
            new AccessClock(new DateTimeImmutable('2026-11-07T12:00:00Z')),
            $this->createStub(EventDispatcher::class)
        );
        $this->expectException(InvalidArgumentException::class);
        $bootstrap->handle(CommandMessage::create(
            new AssignRoleToUser(
                UserId::generate(),
                UserId::generate(),
                RoleId::generate()
            )
        ));
    }

    /**
     * Rejects a required lookup passed to initial Workspace discovery without writing
     */
    public function testFindInitialRejectsMismatchedQuery(): void
    {
        $workspaceRepository = $this->createMock(WorkspaceRepository::class);
        $workspaceRepository->expects(self::never())->method('add');
        $handler = new FindInitialWorkspaceHandler($workspaceRepository);
        $this->expectException(InvalidArgumentException::class);
        $handler->handle(QueryMessage::create(new GetWorkspaceById(WorkspaceId::generate())));
    }

    /**
     * Rejects initial discovery passed to a required Workspace lookup without writing
     */
    public function testGetWorkspaceRejectsMismatchedQuery(): void
    {
        $workspaceRepository = $this->createMock(WorkspaceRepository::class);
        $workspaceRepository->expects(self::never())->method('add');
        $handler = new GetWorkspaceByIdHandler($workspaceRepository);
        $this->expectException(InvalidArgumentException::class);
        $handler->handle(QueryMessage::create(new FindInitialWorkspace()));
    }
}
