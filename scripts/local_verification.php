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
$passes = 'planning|php|frontend|browser_smoke|pi_harness';
$usage = sprintf(
    "Usage: ./bin/verify (--base REF | --full) [--exclude=PASS ...] [--force[=%s]]\nPASS for --exclude: %s\n",
    $passes,
    $passes
);
if ($arguments === ['--help'] || $arguments === ['-h']) {
    echo $usage;
    exit(0);
}
$mode = array_shift($arguments);
$base = $mode === '--base' ? array_shift($arguments) : null;
$force = null;
$excluded = [];
try {
    if (
        ($mode !== '--base' && $mode !== '--full')
        || ($mode === '--base' && ($base === null || $base === '' || str_starts_with($base, '-')))
    ) {
        throw new InvalidArgumentException('Choose --base REF or --full');
    }
    foreach ($arguments as $argument) {
        if (preg_match('/\A--exclude=('.$passes.')\z/', $argument, $matches) === 1) {
            $excluded[] = $matches[1];
        } elseif ($force === null && $argument === '--force') {
            $force = 'all';
        } elseif ($force === null && preg_match('/\A--force=('.$passes.')\z/', $argument, $matches) === 1) {
            $force = $matches[1];
        } else {
            throw new InvalidArgumentException('Unknown option or pass, or repeated --force');
        }
    }
    if ($excluded !== [] && ($force === 'all' || in_array($force, $excluded, true))) {
        throw new InvalidArgumentException('Cannot force an excluded pass');
    }
} catch (InvalidArgumentException $error) {
    fwrite(STDERR, $error->getMessage()."\n".$usage);
    exit(2);
}

umask(0077);
try {
    $root = dirname(__DIR__);
    $installation = Installation::resolve($root, implicit: true);
    exit((new LocalVerification($installation))->run($base, $force, $excluded));
} catch (Throwable $error) {
    fwrite(STDERR, 'Local verification incomplete: '.$error->getMessage()."\n");
    exit(1);
}
