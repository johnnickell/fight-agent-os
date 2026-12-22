<?php

declare(strict_types=1);

namespace Fight\Tooling;

use RuntimeException;
use UnexpectedValueException;

/**
 * Class VerificationSelection
 *
 * Selects project-owned checks from committed and pending Git changes
 */
final class VerificationSelection
{
    private const array GIT = ['git', '-c', 'core.fsmonitor=false', '--no-optional-locks', '--no-replace-objects'];

    /**
     * Reads Git without refreshing the index, using replacement refs or fetching missing objects
     *
     * @param array $arguments Git arguments
     *
     * @phpstan-param list<string> $arguments
     */
    public static function git(array $arguments): ?string
    {
        $process = proc_open(
            [...self::GIT, ...$arguments],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            array_replace(getenv(), ['GIT_NO_LAZY_FETCH' => '1', 'GIT_ALLOW_PROTOCOL' => ''])
        );
        if (!is_resource($process)) {
            return null;
        }
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        return proc_close($process) === 0 && $output !== false ? $output : null;
    }

    /**
     * Parses NUL-terminated records without interpreting filename bytes
     *
     * @return list<string>|null
     */
    public static function records(?string $output): ?array
    {
        if ($output === null || ($output !== '' && !str_ends_with($output, "\0"))) {
            return null;
        }

        return $output === '' ? [] : explode("\0", substr($output, 0, -1));
    }

    /**
     * Resolves an exact ref or OID without treating it as a Git option
     */
    public static function commit(string $ref): ?string
    {
        if (str_starts_with($ref, 'refs/')) {
            $exactRef = self::git(['show-ref', '--verify', '--hash', '--', $ref]);
            if ($exactRef === null) {
                return null;
            }
            $ref = trim($exactRef);
        } elseif ($ref !== 'HEAD' && preg_match('/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/', $ref) !== 1) {
            $symbolic = self::git(['-c', 'core.warnAmbiguousRefs=true', 'rev-parse', '--verify',
                '--symbolic-full-name', '--end-of-options', $ref]);
            if ($symbolic === null || !str_starts_with($symbolic, 'refs/')) {
                return null;
            }

            return self::commit(trim($symbolic));
        }
        $result = self::git(['rev-parse', '--verify', '--end-of-options', $ref.'^{commit}']);

        return $result === null ? null : trim($result);
    }

    /**
     * Reports the union of owners or all passes when the comparison is unreliable
     *
     * Call from the project root. Null head includes staged, unstaged and untracked paths.
     *
     * @param string        $baseRef     Comparison ref
     * @param string|null   $headRef     Exact candidate, or null to include pending changes
     * @param array         $passes      All project pass keys
     * @param callable      $owners      Path and whether it may no longer be a regular file
     * @param callable      $planning    Recognized planning records and views
     * @param callable|null $localInputs Extra owner inputs absent from the Git inventory
     *
     * @phpstan-param list<string> $passes
     * @phpstan-param callable(string, bool): list<string> $owners
     * @phpstan-param callable(string): bool $planning
     * @phpstan-param (callable(list<string>): list<string>)|null $localInputs
     *
     * @return array<string, mixed>
     */
    public static function report(
        string $baseRef,
        ?string $headRef,
        array $passes,
        callable $owners,
        callable $planning,
        ?callable $localInputs = null
    ): array {
        $baseTip = self::commit($baseRef);
        $head = self::commit($headRef ?? 'HEAD');
        $comparison = $fallback = null;
        $paths = [];
        if ($baseTip === null || $head === null) {
            $fallback = 'The requested base or candidate commit is unavailable.';
        } elseif (self::git(['rev-parse', '--is-shallow-repository']) !== "false\n") {
            $fallback = 'Git history is shallow or could not be verified.';
        } else {
            $mergeBases = explode("\n", trim(self::git(['merge-base', '--all', $baseTip, $head]) ?? ''));
            if ($mergeBases === [''] || count($mergeBases) !== 1) {
                $fallback = 'Git could not establish one comparison base.';
            } else {
                $comparison = $mergeBases[0];
                $committed = self::committedPaths($comparison, $head);
                $working = $headRef === null ? self::workingPaths($localInputs) : [];
                if ($committed === null || $working === null) {
                    $fallback = 'Could not establish the complete changed-path list from Git and local source.';
                } else {
                    $paths = $committed;
                    foreach ($working as $path => $mayDisappear) {
                        $paths[$path] = ($paths[$path] ?? false) || $mayDisappear;
                    }
                    ksort($paths, SORT_STRING);
                }
            }
        }

        $matched = [];
        $planningOnly = $paths !== [];
        foreach ($paths as $key => $mayDisappear) {
            $path = (string) $key;
            $matches = $owners($path, $mayDisappear);
            if ($matches === [] || array_diff($matches, $passes) !== []) {
                $fallback = 'No verification owner is known for '.$path.'.';
                break;
            }
            $planningOnly = $planningOnly && $planning($path) && $matches === ['planning'];
            foreach ($matches as $pass) {
                $matched[$pass][] = $path;
            }
        }

        $decisions = [];
        foreach ($passes as $pass) {
            $inputs = $matched[$pass] ?? [];
            $decisions[$pass] = [
                'selected' => $fallback !== null || $inputs !== [],
                'reason'   => $fallback ?? ($inputs === [] ? 'No owned input changed.' : sprintf(
                    '%d matching path(s); first: %s',
                    count($inputs),
                    $inputs[0]
                ))
            ];
        }

        return [
            'base_ref'        => $baseRef,
            'base_tip'        => $baseTip,
            'comparison_base' => $comparison,
            'candidate'       => $head,
            'scope'           => $headRef === null ? 'working_tree' : 'commit',
            'fallback'        => $fallback,
            'planning_only'   => $fallback === null && $planningOnly,
            'passes'          => $decisions
        ];
    }

    /**
     * Runs Git whitespace checks for the comparison and optionally each pending layer
     */
    public static function whitespace(string $base, string $head, bool $pending): bool
    {
        $diff = ['diff', '--check', '--no-ext-diff', '--no-textconv', '--no-renames', '--no-relative'];
        $checks = [[...$diff, $base, $head, '--']];
        if ($pending) {
            $checks[] = [...$diff, '--cached', $head, '--'];
            $checks[] = [...$diff, '--'];
            $untracked = self::records(self::git(['ls-files', '-z', '--others', '--exclude-standard']));
            if ($untracked === null) {
                return false;
            }
            foreach ($untracked as $path) {
                // An option-looking filename must not become a diff argument.
                $checks[] = [...$diff, '--no-index', '--', '/dev/null', './'.$path];
            }
        }
        foreach ($checks as $args) {
            $process = proc_open([...self::GIT, ...$args], [STDIN, STDERR, STDERR], $pipes);
            if (!is_resource($process)) {
                return false;
            }
            $status = proc_close($process);
            if ($status !== 0 && !($status === 1 && in_array('--no-index', $args, true))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Reads both sides of renames and rejects changes to nonregular entries conservatively
     *
     * @return array<array-key, bool>|null
     */
    private static function committedPaths(string $base, string $head): ?array
    {
        $records = self::records(self::git(['diff', '--raw', '-z', '--no-renames', '--no-relative',
            '--no-ext-diff', '--no-textconv', '--ignore-submodules=none', $base, $head, '--']));
        if ($records === null || count($records) % 2 !== 0) {
            return null;
        }
        $paths = [];
        foreach (array_chunk($records, 2) as [$header, $path]) {
            if (
                $path === '' || preg_match(
                    '/\A:(?:000000|100644|100755) (?:000000|100644|100755) [0-9a-f]+ [0-9a-f]+ ([ADM])\z/',
                    $header,
                    $fields
                ) !== 1
            ) {
                return null;
            }
            $paths[$path] = $fields[1] === 'D';
        }

        return $paths;
    }

    /**
     * Reads pending changes and optional ignored owner inputs without counting dependency or build output trees
     *
     * @param (callable(list<string>): list<string>)|null $localInputs Extra owner inputs
     *
     * @return array<array-key, bool>|null
     */
    private static function workingPaths(?callable $localInputs): ?array
    {
        $index = self::records(self::git(['ls-files', '--stage', '-v', '-z', '--full-name', ':/']));
        if ($index === null) {
            return null;
        }
        $modes = [];
        foreach ($index as $entry) {
            // Sparse and assume-unchanged entries can conceal local changes from status.
            if (preg_match('/\AH ([0-7]{6}) [0-9a-f]+ 0\t(.+)\z/s', $entry, $fields) !== 1) {
                return null;
            }
            $modes[$fields[2]] = $fields[1];
        }

        $status = self::records(self::git(['status', '--porcelain=v1', '-z', '--no-renames',
            '--untracked-files=all', '--ignore-submodules=none']));
        if ($status === null) {
            return null;
        }
        $paths = [];
        foreach ($status as $entry) {
            $code = substr($entry, 0, 2);
            $path = substr($entry, 3);
            if (
                $path === '' || $entry[2] !== ' ' || strpbrk($code, 'URCT') !== false
                || in_array($code, ['AA', 'DD'], true) || is_link($path)
                || (file_exists($path) && !is_file($path))
                || !in_array($modes[$path] ?? '100644', ['100644', '100755'], true)
            ) {
                return null;
            }
            $paths[$path] = ($paths[$path] ?? false) || str_contains($code, 'D');
        }
        if ($localInputs !== null) {
            $visible = self::records(self::git(['ls-files', '-z', '--cached', '--others', '--exclude-standard']));
            if ($visible === null) {
                return null;
            }
            try {
                foreach ($localInputs($visible) as $path) {
                    if (!is_file($path) || is_link($path)) {
                        return null;
                    }
                    $paths[$path] = $paths[$path] ?? false;
                }
            } catch (RuntimeException | UnexpectedValueException) {
                return null;
            }
        }

        return $paths;
    }
}
