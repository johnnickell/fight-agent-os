<?php

declare(strict_types=1);

use Fight\Tooling\PlanningCommand;
use Fight\Tooling\Provider;
use Tooling\Planning\PlanningArchive;

require_once __DIR__.'/tooling.php';
Provider::require(1, ['archive']);
require __DIR__.'/PlanningArchive.php';

exit(PlanningCommand::archive(
    array_slice($argv ?? [], 1),
    new PlanningArchive(dirname(__DIR__))->run(...),
    'Usage: ./bin/archive-planning {tasks,tickets,epics,wayfinder} IDENTIFIER [IDENTIFIER ...] [--apply]'
));
