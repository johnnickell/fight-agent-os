<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Adapter\Persistence\Workspace\Host\PostgresHostEnrollmentAudit;
use App\Adapter\Persistence\Workspace\Host\PostgresHostRepository;
use App\Application\Workspace\Host\CommandHandler\EnrollInitialHostHandler;
use App\Application\Workspace\Host\HostEnrollmentAudit;
use App\Domain\Workspace\Host\Command\EnrollInitialHost;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\InitialHostAlreadyExists;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTransactionalUnitOfWork;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\AccessClock;

/**
 * Proves the Host claim and required audit share the PostgreSQL transaction
 */
final class InitialHostEnrollmentTest extends TestCase
{
    private Connection $connection;
    private PostgresHostRepository $repository;
    private EnrollInitialHost $command;
    private AccessClock $clock;

    /**
     * Seeds only the initial Workspace in the guarded test database
     */
    protected function setUp(): void
    {
        $url = (string) getenv('TEST_DATABASE_URL');
        $guard = new DatabaseTargetGuard(explode(',', (string) getenv('TEST_DATABASE_ALLOWED_HOST')));
        $expected = $guard->assertConfigured((string) getenv('APP_ENV'), $url);
        $this->connection = DriverManager::getConnection((new DsnParser([
            'postgres' => 'pdo_pgsql', 'postgresql' => 'pdo_pgsql'
        ]))->parse($url));
        $guard->assertConnected($this->connection, $expected);
        $this->connection->executeStatement('TRUNCATE workspaces CASCADE');
        $this->clock = new AccessClock(new DateTimeImmutable('2026-11-07T12:00:00.654321Z'));
        $this->command = new EnrollInitialHost(HostId::generate(), WorkspaceId::generate(), UserId::generate());
        $this->connection->insert('workspaces', [
            'id'                => $this->command->getWorkspaceId()->toString(),
            'installation_slot' => 'initial',
            'created_at'        => $this->clock->now()->format('Y-m-d H:i:s.uP')
        ]);
        $this->repository = new PostgresHostRepository($this->connection);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    /**
     * Preserves the original identity and audit through a competing initial-slot request
     */
    public function testOneInitialEnrollment(): void
    {
        $handler = $this->handler(new PostgresHostEnrollmentAudit($this->connection));
        self::assertNull((new PostgresHostRepository($this->connection))->findInitial());
        $handler->handle(CommandMessage::create($this->command));
        $competing = new EnrollInitialHost(HostId::generate(), $this->command->getWorkspaceId(), UserId::generate());
        try {
            $handler->handle(CommandMessage::create($competing));
            self::fail('Competing enrollment took the initial slot');
        } catch (InitialHostAlreadyExists) {
            $host = $this->repository->findInitial();
            self::assertNotNull($host);
            self::assertTrue($this->command->getHostId()->equals($host->getId()));
            self::assertTrue($this->command->getWorkspaceId()->equals($host->getWorkspaceId()));
            self::assertEquals($this->clock->now(), $host->getEnrolledAt());
            self::assertSame(1, $host->getRevision());
            self::assertSame([$this->command->getOperatorId()->toString()], $this->connection->fetchFirstColumn(
                'SELECT actor_id FROM host_enrollment_audit WHERE host_id = ?',
                [$host->getId()->toString()]
            ));
        }
    }

    /**
     * Releases the initial claim when required audit fails
     */
    public function testAuditFailureRollsBackEnrollment(): void
    {
        $failure = new RuntimeException('Audit unavailable');
        $audit = $this->createStub(HostEnrollmentAudit::class);
        $audit->method('record')->willThrowException($failure);
        try {
            $this->handler($audit)->handle(CommandMessage::create($this->command));
            self::fail('Enrollment succeeded without audit');
        } catch (RuntimeException $actual) {
            self::assertSame($failure, $actual);
        }
        self::assertNull((new PostgresHostRepository($this->connection))->findInitial());
        $this->handler(new PostgresHostEnrollmentAudit($this->connection))
            ->handle(CommandMessage::create($this->command));
        self::assertNotNull($this->repository->findInitial());
    }

    /**
     * Uses one connection for the record, audit and canonical transaction
     */
    private function handler(HostEnrollmentAudit $audit): EnrollInitialHostHandler
    {
        return new EnrollInitialHostHandler(
            $this->repository,
            $audit,
            new DbalTransactionalUnitOfWork($this->connection),
            $this->clock,
            $this->createStub(EventDispatcher::class)
        );
    }
}
