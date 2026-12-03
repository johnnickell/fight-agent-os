<?php

declare(strict_types=1);

namespace App\Adapter\Installation;

use App\Application\Installation\CapabilityReason;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\TableNotFoundException;

/**
 * Class DatabaseCapabilityCheck
 *
 * Compares bounded database facts to the immutable migration inventory without initializing metadata
 */
final readonly class DatabaseCapabilityCheck
{
    /**
     * Reads the server's numeric release, never its build banner
     */
    public function version(Connection $connection): string
    {
        try {
            $number = $connection->fetchOne("SELECT current_setting('server_version_num')");
        } catch (ConnectionException) {
            return CapabilityReason::UNREACHABLE->value;
        }
        if (!is_string($number) || preg_match('/\A[1-9][0-9]{4,6}\z/', $number) !== 1) {
            return CapabilityReason::MALFORMED_RESPONSE->value;
        }
        $version = (int) $number;

        return intdiv($version, 10000).'.'.($version % 10000);
    }

    /**
     * Checks executed migration identities against this release without exposing them
     *
     * @param Connection         $connection
     * @param list<string>|false $files
     */
    public function migrations(Connection $connection, array|false $files): CapabilityReason
    {
        if ($files === false || $files === [] || count($files) > 1024) {
            return CapabilityReason::NOT_CHECKABLE;
        }
        $available = [];
        foreach ($files as $file) {
            $version = basename($file, '.php');
            if (preg_match('/\AVersion[0-9]{14}\z/', $version) !== 1) {
                return CapabilityReason::MALFORMED_RESPONSE;
            }
            $available[] = 'DoctrineMigrations\\'.$version;
        }
        try {
            $executed = $connection->fetchFirstColumn('SELECT version FROM doctrine_migration_versions LIMIT 1025');
        } catch (ConnectionException) {
            return CapabilityReason::UNREACHABLE;
        } catch (TableNotFoundException) {
            return CapabilityReason::MIGRATION_REQUIRED;
        }
        if (array_diff($executed, $available) !== []) {
            return CapabilityReason::MIGRATION_MISMATCH;
        }

        $missing = array_diff($available, $executed);

        return $missing === [] ? CapabilityReason::AVAILABLE : CapabilityReason::MIGRATION_REQUIRED;
    }
}
