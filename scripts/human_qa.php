<?php

declare(strict_types=1);

use Fight\HumanQa\Command;

require __DIR__.'/Runtime/autoload.php';
require __DIR__.'/HumanQa/Revision.php';
require __DIR__.'/HumanQa/Scenario.php';
require __DIR__.'/HumanQa/Command.php';

exit(Command::run(dirname(__DIR__), array_slice($argv ?? [], 1)));
