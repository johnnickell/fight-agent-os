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

$arguments = array_slice($argv ?? [], 1);
$usage = "Usage: ./bin/verify (--base REF | --full) [--force[=planning|php|frontend|pi_harness]]\n";
if ($arguments === ['--help'] || $arguments === ['-h']) {
    echo $usage;
    exit(0);
}
$mode = array_shift($arguments);
$base = $mode === '--base' ? array_shift($arguments) : null;
$force = match ($arguments) {
    [] => null,
    ['--force'] => 'all',
    ['--force=planning'] => 'planning',
    ['--force=php'] => 'php',
    ['--force=frontend'] => 'frontend',
    ['--force=pi_harness'] => 'pi_harness',
    default => false
};
if (
    ($mode !== '--base' && $mode !== '--full')
    || ($mode === '--base' && ($base === null || $base === '' || str_starts_with($base, '-')))
    || $force === false
) {
    fwrite(STDERR, $usage);
    exit(2);
}

umask(0077);
try {
    $root = dirname(__DIR__);
    $installation = Installation::resolve($root, implicit: true);
    exit((new LocalVerification($installation))->run($base, $force));
} catch (Throwable $error) {
    fwrite(STDERR, 'Local verification incomplete: '.$error->getMessage()."\n");
    exit(1);
}
