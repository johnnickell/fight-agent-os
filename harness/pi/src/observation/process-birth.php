<?php

declare(strict_types=1);

namespace Fight\Harness\ProcessBirth;

use Throwable;

require __DIR__.'/process-birth-functions.php';

try {
    if ($argc !== 3) {
        exit(1);
    }
    foreach ([$argv[1], $argv[2]] as $argument) {
        if (!preg_match('/\A[0-9]+\z/', $argument) || (int) $argument < 1 || (int) $argument > 2_147_483_647) {
            exit(1);
        }
    }
    echo json_encode(lineage((int) $argv[1], (int) $argv[2]), JSON_THROW_ON_ERROR), "\n";
} catch (Throwable) {
    exit(1);
}
