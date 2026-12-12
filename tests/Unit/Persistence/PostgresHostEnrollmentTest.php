<?php

declare(strict_types=1);

namespace Tests\Unit\Persistence;

use App\Adapter\Persistence\Workspace\Host\PostgresHostEnrollmentAudit;
use App\Adapter\Persistence\Workspace\Host\PostgresHostRepository;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\InitialHostAlreadyExists;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Exercises Host persistence mapping and refusal to write outside the owning transaction
 */
final class PostgresHostEnrollmentTest extends TestCase
{
    /**
     * Reconstitutes exact current enrollment without inventing identity when absent
     */
    public function testRead(): void
    {
        $host = $this->host();
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturnOnConsecutiveCalls(false, [
            'id'           => $host->getId()->toString(),
            'workspace_id' => $host->getWorkspaceId()->toString(),
            'enrolled_at'  => '2026-11-07 12:00:00.654321+00:00',
            'revision'     => '1'
        ]);
        $repository = new PostgresHostRepository($connection);
        self::assertNull($repository->findInitial());
        self::assertEquals($host, $repository->findInitial());
    }

    /**
     * Preserves typed relationships and treats a lost initial-slot claim as a conflict
     */
    public function testInsertionAndSlotConflict(): void
    {
        $host = $this->host();
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::exactly(2))->method('executeStatement')->with(self::isType('string'), [
            $host->getId()->toString(), $host->getWorkspaceId()->toString(), '2026-11-07 12:00:00.654321+00:00', 1
        ])->willReturnOnConsecutiveCalls(1, 0);
        $repository = new PostgresHostRepository($connection);
        $repository->addInitial($host);
        $this->expectException(InitialHostAlreadyExists::class);
        $repository->addInitial($host);
    }

    /**
     * Writes attributable enrollment evidence with the same Host and Workspace and no result snapshot
     */
    public function testAudit(): void
    {
        $host = $this->host();
        $operator = UserId::generate();
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::once())->method('insert')->with('host_enrollment_audit', self::callback(
            static function (array $record) use ($host, $operator): bool {
                self::assertNotEmpty($record['id']);
                unset($record['id']);

                return $record === [
                    'workspace_id'         => $host->getWorkspaceId()->toString(),
                    'host_id'              => $host->getId()->toString(),
                    'actor_type'           => 'installation_operator',
                    'actor_id'             => $operator->toString(),
                    'action'               => 'host_enrolled',
                    'predecessor_revision' => 0,
                    'result_revision'      => 1,
                    'result_code'          => 'created',
                    'created_at'           => '2026-11-07 12:00:00.654321+00:00'
                ];
            }
        ));
        (new PostgresHostEnrollmentAudit($connection))->record($host, $operator);
    }

    /**
     * Refuses detached Host insertion
     */
    public function testDetachedHostWrite(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(false);
        $connection->expects(self::never())->method('executeStatement');
        $this->expectException(LogicException::class);
        (new PostgresHostRepository($connection))->addInitial($this->host());
    }

    /**
     * Refuses detached audit
     */
    public function testDetachedAudit(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(false);
        $connection->expects(self::never())->method('insert');
        $this->expectException(LogicException::class);
        (new PostgresHostEnrollmentAudit($connection))->record($this->host(), UserId::generate());
    }

    /**
     * Builds an enrolled Host with known timestamp precision
     */
    private function host(): Host
    {
        return new Host(
            HostId::generate(),
            WorkspaceId::generate(),
            new DateTimeImmutable('2026-11-07T12:00:00.654321Z')
        );
    }
}
