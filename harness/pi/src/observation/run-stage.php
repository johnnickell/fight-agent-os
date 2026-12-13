#!/usr/bin/env php
<?php

declare(strict_types=1);

use function Fight\Harness\Observation\runStage;
use function Fight\Harness\Observation\stageArguments;

require __DIR__.'/stage-observation.php';
require __DIR__.'/PassiveStageObservation.php';
require __DIR__.'/SocketStageObservation.php';
require __DIR__.'/StageProgress.php';
require __DIR__.'/StageChild.php';
require __DIR__.'/stage-monitor-functions.php';

$started = hrtime(true);
$observationStarted = is_int($started) ? intdiv($started, 1_000_000) : 0;
try {
    $stageOptions = stageArguments($argv);
} catch (InvalidArgumentException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(2);
} catch (Throwable) {
    fwrite(STDERR, "Cannot start stage: packaged role vocabulary unavailable\n");
    exit(1);
}
if (
    PHP_VERSION_ID < 80200 || PHP_INT_SIZE < 8
    || !function_exists('pcntl_async_signals') || !function_exists('posix_setsid')
) {
    fwrite(STDERR, "Cannot start stage: 64-bit PHP 8.2+ CLI with pcntl and posix is required\n");
    exit(1);
}
try {
    exit(runStage($stageOptions, $observationStarted));
} catch (Throwable $error) {
    fwrite(STDERR, 'Cannot start stage ('.get_class($error)."); verify PHP CLI, fresh attempt and request.md\n");
    exit(1);
}
