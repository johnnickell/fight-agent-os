<?php

declare(strict_types=1);

namespace App\Adapter\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

/**
 * Class PostgresConnection
 *
 * Opens DBAL connections with the installation's PostgreSQL URL semantics
 */
final class PostgresConnection
{
    /**
     * Returns a lazy PostgreSQL connection
     */
    public static function fromUrl(string $url): Connection
    {
        return DriverManager::getConnection(new DsnParser([
            'postgres'   => 'pdo_pgsql',
            'postgresql' => 'pdo_pgsql'
        ])->parse($url));
    }
}
