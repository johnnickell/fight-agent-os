<?php

declare(strict_types=1);

use Fight\Tooling\VerificationSelection;

$usage = "Usage: php scripts/verification_scope.php --base BASE [--head CANDIDATE] [--check-planning-whitespace]\n";
$arguments = array_slice($argv ?? [], 1);
$whitespace = ($arguments[count($arguments) - 1] ?? null) === '--check-planning-whitespace';
if ($whitespace) {
    array_pop($arguments);
}
if ($arguments === ['--help']) {
    echo $usage;
    exit(0);
}
if (
    !in_array(count($arguments), [2, 4], true) || $arguments[0] !== '--base' || $arguments[1] === ''
    || (count($arguments) === 4 && ($arguments[2] !== '--head' || $arguments[3] === ''))
) {
    fwrite(STDERR, $usage);
    exit(2);
}

require __DIR__.'/PhpSourceInventory.php';
require __DIR__.'/PlanningPortfolio.php';
require __DIR__.'/Tooling/VerificationSelection.php';
require __DIR__.'/VerificationScope.php';

$report = scopeReport($arguments[1], $arguments[3] ?? null);
if (
    $whitespace && $report['planning_only'] && !VerificationSelection::whitespace(
        $report['comparison_base'],
        $report['candidate'],
        pending: !isset($arguments[3])
    )
) {
    fwrite(STDERR, "Planning whitespace: failed\n");
    exit(1);
}

echo json_encode(
    $report,
    JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
)."\n";
