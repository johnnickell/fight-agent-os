<?php

declare(strict_types=1);

namespace Fight\Runtime;

use JsonException;
use RuntimeException;
use stdClass;

/**
 * Class Teardown
 */
final class Teardown
{
    private const EMPTY_MODEL = '{"services":{}}';

    /**
     * Removes only the selected native runtime and reports remaining holds
     */
    public static function down(Installation $installation): int
    {
        $main = $installation->main;
        $checkout = $installation->checkout;
        $project = $installation->project;
        $environment = Installation::environment();
        if (!$installation->isolated) {
            return Native::process([
                ...$installation->compose(),
                '--profile',
                '*',
                'down',
                '--remove-orphans'
            ], $main, $environment)[0];
        }
        $installation->verifyTeardownIdentity();
        if ($installation->registration === null) {
            self::requireAbsent($installation);
            $installation->verifyTeardownIdentity();
            Native::require(!Native::exists($installation->state()), 'Unlocated runtime configuration retained');
            Native::require(!Native::exists($checkout), 'Unregistered original source path retained');
            echo Native::json(['project' => $project, 'complete' => true, 'already_absent' => true])."\n";

            return 0;
        }
        if (!$installation->teardownOnly) {
            $installation->initializeTeardownLocator();
        }
        $state = $installation->state();
        $locator = $state.'/locator.json';
        $cleanup = $state.'/down.json';
        $model = self::EMPTY_MODEL;
        $failures = [];
        if ($installation->teardownOnly) {
            $failures[] = 'Source path/registration mismatch: '.$checkout.'; source, ref and configuration retained';
        }
        try {
            if (!$installation->teardownOnly && !Native::exists($cleanup)) {
                $installation->verifyTeardownIdentity();
                Native::writePrivate($cleanup, self::EMPTY_MODEL, exclusive: true);
            }
            Native::require(!is_link($cleanup) && is_file($cleanup), 'Runtime teardown model alias refused');
            $model = self::validatedModel($cleanup, $project);
        } catch (JsonException) {
            $failures[] = 'Invalid runtime teardown model JSON; saved model retained';
        } catch (RuntimeException $error) {
            $failures[] = $error->getMessage();
        }
        // Refused metadata holds output and source retirement, not the native project sweep.
        $removed = ['containers' => 0, 'volumes' => 0, 'networks' => 0, 'image_tags' => 0, 'builders' => 0];
        $effect = static function (
            array $argv,
            ?string $input = null
        ) use (
            $installation,
            $main,
            $environment,
            &$failures
        ): bool {
            $installation->verifyTeardownIdentity();
            try {
                Native::run(array_values($argv), $main, $environment, input: $input);

                return true;
            } catch (RuntimeException $error) {
                $failures[] = $error->getMessage();

                return false;
            }
        };
        $kinds = ['containers' => null, 'volumes' => 'volume', 'networks' => 'network'];
        $before = [];
        foreach ($kinds as $kind => $noun) {
            $before[$kind] = Native::ids($main, $kind, $project);
        }
        $effect([
            'docker',
            'compose',
            '--project-name',
            $project,
            '--project-directory',
            $main,
            '--env-file',
            '/dev/null',
            '--file',
            '-',
            'down',
            '--volumes',
            '--remove-orphans'
        ], $model);
        $installation->verifyTeardownIdentity();
        if (self::hasBuilder($installation) && $effect(['docker', 'buildx', 'rm', $project])) {
            ++$removed['builders'];
        }
        $cache = 'buildx_buildkit_'.$project.'0_state';
        if (self::hasBuilderCache($installation) && $effect(['docker', 'volume', 'rm', $cache])) {
            ++$removed['volumes'];
        }
        foreach ($kinds as $kind => $noun) {
            foreach (Native::ids($main, $kind, $project) as $id) {
                if ($kind === 'containers') {
                    if ($effect(['docker', 'stop', '--time', '20', $id])) {
                        $effect(['docker', 'rm', '--volumes', $id]);
                    }
                } else {
                    $effect(['docker', $noun, 'rm', $id]);
                }
            }
            $after = Native::ids($main, $kind, $project);
            $removed[$kind] += count(array_diff($before[$kind], $after));
        }
        foreach (self::tags($installation) as $tag) {
            if ($effect(['docker', 'image', 'rm', $tag])) {
                ++$removed['image_tags'];
            }
        }
        try {
            self::requireAbsent($installation);
        } catch (RuntimeException $error) {
            $failures[] = $error->getMessage();
        }
        $installation->verifyTeardownIdentity();
        $output = $state.'/output';
        if ($failures === [] && Native::exists($output)) {
            try {
                SourceProtection::checkHostConsumers($main, $output);
                SourceProtection::checkBindConsumers($main, $output);
                $installation->verifyTeardownIdentity();
                Native::removeDirectory($output);
            } catch (RuntimeException $error) {
                $failures[] = 'Task output retained: '.$error->getMessage();
            }
        }
        $installation->verifyTeardownIdentity();
        echo Native::json([
            'project'  => $project,
            'complete' => $failures === [],
            'removed'  => $removed,
            'failures' => $failures,
            'locator'  => $locator
        ])."\n";

        return $failures === [] ? 0 : 1;
    }

    /**
     * Requires fresh native absence, including stopped containers and reserved builder resources
     */
    public static function requireAbsent(Installation $installation): void
    {
        foreach (['containers', 'volumes', 'networks'] as $kind) {
            $ids = Native::ids($installation->main, $kind, $installation->project);
            Native::require($ids === [], 'Remaining project '.$kind.': '.implode(', ', $ids));
        }
        $tags = self::tags($installation);
        Native::require($tags === [], 'Remaining task image tags: '.implode(', ', $tags));
        Native::require(!self::hasBuilder($installation), 'Remaining project builder');
        Native::require(!self::hasBuilderCache($installation), 'Remaining project builder backing volume');
    }

    /**
     * Lists exact task-prefixed image tags without selecting immutable image IDs
     *
     * @return list<string>
     */
    public static function tags(Installation $installation): array
    {
        $tags = Native::lines(Native::text([
            'docker',
            'image',
            'ls',
            '--format',
            '{{.Repository}}:{{.Tag}}'
        ], $installation->main));
        $matches = array_values(array_unique(array_filter($tags, static fn (string $tag): bool => str_starts_with(
            $tag,
            $installation->project.'-'
        ))));
        sort($matches);

        return $matches;
    }

    /**
     * Checks for the dedicated builder by exact name
     */
    private static function hasBuilder(Installation $installation): bool
    {
        return in_array($installation->project, Native::lines(Native::text(
            ['docker', 'buildx', 'ls', '--format', '{{.Name}}'],
            $installation->main
        )), true);
    }

    /**
     * Checks for the exact reserved builder backing volume
     */
    private static function hasBuilderCache(Installation $installation): bool
    {
        return Native::text([
            'docker', 'volume', 'ls', '-q', '--filter', 'name=^buildx_buildkit_'.$installation->project.'0_state$'
        ], $installation->main) !== '';
    }

    /**
     * Validates the saved teardown model to owned resources only
     */
    private static function validatedModel(string $file, string $project): string
    {
        // The saved model is only metadata. Never give Compose arbitrary services,
        // includes, foreign volume names or networks on a destructive path.
        $data = json_decode(Native::read($file), flags: JSON_THROW_ON_ERROR);
        Native::require(
            $data instanceof stdClass && ($data->services ?? null) instanceof stdClass
            && get_object_vars($data->services) === []
            && array_diff(array_keys(get_object_vars($data)), ['services', 'volumes', 'networks']) === [],
            'Invalid runtime teardown model'
        );
        foreach (['volumes', 'networks'] as $kind) {
            $definitions = $data->{$kind} ?? (object) [];
            Native::require($definitions instanceof stdClass, 'Invalid runtime teardown resource definitions');
            foreach (get_object_vars($definitions) as $key => $definition) {
                Native::require(
                    $definition instanceof stdClass && is_string($definition->name ?? null),
                    'Invalid runtime teardown resource name'
                );
                if (($definition->external ?? false) === true) {
                    $definitions->{$key} = (object) ['name' => $definition->name, 'external' => true];
                } else {
                    Native::require(
                        $definition->name === $project.'_'.$key,
                        'Foreign runtime teardown resource refused'
                    );
                    $definitions->{$key} = (object) ['name' => $definition->name];
                }
            }
        }

        return Native::json($data);
    }
}
