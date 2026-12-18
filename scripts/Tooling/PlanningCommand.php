<?php

declare(strict_types=1);

namespace Fight\Tooling;

use Fight\Runtime\Native;
use InvalidArgumentException;
use RuntimeException;

/**
 * Class PlanningCommand
 *
 * Runs offline planning validation, explicit refresh and explicitly selected archives
 */
final class PlanningCommand
{
    /**
     * Runs read-only validation unless an explicit refresh was requested
     *
     * @phpstan-param list<string> $arguments
     * @phpstan-param callable(bool):int $validate
     */
    public static function validate(array $arguments, callable $validate, string $usage): int
    {
        if (in_array($arguments, [['--help'], ['-h']], true)) {
            echo $usage."\nValidate planning offline. Use --write to refresh generated views.\n";

            return 0;
        }
        if ($arguments !== [] && $arguments !== ['--write']) {
            fwrite(STDERR, $usage."\n");

            return 2;
        }
        try {
            return $validate($arguments === ['--write']);
        } catch (RuntimeException $error) {
            fwrite(STDERR, "Planning validation failed:\n- ".$error->getMessage()."\n");

            return 1;
        }
    }

    /**
     * Runs a project-qualified archive plan only after explicit apply
     *
     * @phpstan-param array<string,string> $moves
     * @phpstan-param callable():int $before
     * @phpstan-param callable():int $after
     */
    public static function moves(string $root, array $moves, bool $apply, callable $before, callable $after): int
    {
        $qualify = static function (string $source, string $destination) use ($root): void {
            if (Native::exists($destination)) {
                throw new InvalidArgumentException('an archive destination already exists');
            }
            Native::require(
                is_file($source) && realpath($source) === $source && Native::beneath($source, $root)
                && Native::canonical($destination) === $destination && Native::beneath($destination, $root),
                'Archive selection contains an alias or a path outside the selected checkout'
            );
        };
        Native::require(count($moves) === count(array_unique($moves)), 'Archive selection has duplicate destinations');
        foreach ($moves as $source => $destination) {
            $qualify($source, $destination);
        }
        foreach ($moves as $source => $destination) {
            printf(
                "%s: %s -> %s\n",
                $apply ? 'Archive' : 'Would archive',
                substr($source, strlen($root) + 1),
                substr($destination, strlen($root) + 1)
            );
        }
        if (!$apply) {
            echo "Dry run only. Re-run with --apply after reviewing these moves.\n";

            return 0;
        }
        $status = $before();
        if ($status !== 0) {
            return $status;
        }
        foreach ($moves as $source => $destination) {
            $qualify($source, $destination);
            $directory = dirname($destination);
            Native::require(
                is_dir($directory) || @mkdir($directory, 0777, true),
                'Cannot create archive directory'
            );
            $qualify($source, $destination);
            Native::require(@rename($source, $destination), 'Cannot move selected record to archive');
        }

        return $after();
    }

    /**
     * Parses exact archive selections and keeps preview as the default
     *
     * @phpstan-param list<string> $arguments
     * @phpstan-param callable(string,list<string>,bool):int $archive
     */
    public static function archive(array $arguments, callable $archive, string $usage): int
    {
        $positionals = $unknown = [];
        $apply = $finishedIdentifiers = false;
        $options = true;
        foreach ($arguments as $argument) {
            if ($options && in_array($argument, ['-h', '--h', '--he', '--hel', '--help'], true)) {
                echo $usage."\n";
                echo "Archive explicitly selected terminal Planning records and repair local Markdown links.\n";
                echo "Use --apply to perform the validated archive move.\n";

                return 0;
            }
            if ($options && $argument === '--') {
                $options = false;
                continue;
            }
            if ($options && str_starts_with($argument, '-') && $argument !== '-') {
                if (in_array($argument, ['--a', '--ap', '--app', '--appl', '--apply'], true)) {
                    $apply = true;
                } else {
                    $unknown[] = $argument;
                }
                $finishedIdentifiers = count($positionals) > 1;
                continue;
            }
            if ($finishedIdentifiers) {
                $unknown[] = $argument;
                continue;
            }
            $positionals[] = $argument;
        }
        $kind = array_shift($positionals);
        if ($kind === null || $positionals === [] || $unknown !== []) {
            fwrite(STDERR, $usage."\n");
            if ($unknown !== []) {
                fwrite(STDERR, 'Unrecognized arguments: '.implode(' ', $unknown)."\n");
            }

            return 2;
        }
        try {
            return $archive($kind, $positionals, $apply);
        } catch (InvalidArgumentException $error) {
            fwrite(STDERR, 'Archive refused: '.$error->getMessage()."\n");

            return 2;
        } catch (RuntimeException $error) {
            fwrite(STDERR, 'Archive failed: '.$error->getMessage()."\n");

            return 1;
        }
    }
}
