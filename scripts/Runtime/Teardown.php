<?php

declare(strict_types=1);

namespace Fight\Runtime;

use JsonException;
use RuntimeException;
use stdClass;

/**
 * Class Teardown
 *
 * @phpstan-import-type Inventory from Recovery
 * @phpstan-import-type CleanupResult from Recovery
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
        $result = Recovery::cleanup(
            $installation,
            static fn (array $resources, callable $verify, array|false|null $output): array => self::registered(
                $installation,
                $resources,
                $verify,
                $output
            ),
            static fn (array $resources, callable $verify, string $reason): array => self::legacyDocker(
                $installation,
                $resources,
                $verify,
                $reason
            )
        );
        if ($result !== null) {
            echo Native::json($result)."\n";

            return $result['complete'] ? 0 : 1;
        }
        if ($installation->registration === null) {
            self::requireAbsent($installation);
            $installation->verifyTeardownIdentity();
            Native::require(!Native::exists($installation->state()), 'Unlocated runtime configuration retained');
            WorktreeLayout::requireSourceAbsent($checkout);
            echo Native::json(['project' => $project, 'complete' => true, 'already_absent' => true])."\n";

            return 0;
        }
        Native::require(
            $installation->hasLocator(),
            'Legacy resources require the original teardown locator; recover that locator without changing Docker'
        );
        $state = $installation->state();
        if (!$installation->hasLegacyLocator()) {
            self::requireAbsent($installation);
            $installation->verifyTeardownIdentity();
            Native::require(
                WorktreeLayout::directoryIdentity($state.'/output', 'Recovery output') === null,
                'Restore the original recovery record before retiring registered output'
            );
            echo Native::json(['project' => $project, 'complete' => true, 'already_absent' => true])."\n";

            return 0;
        }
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
     * Checks the legacy reserved builder namespace without selecting any resource for removal
     */
    public static function hasReservedBuilder(Installation $installation): bool
    {
        return self::hasBuilder($installation) || self::hasBuilderCache($installation);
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
     * Removes scoped observed Docker objects using the original inventory on each check
     *
     * @phpstan-param Inventory $resources
     * @phpstan-param callable(): Inventory $verify
     * @return array{array<string,int>, list<string>}
     */
    private static function removeObserved(Installation $installation, array $resources, callable $verify): array
    {
        $main = $installation->main;
        $failures = [];
        $removed = ['containers' => 0, 'volumes' => 0, 'networks' => 0, 'image_tags' => 0];
        foreach ($resources as $key => $resource) {
            $installation->verifyTeardownIdentity();
            if (!isset($verify()[$key])) {
                continue;
            }
            $id = $resource['id'];
            $kind = $resource['kind'];
            try {
                if ($kind === 'containers') {
                    Native::run(['docker', 'stop', '--timeout', '20', $id], $main);
                    $verify();
                    Native::run(['docker', 'rm', '--volumes', $id], $main);
                } else {
                    $noun = match ($kind) {
                        'volumes' => 'volume',
                        'networks' => 'network',
                        'image_tags' => 'image'
                    };
                    Native::run(['docker', $noun, 'rm', $id], $main);
                }
                ++$removed[$kind];
            } catch (RuntimeException $error) {
                $failures[] = $error->getMessage();
            }
        }

        return [$removed, $failures];
    }

    /**
     * Removes only independently substantiated legacy Docker objects while recovery is held
     *
     * @phpstan-param Inventory $resources
     * @phpstan-param callable(): Inventory $verify
     * @phpstan-return CleanupResult
     */
    private static function legacyDocker(
        Installation $installation,
        array $resources,
        callable $verify,
        string $reason
    ): array {
        // Without recovery evidence the tag prefix alone cannot substantiate partial fallback removal.
        $owned = array_filter($resources, static fn (array $resource): bool => $resource['kind'] !== 'image_tags');
        [$removed, $failures] = self::removeObserved($installation, $owned, $verify);
        try {
            $verify();
            self::requireAbsent($installation);
        } catch (RuntimeException $error) {
            $failures[] = $error->getMessage();
        }
        $failures[] = 'Output and configuration retained: '.$reason.'; restore the original store and retry down';

        return [
            'project'  => $installation->project,
            'complete' => false,
            'removed'  => $removed,
            'failures' => $failures,
            'recovery' => 'legacy-docker-only'
        ];
    }

    /**
     * Removes the observed objects and independently qualifies output retirement
     *
     * @phpstan-param Inventory $resources
     * @phpstan-param callable(): Inventory $verify
     * @phpstan-param array{int,int}|false|null $originalOutput
     * @phpstan-return CleanupResult
     */
    private static function registered(
        Installation $installation,
        array $resources,
        callable $verify,
        array|false|null $originalOutput
    ): array {
        [$removed, $failures] = self::removeObserved($installation, $resources, $verify);
        $main = $installation->main;
        try {
            self::requireAbsent($installation);
            Native::require(
                !$installation->teardownOnly,
                'Source path/registration mismatch; source and runtime files retained'
            );
            $output = $installation->state().'/output';
            $current = WorktreeLayout::directoryIdentity($output, 'Recovery output');
            if ($failures === [] && $current !== null) {
                Native::require(
                    $current === $originalOutput,
                    'Output identity not established or changed; retain it and recover the original output'
                );
                SourceProtection::checkHostConsumers($main, $output);
                SourceProtection::checkBindConsumers($main, $output);
                $installation->verifyTeardownIdentity();
                Native::require($verify() === [], 'Docker resources reappeared before output retirement');
                Native::require(
                    is_writable(dirname($output)),
                    'Runtime output parent is read-only; restore access and retry'
                );
                Native::require(
                    WorktreeLayout::directoryIdentity($output, 'Recovery output') === $originalOutput,
                    'Output identity changed during cleanup; retain it and recover the original output'
                );
                Native::removeDirectory($output);
            }
            if ($failures === []) {
                Native::require(
                    WorktreeLayout::directoryIdentity($output, 'Recovery output') === null,
                    'Recovery output is still present'
                );
            }
        } catch (RuntimeException $error) {
            $failures[] = $error->getMessage();
        }
        $installation->verifyTeardownIdentity();

        return [
            'project'  => $installation->project,
            'complete' => $failures === [],
            'removed'  => $removed,
            'failures' => $failures,
            'recovery' => $failures === [] ? 'verified' : 'cleanup'
        ];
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
