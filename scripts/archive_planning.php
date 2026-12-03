<?php

declare(strict_types=1);

use Tooling\Planning\PlanningArchive;

require __DIR__.'/Runtime/Native.php';
require __DIR__.'/PlanningArchive.php';

$usage = "Usage: ./bin/archive-planning {tasks,tickets,epics,wayfinder} IDENTIFIER [IDENTIFIER ...] [--apply]\n";
$positionals = [];
$apply = false;
$options = true;
$finishedIdentifiers = false;
$unknown = [];
foreach (array_slice($argv ?? [], 1) as $argument) {
    if ($options && in_array($argument, ['-h', '--h', '--he', '--hel', '--help'], true)) {
        echo $usage;
        echo "Archive explicitly selected terminal Planning records and repair local Markdown links.\n";
        echo "Use --apply to perform the validated archive move.\n";
        exit(0);
    }
    if ($options && $argument === '--') {
        $options = false;
        continue;
    }
    if ($options && str_starts_with($argument, '-') && $argument !== '-') {
        if (in_array($argument, ['--a', '--ap', '--app', '--appl', '--apply'], true)) {
            $apply = true;
        } else {
            $unknown[] = $argument;
        }
        $finishedIdentifiers = count($positionals) > 1;
        continue;
    }
    if ($finishedIdentifiers) {
        $unknown[] = $argument;
        continue;
    }
    $positionals[] = $argument;
}

$kind = array_shift($positionals);
if ($kind === null || $positionals === [] || $unknown !== []) {
    fwrite(STDERR, $usage);
    if ($unknown !== []) {
        fwrite(STDERR, 'Unrecognized arguments: '.implode(' ', $unknown)."\n");
    }
    exit(2);
}

try {
    exit(new PlanningArchive(dirname(__DIR__))->run($kind, $positionals, $apply));
} catch (InvalidArgumentException $exception) {
    fwrite(STDERR, 'Archive refused: '.$exception->getMessage()."\n");
    exit(2);
} catch (RuntimeException $exception) {
    fwrite(STDERR, 'Archive failed: '.$exception->getMessage()."\n");
    exit(1);
}
