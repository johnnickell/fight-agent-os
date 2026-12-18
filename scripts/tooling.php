<?php

declare(strict_types=1);

use Fight\Tooling\Provider;

$providerPath = getenv('FIGHT_PHP_TOOLING');
if ($providerPath === false) {
    $providerPath = __DIR__.'/Tooling';
} else {
    $guard = proc_open(['sh', __DIR__.'/tooling-store', 'pin', $providerPath], [STDIN, STDOUT, STDERR], $pipes);
    if (!is_resource($guard) || proc_close($guard) !== 0) {
        throw new RuntimeException('Fight PHP tooling unavailable: installed pin could not be qualified.');
    }
    unset($guard, $pipes);
}
$bootstrap = $providerPath.'/bootstrap.php';
if (realpath($providerPath) !== $providerPath || realpath($bootstrap) !== $bootstrap) {
    throw new RuntimeException('Fight PHP tooling unavailable: select an installed, canonical provider directory.');
}
require_once $bootstrap;
if (!class_exists(Provider::class, false)) {
    throw new RuntimeException('Fight PHP tooling unavailable: provider does not expose capability discovery.');
}
Provider::require(1, []);
unset($providerPath, $bootstrap);
