<?php

declare(strict_types=1);

use Fight\Tooling\Provider;

$argv ??= [];
$command = $argv[1] ?? '';
array_splice($argv, 1, 1);
[$script, $capabilities] = match ($command) {
    'runtime'          => ['runtime.php', ['runtime', 'retirement', 'ingress']],
    'ingress'          => ['local-network.php', ['ingress', 'runtime', 'retirement']],
    'planning-check'   => ['planning_portfolio.php', ['planning']],
    'archive-planning' => ['archive_planning.php', ['archive', 'planning']],
    'build'            => ['build.php', ['build', 'build-workflow', 'planning']],
    default            => [null, []]
};
if ($script === null) {
    fwrite(STDERR, "Unknown project tooling command.\n");
    exit(2);
}
try {
    require_once __DIR__.'/tooling.php';
    Provider::require(1, $capabilities);
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
if ($command === 'ingress') {
    array_splice($argv, 1, 0, 'ingress');
}
require __DIR__.'/'.$script;
