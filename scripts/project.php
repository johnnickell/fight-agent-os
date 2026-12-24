<?php

declare(strict_types=1);

use Fight\Runtime\ProjectEnvironment;

require_once __DIR__.'/Runtime/autoload.php';

umask(0077);
$args = array_slice($argv ?? [], 1);
if ($args === ['--help']) {
    echo "Usage: fight-project SLUG {worktree|up|status|logs|stop|down|allocation|output} {TASK-NNNNN|--main}\n";
    echo "       fight-project SLUG exec {TASK-NNNNN|--main} SERVICE COMMAND [ARG ...]\n";
    echo "       fight-project SLUG down TASK-NNNNN --runtime-only\n";
    echo "       fight-project --registration CANONICAL-ROOT\n";
    echo "       fight-project --ingress-fixture new SUPPLIER-CHECKOUT\n";
    echo "       fight-project --ingress-fixture FIXTURE-ID {attach|project|local-domain|ingress|curl|retire} ...\n";
    exit(0);
}
try {
    if (count($args) === 2 && $args[0] === '--registration') {
        exit(ProjectEnvironment::registration(dirname(__DIR__), $args[1]));
    }
    exit(ProjectEnvironment::run(dirname(__DIR__), $args));
} catch (RuntimeException $error) {
    fwrite(STDERR, 'Project operation incomplete: '.$error->getMessage()."\n");
} catch (Throwable) {
    fwrite(STDERR, "Project operation incomplete: invalid native configuration or result; inspect privately.\n");
}
exit(1);
