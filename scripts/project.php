<?php

declare(strict_types=1);

use Fight\Runtime\ProjectEnvironment;
use Fight\Runtime\ProjectRetirement;

require_once __DIR__.'/Runtime/autoload.php';

umask(0077);
$args = array_slice($argv ?? [], 1);
if ($args === ['--help']) {
    echo "Usage: fight-project SLUG {worktree|up|status|logs|stop|down|allocation} {TASK-NNNNN|--main}\n";
    echo "       fight-project --registration CANONICAL-ROOT\n";
    exit(0);
}
try {
    if (count($args) === 2 && $args[0] === '--registration') {
        exit(ProjectEnvironment::registration(dirname(__DIR__), $args[1]));
    }
    if (count($args) === 5 && $args[0] === '--finish-guarded') {
        exit(ProjectRetirement::guarded($args[1], $args[2], $args[3], json_decode(
            $args[4],
            true,
            flags: JSON_THROW_ON_ERROR
        )));
    }
    exit(ProjectEnvironment::run(dirname(__DIR__), $args));
} catch (RuntimeException $error) {
    fwrite(STDERR, 'Project operation incomplete: '.$error->getMessage()."\n");
} catch (Throwable) {
    fwrite(STDERR, "Project operation incomplete: invalid native configuration or result; inspect privately.\n");
}
exit(1);
