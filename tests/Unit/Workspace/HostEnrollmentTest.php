<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use App\Application\Workspace\Host\CommandHandler\EnrollInitialHostHandler;
use App\Application\Workspace\Host\HostEnrollmentAudit;
use App\Application\Workspace\Host\QueryHandler\FindInitialHostHandler;
use App\Application\Workspace\Host\View\HostView;
use App\Domain\Workspace\Host\Command\EnrollInitialHost;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Host\Query\FindInitialHost;
use App\Domain\Workspace\Workspace\Command\BootstrapWorkspace;
use App\Domain\Workspace\Workspace\Query\FindInitialWorkspace;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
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
 * Exercises explicit Host enrollment and read-only inspection
 */
final class HostEnrollmentTest extends TestCase
{
    private bool $insideTransaction = false;
    /**
     * Adds the exact identity and its audit inside the same transaction
     */
    public function testEnrollmentCoordinatesIdentityAndAudit(): void
    {
        $command = new EnrollInitialHost(HostId::generate(), WorkspaceId::generate(), UserId::generate());
        $clock = new AccessClock(new DateTimeImmutable('2026-11-07T12:00:00Z'));
        $expected = new Host($command->getHostId(), $command->getWorkspaceId(), $clock->now());
        $unitOfWork = $this->createMock(TransactionalUnitOfWork::class);
        $unitOfWork->expects(self::once())->method('commitTransactional')->willReturnCallback(
            function (callable $operation): mixed {
                $this->insideTransaction = true;
                try {
                    return $operation();
                } finally {
                    $this->insideTransaction = false;
                }
            }
        );
        $repository = $this->createMock(HostRepository::class);
        $repository->expects(self::once())->method('addInitial')->willReturnCallback(
            function (Host $host) use ($expected): void {
                self::assertTrue($this->insideTransaction);
                self::assertEquals($expected, $host);
            }
        );
        $audit = $this->createMock(HostEnrollmentAudit::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(
            function (Host $host, UserId $operatorId) use ($command, $expected): void {
                self::assertTrue($this->insideTransaction);
                self::assertEquals($expected, $host);
                self::assertSame($command->getOperatorId(), $operatorId);
            }
        );
        self::assertSame(EnrollInitialHost::class, EnrollInitialHostHandler::commandRegistration());
        (new EnrollInitialHostHandler(
            $repository,
            $audit,
            $unitOfWork,
            $clock,
            $this->createStub(EventDispatcher::class)
        ))->handle(CommandMessage::create($command));
    }

    /**
     * Shows only current safe enrollment facts and does not create missing state
     */
    public function testCurrentState(): void
    {
        $host = new Host(HostId::generate(), WorkspaceId::generate(), new DateTimeImmutable('2026-11-07T12:00:00Z'));
        $repository = $this->createMock(HostRepository::class);
        $repository->expects(self::never())->method('addInitial');
        $repository->method('findInitial')->willReturnOnConsecutiveCalls(null, $host);
        $handler = new FindInitialHostHandler($repository);
        $message = QueryMessage::create(new FindInitialHost());
        self::assertSame(FindInitialHost::class, FindInitialHostHandler::queryRegistration());
        self::assertNull($handler->handle($message));
        self::assertEquals(
            new HostView($host->getId(), $host->getWorkspaceId(), $host->getEnrolledAt(), 1),
            $handler->handle($message)
        );
    }

    /**
     * Reconstructs enrollment and discovery using their exact payload fields
     */
    public function testHostMessagesAreFullySerializable(): void
    {
        $hostId = HostId::generate();
        $workspaceId = WorkspaceId::generate();
        $operatorId = UserId::generate();
        $command = new EnrollInitialHost($hostId, $workspaceId, $operatorId);
        $commandEnvelope = json_decode(CommandMessage::create($command)->toString(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([
            'host_id'      => $hostId->toString(),
            'workspace_id' => $workspaceId->toString(),
            'operator_id'  => $operatorId->toString()
        ], $commandEnvelope['payload']);
        self::assertEquals($command, CommandMessage::arrayDeserialize($commandEnvelope)->payload());

        $query = new FindInitialHost();
        $queryEnvelope = json_decode(QueryMessage::create($query)->toString(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], $queryEnvelope['payload']);
        self::assertEquals($query, QueryMessage::arrayDeserialize($queryEnvelope)->payload());
    }

    /**
     * Reports the failed enrollment once without changing the original error
     */
    public function testEnrollmentReportsAndRethrowsTheOriginalFailure(): void
    {
        $command = new EnrollInitialHost(HostId::generate(), WorkspaceId::generate(), UserId::generate());
        $originalFailure = new RuntimeException('Private transaction error');
        $transactionalUnitOfWork = $this->createStub(TransactionalUnitOfWork::class);
        $transactionalUnitOfWork->method('commitTransactional')->willThrowException($originalFailure);
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $eventDispatcher->expects(self::once())->method('trigger')
            ->with(new CommandFailedEvent($command, 'Host enrollment failed.'))
            ->willThrowException(new RuntimeException('Report unavailable.'));
        $handler = new EnrollInitialHostHandler(
            $this->createStub(HostRepository::class),
            $this->createStub(HostEnrollmentAudit::class),
            $transactionalUnitOfWork,
            new AccessClock(new DateTimeImmutable()),
            $eventDispatcher
        );
        try {
            $handler->handle(CommandMessage::create($command));
            self::fail('Expected the original enrollment failure.');
        } catch (RuntimeException $failure) {
            self::assertSame($originalFailure, $failure);
        }
    }

    /**
     * Rejects unrelated commands without opening a transaction
     */
    public function testWrongCommandCannotEnroll(): void
    {
        $unitOfWork = $this->createMock(TransactionalUnitOfWork::class);
        $unitOfWork->expects(self::never())->method('commitTransactional');
        $handler = new EnrollInitialHostHandler(
            $this->createStub(HostRepository::class),
            $this->createStub(HostEnrollmentAudit::class),
            $unitOfWork,
            new AccessClock(new DateTimeImmutable()),
            $this->createStub(EventDispatcher::class)
        );
        $this->expectException(InvalidArgumentException::class);
        $handler->handle(CommandMessage::create(new BootstrapWorkspace(WorkspaceId::generate(), UserId::generate())));
    }

    /**
     * Rejects unrelated queries rather than exposing Host metadata
     */
    public function testWrongQueryCannotInspect(): void
    {
        $repository = $this->createMock(HostRepository::class);
        $repository->expects(self::never())->method('findInitial');
        $this->expectException(InvalidArgumentException::class);
        (new FindInitialHostHandler($repository))->handle(QueryMessage::create(new FindInitialWorkspace()));
    }
}
