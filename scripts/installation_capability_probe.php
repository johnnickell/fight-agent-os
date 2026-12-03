<?php

declare(strict_types=1);

use App\Adapter\Installation\ApprovedRootAccess;
use App\Adapter\Installation\DatabaseCapabilityCheck;
use App\Adapter\Persistence\PostgresConnection;
use App\Application\Installation\CapabilityReason;

require dirname(__DIR__).'/vendor/autoload.php';

try {
    $capability = $argv[1] ?? '';
    if ($capability === 'approved_roots') {
        echo json_encode(new ApprovedRootAccess()->observe(), JSON_THROW_ON_ERROR);
        exit;
    }
    $url = getenv('DATABASE_URL');
    if ($url === false || $url === '') {
        echo CapabilityReason::NOT_CONFIGURED->value;
        exit;
    }
    $connection = PostgresConnection::fromUrl($url);
    $check = new DatabaseCapabilityCheck();
    echo match ($capability) {
        'postgresql' => $check->version($connection),
        'migrations' => $check->migrations(
            $connection,
            glob(dirname(__DIR__).'/database/migrations/Version*.php')
        )->value,
        default => CapabilityReason::UNSUPPORTED->value,
    };
} catch (Throwable) {
    // Never serialize paths, connection URLs, SQL, exceptions or stack traces across the process boundary.
    exit(1);
}
