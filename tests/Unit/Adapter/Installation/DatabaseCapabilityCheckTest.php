<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Installation;

use App\Adapter\Installation\DatabaseCapabilityCheck;
use App\Application\Installation\CapabilityReason;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\PDO\Exception as DriverFailure;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Keeps migration status and version failures separate from raw database details
 */
final class DatabaseCapabilityCheckTest extends TestCase
{
    /**
     * Recognizes numbers and rejects an arbitrary banner
     */
    public function testVersionOnlyUsesNumericRelease(): void
    {
        $database = $this->createStub(Connection::class);
        $database->method('fetchOne')->willReturnOnConsecutiveCalls('170012', 'postgresql://invented-marker');
        $check = new DatabaseCapabilityCheck();
        self::assertSame('17.12', $check->version($database));
        self::assertSame('malformed_response', $check->version($database));
    }

    /**
     * Reports missing schema and unreachable database without a raw error
     */
    public function testClassifiesExpectedDatabaseFailures(): void
    {
        $directory = dirname(__DIR__, 4).'/database/migrations';
        $failure = DriverFailure::new(new PDOException('invented-password'));
        $unreachable = new ConnectionException($failure, null);
        $database = $this->createStub(Connection::class);
        $database->method('fetchOne')->willThrowException($unreachable);
        $database->method('fetchFirstColumn')->willThrowException($unreachable);
        $check = new DatabaseCapabilityCheck();
        self::assertSame('unreachable', $check->version($database));
        self::assertSame(CapabilityReason::UNREACHABLE, $check->migrations($database, $directory));
        self::assertSame(CapabilityReason::NOT_CHECKABLE, $check->migrations($database, $directory.'/missing'));
        $missing = $this->createStub(Connection::class);
        $missing->method('fetchFirstColumn')->willThrowException(new TableNotFoundException($failure, null));
        self::assertSame(CapabilityReason::MIGRATION_REQUIRED, $check->migrations($missing, $directory));
    }

    /**
     * Requires a complete matching set of available and recorded versions
     */
    public function testComparesTheMigrationIdentities(): void
    {
        $directory = sys_get_temp_dir().'/installation-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($directory));
        $valid = $directory.'/Version20260101000000.php';
        $invalid = $directory.'/Versionprivate-marker.php';
        touch($valid);
        try {
            $database = $this->createStub(Connection::class);
            $database->method('fetchFirstColumn')->willReturnOnConsecutiveCalls(
                ['DoctrineMigrations\\Version20260101000000'],
                ['invented-marker'],
                []
            );
            $check = new DatabaseCapabilityCheck();
            self::assertSame(CapabilityReason::AVAILABLE, $check->migrations($database, $directory));
            self::assertSame(CapabilityReason::MIGRATION_MISMATCH, $check->migrations($database, $directory));
            self::assertSame(CapabilityReason::MIGRATION_REQUIRED, $check->migrations($database, $directory));
            touch($invalid);
            self::assertSame(CapabilityReason::MALFORMED_RESPONSE, $check->migrations($database, $directory));
        } finally {
            if (is_file($invalid)) {
                unlink($invalid);
            }
            unlink($valid);
            rmdir($directory);
        }
    }
}
