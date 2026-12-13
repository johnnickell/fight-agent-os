<?php

declare(strict_types=1);

use Fight\Harness\Observation\PassiveStageDiscovery;

require __DIR__.'/PassiveStageDiscovery.php';

// One-way monitor input. No execution, cancellation or authority commands.
pcntl_signal(SIGINT, SIG_IGN);
pcntl_signal(SIGTERM, SIG_IGN);
pcntl_signal(SIGPIPE, SIG_IGN);
umask(0077);
try {
    $initial = json_decode((string) fgets(STDIN, 8193), true, 512, JSON_THROW_ON_ERROR);
    stream_set_blocking(STDIN, false);
    (new PassiveStageDiscovery($initial))->run();
} catch (Throwable) {
    @fwrite(STDERR, "Child observation unavailable (adapter-setup-unavailable); stage execution unchanged\n");
}
