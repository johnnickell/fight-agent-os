<?php

declare(strict_types=1);

require_once __DIR__.'/Runtime/autoload.php';
require_once __DIR__.'/LocalNetworkCommand.php';

umask(0077);
$arguments = $argv ?? [];
[, $tool, $action] = array_pad($arguments, 3, '');
$usage = [
    'local-domain' => implode("\n  ", [
        implode(' ', [
            'plan [--primary|--task TASK-NNNNN|--remove] [--mailpit on|off | --tool NAME --tool-state on|off]',
            '[--namespace NAME] [--project-root PATH] [--worktree SELECTOR]'
        ]),
        'plan --app-slug SLUG [--project-root ZONE_OWNER_PATH] [--app-project-root APP_PATH]',
        'ensure [--project-root PATH] [--worktree SELECTOR] [--task TASK-NNNNN]',
        'apply PLAN | status | install'
    ]),
    'local-dns'    => '{plan|apply|check|up|down|status|enrollment}',
    'ingress'      => implode("\n  ", [
        'setup [--front-door independent|herd|external] [--https-port PORT]',
        'up --bind-ports | down | status | remove',
        'certificate --certificate-action ACTION [--consumer-root PATH] [--worktree SELECTOR]',
        'preview --consumer-root PATH [--worktree PATH] [--expect-binding UUID:HOST]',
        'herd-config [--include-worktree PATH] [--consumer-root PATH]'
    ]),
    'https'        => implode("\n  ", [
        '{setup|status|check-ingress|down|remove}',
        '{setup|renew|restore|status|remove} --ingress [--worktree SELECTOR]'
    ])
];
if (array_intersect(['-h', '--help'], array_slice($arguments, 2)) !== [] || $action === '') {
    fwrite($action === '' ? STDERR : STDOUT, 'Usage: ./bin/'.$tool.' '.($usage[$tool] ?? '')."\n");
    exit($action === '' ? 2 : 0);
}
try {
    dispatch($tool, $action, array_slice($arguments, 3));
} catch (RuntimeException $error) {
    fwrite(STDERR, $tool.' operation incomplete: '.$error->getMessage()."\n");
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, $tool." operation incomplete: invalid native configuration or result; inspect privately.\n");
    exit(1);
}
