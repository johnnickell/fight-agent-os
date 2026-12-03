<?php

declare(strict_types=1);

namespace Fight\Delivery;

use DomainException;
use Fight\Runtime\Native;
use Throwable;

require_once __DIR__.'/Runtime/autoload.php';
require_once __DIR__.'/LandTargetBinding.php';

$usage = 'Usage: bind-land-target --root PATH --policy BRANCH [--pr URL --head BRANCH]';
$arguments = $argv ?? [];
$options = [];
for ($index = 1; $index < count($arguments); $index++) {
    [$option, $value] = array_pad(explode('=', $arguments[$index], 2), 2, null);
    if ($value === null && in_array($option, ['--help', '-h'], true)) {
        fwrite(STDOUT, $usage."\n");
        exit(0);
    }
    if ($value === null) {
        $value = $arguments[++$index] ?? null;
        if ($value !== null && str_starts_with($value, '-')) {
            $value = null;
        }
    }
    if (!in_array($option, ['--root', '--policy', '--pr', '--head'], true) || $value === null) {
        fwrite(STDERR, $usage."\n");
        exit(2);
    }
    $options[$option] = $value;
}
if (!isset($options['--root'], $options['--policy'])) {
    fwrite(STDERR, $usage."\n");
    exit(2);
}

try {
    // Bind the selected checkout and its origin even when the caller has Git overrides.
    foreach (['GIT_DIR', 'GIT_WORK_TREE', 'GIT_COMMON_DIR', 'GIT_CONFIG_COUNT', 'GIT_CONFIG_PARAMETERS'] as $name) {
        putenv($name);
    }
    putenv('GH_PROMPT_DISABLED=1');
    $result = bind($options['--root'], $options['--policy'], $options['--pr'] ?? '', $options['--head'] ?? '');
    ksort($result);
    fwrite(STDOUT, Native::json($result)."\n");
} catch (DomainException $error) {
    fwrite(STDERR, 'Publication target HOLD: '.$error->getMessage()."\n");
    exit(1);
} catch (Throwable) {
    $message = 'UNVERIFIED publication target: unavailable or conflicting repository/default/policy/PR evidence; ';
    $message .= "hold publication and recover the exact identity or explicit policy disposition\n";
    fwrite(STDERR, $message);
    exit(1);
}
