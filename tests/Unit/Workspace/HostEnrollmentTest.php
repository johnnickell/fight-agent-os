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
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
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
        self::assertEquals($command, EnrollInitialHost::fromArray($command->toArray()));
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
        (new EnrollInitialHostHandler($repository, $audit, $unitOfWork, $clock))
            ->handle(CommandMessage::create($command));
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
        $message = QueryMessage::create(FindInitialHost::fromArray((new FindInitialHost())->toArray()));
        self::assertSame(FindInitialHost::class, FindInitialHostHandler::queryRegistration());
        self::assertNull($handler->handle($message));
        self::assertEquals(
            new HostView($host->getId(), $host->getWorkspaceId(), $host->getEnrolledAt(), 1),
            $handler->handle($message)
        );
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
            new AccessClock(new DateTimeImmutable())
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
