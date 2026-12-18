<?php

declare(strict_types=1);

use Fight\Tooling\Provider;

try {
    require_once __DIR__.'/tooling.php';
    $description = ['api' => Provider::API, 'capabilities' => Provider::CAPABILITIES, 'php' => PHP_VERSION];
    echo json_encode($description, JSON_THROW_ON_ERROR)."\n";
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
