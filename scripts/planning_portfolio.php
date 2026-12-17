<?php

declare(strict_types=1);

use Fight\Tooling\PlanningCommand;
use Fight\Tooling\Provider;
use Tooling\Planning\PlanningPortfolio;

require_once __DIR__.'/tooling.php';
Provider::require(1, ['planning']);
require __DIR__.'/PlanningPortfolio.php';

$arguments = array_slice($argv ?? [], 1);
if ($arguments === ['--identity']) {
    $digest = hash_file('sha256', PHP_BINARY);
    if ($digest === false) {
        exit(1);
    }
    printf(
        "host %s %s %s tooling-api=%d tooling=%s\n",
        PHP_VERSION,
        PHP_BINARY,
        $digest,
        Provider::API,
        Provider::fingerprint()
    );
    exit(0);
}
if ($arguments === ['--ready']) {
    $arguments = ['--help'];
}
exit(PlanningCommand::validate(
    $arguments,
    new PlanningPortfolio(dirname(__DIR__))->run(...),
    'Usage: ./bin/planning-check [--setup | --write]'
));
