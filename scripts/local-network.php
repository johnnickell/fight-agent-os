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
        'plan --app-slug SLUG [--project-root ZONE_OWNER_PATH] [--app-project-root APP_PATH | --same-checkout]',
        'ensure [--project-root PATH] [--worktree SELECTOR] [--task TASK-NNNNN]',
        'lookup --project-root PATH [--worktree PATH] [--expect-registry UUID]',
        'apply PLAN | initialize | status [--expect-registry UUID] | install',
        'retirement PROOF | with-retirement PROOF registered|removed -- /absolute/guarded-command [ARGS...]'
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
$actionArguments = array_slice($arguments, 3);
$showHelp = static function (int $status = 0) use ($tool, $usage): never {
    fwrite($status === 0 ? STDOUT : STDERR, 'Usage: ./bin/'.$tool.' '.($usage[$tool] ?? '')."\n");
    exit($status);
};
if ($action === '') {
    $showHelp(2);
}
if (
    in_array($action, LOCAL_NETWORK_HELP_FLAGS, true)
    || (count($actionArguments) === 1 && in_array($actionArguments[0], LOCAL_NETWORK_HELP_FLAGS, true))
) {
    $showHelp();
}
try {
    dispatch($tool, $action, $actionArguments, $showHelp);
} catch (RuntimeException $error) {
    fwrite(STDERR, $tool.' operation incomplete: '.$error->getMessage()."\n");
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, $tool." operation incomplete: invalid native configuration or result; inspect privately.\n");
    exit(1);
}
