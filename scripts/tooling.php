<?php

declare(strict_types=1);

use Fight\Tooling\Provider;

$providerPath = getenv('FIGHT_PHP_TOOLING');
$providerPath = $providerPath === false ? __DIR__.'/Tooling' : $providerPath;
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
