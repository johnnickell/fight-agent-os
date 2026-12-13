<?php

declare(strict_types=1);

namespace Fight\Harness\SessionFileBirth;

use Throwable;

require __DIR__.'/session-file-birth-functions.php';

// Invoke after require returns so PHP has closed the script descriptor before inspecting fd 3.
return static function (): int {
    try {
        echo json_encode(['birthtimeNs' => birth(3)], JSON_THROW_ON_ERROR), "\n";

        return 0;
    } catch (Throwable) {
        return 1;
    }
};
