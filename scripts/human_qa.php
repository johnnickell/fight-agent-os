<?php

declare(strict_types=1);

require __DIR__.'/Runtime/autoload.php';
require __DIR__.'/HumanQa/Revision.php';
require __DIR__.'/HumanQa/Scenario.php';
require __DIR__.'/HumanQa/Command.php';

exit(Fight\HumanQa\Command::run(dirname(__DIR__), array_slice($argv ?? [], 1)));
