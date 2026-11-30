<?php

declare(strict_types=1);

namespace Tooling\Build;

use Fight\Runtime\Native;

/**
 * Class BrowserSmokeReport
 *
 * Defines the browser owner's summary contract for the selected gate
 */
final class BrowserSmokeReport
{
    public const SCENARIOS = ['fragment', 'reload', 'tabs', 'revocation', 'theme'];

    /**
     * Checks the opaque identifier linking a summary to its owning invocation
     */
    public static function validRunId(string $id): bool
    {
        return preg_match('/\A[0-9a-f]{32}\z/', $id) === 1;
    }

    /**
     * Requires a complete successful report from the prepared route and, for fresh runs, this invocation
     *
     * @param array<mixed> $report
     * @param array<mixed> $envelope
     */
    public static function validate(array $report, array $envelope, ?string $runId): void
    {
        $reportedId = $report['run_id'] ?? null;
        Native::require(
            is_string($reportedId) && self::validRunId($reportedId) && ($runId === null || $reportedId === $runId),
            'The browser report does not identify the owning invocation'
        );
        foreach (['topology', 'origin', 'gateway_sha256', 'ca_sha256'] as $key) {
            $expected = $envelope[$key] ?? null;
            Native::require(
                is_string($expected) && $expected !== '' && ($report[$key] ?? null) === $expected,
                'The browser report does not match the prepared route: '.$key
            );
        }
        Native::require(($report['exit'] ?? null) === 0, 'The browser report does not record success');
        foreach (['source_unchanged', 'scratch_removed', 'mailbox_empty', 'schema_reset'] as $key) {
            Native::require(($report[$key] ?? null) === true, 'The browser report is incomplete: '.$key);
        }
        $scenarios = $report['scenarios'] ?? null;
        Native::require(
            is_array($scenarios) && array_is_list($scenarios) && count($scenarios) === count(self::SCENARIOS),
            'The browser report does not contain all required scenarios'
        );
        foreach (self::SCENARIOS as $index => $name) {
            $result = $scenarios[$index];
            Native::require(
                is_array($result) && ($result['scenario'] ?? null) === $name
                && is_int($result['assertions'] ?? null) && $result['assertions'] > 0,
                'The browser report is missing a successful scenario: '.$name
            );
        }
    }
}
