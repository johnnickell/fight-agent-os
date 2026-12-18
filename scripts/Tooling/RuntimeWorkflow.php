<?php

declare(strict_types=1);

namespace Fight\Tooling;

use Fight\Runtime\Native;
use RuntimeException;

/**
 * Class RuntimeWorkflow
 *
 * Prepares and inspects a selected runtime without choosing project services or storage policy
 */
final class RuntimeWorkflow
{
    /**
     * Initializes admitted storage, configuration and project tools without starting services
     */
    public static function prepare(callable $admit, callable $configure, ?callable $prepareTools = null): void
    {
        $admit();
        $configure();
        if ($prepareTools !== null) {
            $prepareTools();
        }
    }

    /**
     * Initializes missing runtime files without overwriting a complete configuration
     */
    public static function prepareMissing(string $state, string $model, string $output, callable $prepare): void
    {
        Native::require(
            Native::canonical($state) === $state && !is_link($state.'/'.$model) && !is_link($state.'/'.$output),
            'Runtime configuration or output alias refused'
        );
        if (!is_file($state.'/'.$model) || !is_dir($state.'/'.$output)) {
            $prepare();
        }
    }

    /**
     * Reads native resources even when project recovery metadata is held
     *
     * @return array<string,mixed>
     */
    public static function inspect(
        string $root,
        string $checkout,
        string $project,
        string $state,
        callable $recovery
    ): array {
        $resources = [];
        foreach (['containers', 'volumes', 'networks'] as $kind) {
            $resources[$kind] = Native::ids($root, $kind, $project);
        }
        $report = ['checkout' => $checkout, 'project' => $project, 'runtime' => $state, 'resources' => $resources];
        try {
            return $report + ['recovery' => $recovery()];
        } catch (RuntimeException $error) {
            return $report + ['recovery' => null, 'recovery_hold' => $error->getMessage()];
        }
    }
}
