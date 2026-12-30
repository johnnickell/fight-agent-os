<?php

declare(strict_types=1);

namespace Tests\Unit\Persistence;

use App\Adapter\Persistence\Bootstrap\PostgresBootstrapEvidenceRepository;
use App\Adapter\Persistence\Locking\AuthorizationReferenceFences;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEligibility;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEvidence;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Protects permanent evidence and eligibility projection on the fenced connection
 */
final class PostgresBootstrapEvidenceRepositoryTest extends TestCase
{
    /**
     * Treats any permanent closure, pending marker or elevated membership as ineligible
     *
     * @param list<int|false> $facts
     */
    #[DataProvider('eligibility')]
    public function testClassifiesInstallationFacts(
        array $facts,
        BootstrapEligibility $expected,
        bool $verifiedUnbootstrapped = true
    ): void {
        $connection = $this->connection();
        $connection->method('fetchOne')->willReturnOnConsecutiveCalls('read committed', ...$facts);

        $repository = $this->repository($connection, $verifiedUnbootstrapped);
        self::assertSame($expected, $repository->getEligibilityUnderGuard());
    }

    /**
     * Supplies results from the authoritative installation reads
     *
     * @return iterable<string, array{list<int|false>, BootstrapEligibility, 2?: bool}>
     */
    public static function eligibility(): iterable
    {
        yield 'closed' => [[1], BootstrapEligibility::COMMITTED];
        yield 'pending' => [[false, 1], BootstrapEligibility::PENDING];
        yield 'occupied' => [[false, false, 1], BootstrapEligibility::OCCUPIED];
        yield 'verified unbootstrapped' => [[false, false, false], BootstrapEligibility::ELIGIBLE];
        yield 'no verified provenance' => [[false, false, false], BootstrapEligibility::UNKNOWN, false];
    }

    /**
     * Retains original User and delivery identity independently of mutable audit and account state
     */
    public function testWritesPermanentEvidence(): void
    {
        $evidence = new BootstrapEvidence(
            SystemId::generate(),
            UserId::generate(),
            ActivationDeliveryId::generate(),
            new DateTimeImmutable('2026-12-25T09:00:00-06:00')
        );
        $connection = $this->connection();
        $connection->method('fetchOne')->willReturn('read committed');
        $connection->expects(self::once())->method('insert')->with('super_admin_bootstrap', [
            'singleton'              => 'true',
            'system_id'              => $evidence->systemId->toString(),
            'user_id'                => $evidence->userId->toString(),
            'activation_delivery_id' => $evidence->activationDeliveryId->toString(),
            'occurred_at'            => '2026-12-25 15:00:00.000000+00:00'
        ])->willReturn(1);

        $this->repository($connection)->add($evidence);
    }

    /**
     * Reads only the original committed delivery for the retained User
     */
    public function testReadsExactEvidence(): void
    {
        $user = UserId::generate();
        $delivery = ActivationDeliveryId::generate();
        $connection = $this->connection();
        $connection->method('transactional')->willReturnCallback(static fn(\Closure $read): mixed => $read());
        $connection->method('fetchOne')->willReturnCallback(static function (
            string $sql,
            array $arguments = []
        ) use (
            $user,
            $delivery
        ): string {
            if ($sql === 'SHOW transaction_isolation') {
                return 'read committed';
            }
            self::assertSame([$user->toString()], $arguments);

            return $delivery->toString();
        });

        self::assertTrue($delivery->equals($this->repository($connection)->findOriginalDelivery($user)));
    }

    /**
     * Refuses unreadable evidence and distinguishes missing evidence
     */
    #[DataProvider('unverifiedEvidence')]
    public function testUnverifiedEvidence(bool|int $stored): void
    {
        $connection = $this->connection();
        $connection->method('transactional')->willReturnCallback(static fn(\Closure $read): mixed => $read());
        $connection->method('fetchOne')->willReturnOnConsecutiveCalls('read committed', $stored);
        if ($stored !== false) {
            $this->expectException(LogicException::class);
        }

        self::assertNull($this->repository($connection)->findOriginalDelivery(UserId::generate()));
    }

    /**
     * Supplies absent and malformed stored values
     *
     * @return iterable<string, array{false|int}>
     */
    public static function unverifiedEvidence(): iterable
    {
        yield 'missing' => [false];
        yield 'malformed' => [1];
    }

    /**
     * Supplies a fenced connection that records both real guard requests
     */
    private function connection(): Connection&MockObject
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::exactly(2))->method('executeQuery')->willReturn($this->createStub(Result::class));

        return $connection;
    }

    /**
     * Builds the adapter and fences on one connection
     */
    private function repository(
        Connection $connection,
        bool $verifiedUnbootstrapped = false
    ): PostgresBootstrapEvidenceRepository {
        return new PostgresBootstrapEvidenceRepository(
            $connection,
            new AuthorizationReferenceFences($connection),
            RoleId::generate(),
            $verifiedUnbootstrapped
        );
    }
}
