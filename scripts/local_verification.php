<?php

declare(strict_types=1);

use Fight\Runtime\Installation;
use Tooling\Build\LocalVerification;

require_once __DIR__.'/Runtime/autoload.php';
require_once __DIR__.'/BuildCache.php';
require_once __DIR__.'/PlanningPortfolio.php';
require_once __DIR__.'/PhpSourceInventory.php';
require_once __DIR__.'/VerificationScope.php';
require_once __DIR__.'/LocalVerification.php';

// Internal entry point: bin/verify passes normalized base, force and exclusion names.
$arguments = array_slice($argv ?? [], 1);
if (count($arguments) < 2 || str_starts_with($arguments[0], '-')) {
    fwrite(STDERR, "Use ./bin/verify to run local verification.\n");
    exit(2);
}
$base = array_shift($arguments);
$force = array_shift($arguments);

umask(0077);
try {
    $root = dirname(__DIR__);
    $installation = Installation::resolve($root, implicit: true);
    exit((new LocalVerification($installation))->run(
        $base === '' ? null : $base,
        $force === '' ? null : $force,
        $arguments
    ));
} catch (Throwable $error) {
    fwrite(STDERR, 'Local verification incomplete: '.$error->getMessage()."\n");
    exit(1);
}
