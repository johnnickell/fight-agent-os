<?php

declare(strict_types=1);

namespace Tests\Unit\Persistence;

use App\Adapter\Persistence\PostgresManagedPolicyUnitOfWork;
use Doctrine\DBAL\Connection;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Protects policy apply from starting inventory in a transaction owned by a competing apply
 */
final class PostgresManagedPolicyUnitOfWorkTest extends TestCase
{
    /**
     * Runs the policy operation in the owning transaction only after the fence is acquired
     */
    #[DataProvider('availability')]
    public function testFencesPolicyApply(bool $available): void
    {
        $transactionalUnitOfWork = $this->createMock(TransactionalUnitOfWork::class);
        $transactionalUnitOfWork->expects(self::once())->method('commitTransactional')->willReturnCallback(
            static fn(callable $operation): mixed => $operation()
        );
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn($available);
        $unitOfWork = new PostgresManagedPolicyUnitOfWork($connection, $transactionalUnitOfWork);
        $result = new stdClass();
        if (!$available) {
            $this->expectException(StateConflict::class);
        }
        $outcome = $unitOfWork->commitManagedPolicy(static function () use ($available, $result): object {
            self::assertTrue($available);

            return $result;
        });
        self::assertSame($result, $outcome);
    }

    /**
     * Supplies uncontested and contested installation claims
     *
     * @return iterable<string, array{bool}>
     */
    public static function availability(): iterable
    {
        yield 'available' => [true];
        yield 'contended' => [false];
    }
}
