<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\PostgresConnection;
use PHPUnit\Framework\TestCase;

/**
 * Verifies the shared application URL mapping without connecting to a server
 */
final class PostgresConnectionTest extends TestCase
{
    /**
     * Retains URL parameters and the PostgreSQL driver for both accepted spellings
     */
    public function testParsesSupportedPostgresUrls(): void
    {
        foreach (['postgres', 'postgresql'] as $scheme) {
            $connection = PostgresConnection::fromUrl($scheme.'://fixture.test:5433/planning?sslmode=require');
            $parameters = $connection->getParams();
            self::assertSame('pdo_pgsql', $parameters['driver'] ?? null);
            self::assertSame('fixture.test', $parameters['host'] ?? null);
            self::assertSame(5433, $parameters['port'] ?? null);
            self::assertSame('planning', $parameters['dbname'] ?? null);
            self::assertSame('require', $parameters['sslmode'] ?? null);
            self::assertFalse($connection->isConnected());
        }
    }
}
