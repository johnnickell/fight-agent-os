<?php

declare(strict_types=1);

namespace Fight\Runtime;

use Fight\Tooling\RetirementStatus;
use Throwable;

/**
 * Class WorktreeRemoval
 */
final class WorktreeRemoval
{
    private const DOWN_HOOK = '{{ primary_worktree_path }}/bin/down --worktree {{ worktree_path }}';

    /**
     * Qualifies the live publication before delivered source retirement
     */
    public static function finish(
        string $root,
        Installation $installation,
        string $outcome,
        string $oid,
        string $pullRequestUrl,
        bool $runtimeAlreadyDown = false
    ): int {
        $check = self::delivery($outcome, $oid, $pullRequestUrl);

        return self::remove($root, $installation, $oid, $check, runtimeAlreadyDown: $runtimeAlreadyDown);
    }

    /**
     * Qualifies the same delivered revision before retiring a binding or source
     *
     * @return callable(string,string,?string):void
     */
    public static function delivery(string $outcome, string $oid, string $pullRequestUrl): callable
    {
        return static function (
            string $main,
            string $checkout,
            ?string $ref
        ) use (
            $outcome,
            $oid,
            $pullRequestUrl
        ): void {
            $surviving = realpath($outcome);
            Native::require(
                $surviving !== false && is_file($surviving) && !Native::beneath($surviving, $checkout),
                'Record final outcome outside disposable source before Git removal'
            );
            Native::require($ref !== null, 'Delivered branch removal requires an exact published ref');
            self::publication($main, $oid, $ref, $pullRequestUrl);
        };
    }

    /**
     * Removes Docker before qualifying non-force Worktrunk source removal
     *
     * @phpstan-param (callable(string,string,string): void)|null $delivery
     * @phpstan-param (callable(callable(): void): void)|null $prepareQaSource
     */
    public static function remove(
        string $root,
        Installation $installation,
        string $oid,
        ?callable $delivery = null,
        ?callable $prepareQaSource = null,
        bool $runtimeFreeFixture = false,
        bool $runtimeAlreadyDown = false
    ): int {
        try {
            return self::removeSelected(
                $root,
                $installation,
                $oid,
                $delivery,
                $prepareQaSource,
                $runtimeFreeFixture,
                $runtimeAlreadyDown
            );
        } catch (Throwable $error) {
            if ($installation->isolated && $root === $installation->main) {
                $status = RetirementStatus::observe([
                        'docker'      => static function () use ($installation): string {
                            $installation->verifyTeardownIdentity();
                            Teardown::requireAbsent($installation);

                            return 'verified_absent';
                        },
                        'source'      => static function () use ($installation): string {
                            clearstatcache(true);
                            if (Native::exists($installation->checkout)) {
                                return 'present';
                            }
                            WorktreeLayout::requireSourceAbsent($installation->checkout);

                            return 'verified_absent';
                        },
                        'git'         => static function () use ($installation): string {
                            foreach (Native::registrations($installation->main) as $entry) {
                                if ($entry['path'] === $installation->checkout) {
                                    return 'registered';
                                }
                            }

                            return 'registration_absent_ref_unverified';
                        },
                        'saved_state' => static fn (): string => WorktreeLayout::directoryIdentity(
                            $installation->state(),
                            'Runtime configuration'
                        ) === null ? 'locator_directory_absent' : 'locator_directory_present'
                ]);
                echo Native::json(['project' => $installation->project, 'eligible_closeout' => false] + $status)."\n";
            }
            throw $error;
        }
    }

    /**
     * Applies the selected delivery, QA or fixture policy and verifies the native outcome
     *
     * @phpstan-param (callable(string,string,string): void)|null $delivery
     * @phpstan-param (callable(callable(): void): void)|null $prepareQaSource
     */
    private static function removeSelected(
        string $root,
        Installation $installation,
        string $oid,
        ?callable $delivery,
        ?callable $prepareQaSource,
        bool $runtimeFreeFixture,
        bool $runtimeAlreadyDown
    ): int {
        $qaRevision = $prepareQaSource !== null;
        $main = $installation->main;
        $checkout = $installation->checkout;
        $project = $installation->project;
        $entry = $installation->registration;
        Native::require($root === $main, 'Run source removal from canonical safe checkout');
        Native::require(
            !$runtimeFreeFixture || ($delivery === null && !$qaRevision),
            'Runtime-free fixture mode cannot replace delivery or QA runtime teardown'
        );
        $teardown = static function () use ($installation, $runtimeFreeFixture, $runtimeAlreadyDown): void {
            if ($runtimeFreeFixture) {
                self::proveRuntimeFree($installation);
            } elseif ($runtimeAlreadyDown) {
                $installation->verifyTeardownIdentity();
                Teardown::requireAbsent($installation);
            } else {
                Native::require(Teardown::down($installation) === 0, 'Docker teardown incomplete; source retained');
            }
        };
        clearstatcache(true);
        $originalSource = @lstat($checkout);
        $teardown();
        if ($entry === null) {
            Native::require(
                !Native::exists($installation->state()),
                'Unlocated generated configuration remains; inspect exact state, never infer retirement'
            );
            Native::require(
                !in_array($checkout, array_column(
                    Native::registrations($main),
                    'path'
                ), true),
                'No locator; original source path/registration must remain absent'
            );
            if (!$runtimeFreeFixture) {
                $installation->verifyTeardownIdentity();
            }
            WorktreeLayout::requireSourceAbsent($checkout);
            self::report($project, 'not_observed', ['already_absent' => true]);

            return 0;
        }
        $workingDirectory = getcwd();
        Native::require(
            $workingDirectory !== false && $checkout !== $main && $checkout !== realpath($workingDirectory),
            'Main/current checkout is never disposable; runtime qualification completed'
        );
        $present = in_array($checkout, array_column(Native::registrations($main), 'path'), true);
        Native::require(
            $present === is_array($originalSource) && $present === Native::exists($checkout) && !is_link($checkout),
            'Source path/registration changed or does not match; inspect partial effects'
        );
        if (!$runtimeFreeFixture && $present) {
            $installation->initializeTeardownLocator();
        }
        $locatorDigest = $runtimeFreeFixture ? null : $installation->verifyTeardownIdentity();
        Native::require($runtimeFreeFixture || $locatorDigest !== null, 'Missing original teardown locator');
        $mode = $delivery !== null ? 'delivery' : ($qaRevision ? 'qa' : 'fixture');
        $branch = $entry['branch'];
        $finishDigest = null;
        if (!$present) {
            WorktreeLayout::requireSourceAbsent($checkout);
        }
        if ($locatorDigest !== null && (!$present || $qaRevision)) {
            $branch = self::finishBranch(
                $installation,
                $mode,
                $oid,
                $qaRevision ? $branch : null,
                $locatorDigest,
                $finishDigest
            );
        }
        $retireDependencies = $delivery !== null && !$qaRevision && !$runtimeFreeFixture
            && str_starts_with($branch, 'feature/');
        Native::require(!$runtimeFreeFixture || !str_starts_with(
            $branch,
            'qa/'
        ), 'Runtime-free fixture mode cannot remove a QA-purpose ref');
        Native::require(!$qaRevision || ($delivery === null && preg_match('~^qa/task-\d{5}/'.preg_quote(
            $oid,
            '~'
        ).'$~D', $branch) === 1
            && preg_match('/^[a-f0-9]{40}$/D', $oid) === 1), 'Exact QA-purpose ref/revision required');
        $ref = $branch === '' ? null : 'refs/heads/'.$branch;
        Native::require(
            $delivery === null || $ref !== null,
            'Delivered branch removal requires an exact published ref'
        );
        $refOid = static function () use ($main, $ref): string {
            if ($ref === null) {
                return '';
            }
            foreach (
                Native::lines(Native::text([
                'git',
                'for-each-ref',
                '--format=%(refname) %(objectname)',
                $ref
                ], $main)) as $line
            ) {
                [$name, $actual] = explode(' ', $line, 2);
                if ($name === $ref) {
                    return $actual;
                }
            }

            return '';
        };
        $verifyIdentity = static function () use ($installation, $runtimeFreeFixture): void {
            if (!$runtimeFreeFixture) {
                $installation->verifyTeardownIdentity();
            }
        };
        $verifyFinishProof = static function () use ($installation, $qaRevision, &$finishDigest): void {
            if ($finishDigest !== null || $qaRevision) {
                $bytes = self::finishProof($installation);
                Native::require(
                    ($bytes === null ? null : hash('sha256', $bytes)) === $finishDigest,
                    'Exact finish proof changed; cleanup retained'
                );
            }
        };
        $complete = static function (string $result) use (
            $installation,
            $refOid,
            $teardown,
            $runtimeFreeFixture,
            $verifyIdentity,
            $verifyFinishProof,
            $branch,
            $ref,
            $oid
        ): int {
            $postconditions = static function () use ($installation, $branch, $refOid, $result, $oid): void {
                $entries = Native::registrations($installation->main);
                WorktreeLayout::requireSourceAbsent($installation->checkout);
                foreach ($entries as $entry) {
                    Native::require(
                        $entry['path'] !== $installation->checkout && ($branch === '' || $entry['branch'] !== $branch),
                        'Worktrunk retained a registered owner; inspect actual outcome, never force'
                    );
                }
                Native::require(
                    $refOid() === ($result === 'retained_unmerged' ? $oid : ''),
                    'Worktrunk ref postcondition changed; source/config closeout incomplete'
                );
            };
            $postconditions();
            if ($runtimeFreeFixture) {
                $teardown();
            } else {
                $state = $installation->state();
                $identity = WorktreeLayout::directoryIdentity($state, 'Runtime configuration');
                Teardown::requireAbsent($installation);
                $verifyIdentity();
                $verifyFinishProof();
                SourceProtection::checkRoots(
                    $installation->main,
                    'finish',
                    ['generated settings' => $state],
                    static fn () => Teardown::requireAbsent($installation)
                );
                Native::require(
                    $identity !== null
                    && WorktreeLayout::directoryIdentity($state, 'Runtime configuration') === $identity,
                    'Runtime configuration changed before removal'
                );
                $postconditions();
                $verifyIdentity();
                $verifyFinishProof();
                Native::removeDirectory($state);
            }
            Native::require(!Native::exists($installation->state()), 'Runtime configuration survived or reappeared');
            self::report($installation->project, $result, [
                'ref'          => $ref,
                'retained_oid' => $result === 'retained_unmerged' ? $oid : null
            ]);

            return 0;
        };
        $refAbsent = !$present && $refOid() === '';
        $sourceState = static function (bool $checkIgnored = true) use (
            $main,
            $checkout,
            $entry,
            $installation,
            $originalSource,
            $present,
            $refOid,
            $ref,
            $refAbsent,
            $branch,
            $oid,
            $delivery,
            $qaRevision,
            $verifyIdentity,
            $verifyFinishProof
        ): void {
            $entries = Native::registrations($main);
            $current = null;
            foreach ($entries as $candidate) {
                if ($candidate['path'] === $checkout) {
                    $current = $candidate;
                } elseif ($qaRevision && $present) {
                    Native::require(
                        $candidate['branch'] !== $branch,
                        'QA ref is checked out at a different registered path; cache and source retained'
                    );
                }
            }
            if ($present) {
                clearstatcache(true);
                $identity = @lstat($checkout);
                Native::require(
                    $current !== null && $current['branch'] === $entry['branch'] && !is_link($checkout)
                    && is_array($originalSource) && is_array($identity)
                    && $originalSource['dev'] === $identity['dev'] && $originalSource['ino'] === $identity['ino'],
                    'Source identity or registration changed before removal'
                );
                $installation->verifyLinkedCheckout();
                Native::require(Native::text([
                    'git',
                    'rev-parse',
                    'HEAD'
                ], $checkout) === $oid, 'Source OID changed; unique work retained');
                Native::require(Native::text([
                    'git',
                    'status',
                    '--porcelain',
                    '--untracked-files=all'
                ], $checkout) === '', 'Dirty/unique source retained');
                if ($delivery === null && $checkIgnored) {
                    $ignored = Native::ignoredFiles($checkout);
                    Native::require(
                        $ignored === [],
                        'Ignored/private output remains; first path: '.Native::json(
                            $ignored[0] ?? '',
                            JSON_INVALID_UTF8_SUBSTITUTE
                        )
                    );
                }
            } else {
                Native::require($current === null, 'Absent source registration changed before removal');
                WorktreeLayout::requireSourceAbsent($checkout);
                Native::require(!in_array($branch, array_column(
                    $entries,
                    'branch'
                ), true), 'Surviving ref is checked out in a registered worktree; source/ref retained');
            }
            if ($ref !== null) {
                Native::require(
                    $refOid() === ($refAbsent ? '' : $oid),
                    'Exact source ref/OID changed; unique work retained'
                );
            }
            if ($delivery === null && !$qaRevision) {
                Native::require(preg_match('/^[a-f0-9]{40}$/D', $oid) === 1, 'Exact fixture OID required');
                Native::run(['git', 'merge-base', '--is-ancestor', $oid, 'HEAD'], $main);
            }
            $verifyIdentity();
            $verifyFinishProof();
        };
        if ($prepareQaSource !== null) {
            if ($present) {
                $recheckSource = static fn () => $sourceState(checkIgnored: false);
                $recheckSource();
                $prepareQaSource($recheckSource);
            }
            $cache = $installation->cache();
            if (Native::exists($cache)) {
                $identity = WorktreeLayout::directoryIdentity($cache, 'QA cache');
                SourceProtection::checkRoots(
                    $main,
                    'finish',
                    ['QA cache' => $cache],
                    static fn () => Teardown::requireAbsent($installation)
                );
                $sourceState();
                Native::require(
                    $identity !== null && WorktreeLayout::directoryIdentity($cache, 'QA cache') === $identity,
                    'QA cache changed before removal'
                );
                Native::removeDirectory($cache);
            }
        }
        if ($refAbsent) {
            return $complete('already_absent');
        }
        $sourceState();
        if ($delivery !== null) {
            $delivery($main, $checkout, $ref);
        }
        $help = Native::text(['wt', 'remove', '--help'], $main);
        $options = ['--yes', '--foreground', '--format'];
        if ($runtimeAlreadyDown) {
            $options[] = '--no-hooks';
        }
        foreach ($options as $option) {
            Native::require(str_contains(
                $help,
                $option
            ), 'Installed Worktrunk lacks qualified noninteractive removal support');
        }
        if ($retireDependencies && $present) {
            self::hooks($main, $checkout, false);
            $sourceState();
            DependencyRetirement::retire($installation, static fn () => $sourceState());
            $sourceState();
        }
        $targets = $present ? SourceProtection::check($installation, !$runtimeFreeFixture) : [];
        $sourceState();
        self::hooks($main, $present ? $checkout : $main, $runtimeFreeFixture);
        if ($delivery !== null) {
            $delivery($main, $checkout, $ref);
        }
        $sourceState();
        $target = $present ? $checkout : $branch;
        Native::require($target !== '', 'No exact native removal target');
        if ($runtimeFreeFixture) {
            $teardown();
        } else {
            Teardown::requireAbsent($installation);
        }
        $sourceState();
        if ($present && !$runtimeFreeFixture) {
            $proof = Native::json([
                'locator' => $locatorDigest,
                'mode'    => $mode,
                'oid'     => $oid,
                'branch'  => $branch
            ])."\n";
            $savedProof = self::finishProof($installation);
            if ($savedProof === null) {
                Native::writePrivate($installation->state().'/finish.json', $proof, exclusive: true);
            } else {
                Native::require($savedProof === $proof, 'Exact finish proof changed; retain source and saved settings');
            }
            $finishDigest = hash('sha256', $proof);
            $verifyIdentity();
        }
        $verifyAbsent = $runtimeFreeFixture ? null : static fn () => Teardown::requireAbsent($installation);
        if ($targets !== []) {
            SourceProtection::checkRoots($main, 'finish', ['source' => $checkout], $verifyAbsent);
            $sourceState();
            SourceProtection::release($installation, $targets);
        }
        if ($present) {
            SourceProtection::checkRoots($main, 'finish', ['source' => $checkout], $verifyAbsent);
        } elseif ($verifyAbsent !== null) {
            $verifyAbsent();
        }
        $sourceState();
        [
            $exit,
            $stdout
        ] = Native::process([
            'wt',
            'remove',
            ...($delivery === null ? [] : ['--force-delete']),
            // The hook inventory was qualified above; do not call a second executor after managed down.
            ...($runtimeAlreadyDown ? ['--no-hooks'] : []),
            '--foreground',
            '--format=json',
            '--yes',
            '--',
            $target
        ], $main, capture: true, input: '', timeout: 120);
        Native::require($exit === 0, 'Worktrunk removal failed; inspect partial effects without force');
        $results = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
        Native::require(
            str_starts_with(
                ltrim($stdout),
                '['
            ) && is_array($results) && array_is_list($results) && count($results) === 1 && is_array($results[0]),
            'Unknown Worktrunk removal result; inspect partial effects'
        );
        $actual = $results[0];
        Native::require(
            ($actual['kind'] ?? null) === ($present ? 'worktree' : 'branch_only')
            && ($actual['branch'] ?? null) === $branch
            && array_key_exists('branch_checked_out_at', $actual) && $actual['branch_checked_out_at'] === null
            && ($present ? ($actual['path'] ?? null) === $checkout : array_key_exists('detached_worktree', $actual)
                && $actual['detached_worktree'] === null && is_bool($actual['pruned'] ?? null))
            && in_array(
                $actual['branch_outcome'] ?? null,
                $delivery === null ? ['deleted', 'retained_unmerged'] : ['deleted'],
                true
            ),
            'Unqualified Worktrunk removal outcome; inspect actual source/ref/registration, never force'
        );

        return $complete($actual['branch_outcome']);
    }

    /**
     * Resolves the qualified finish branch without using the preparation ref as proof
     */
    private static function finishBranch(
        Installation $installation,
        string $mode,
        string $oid,
        ?string $qa,
        string $locatorDigest,
        ?string &$finishDigest
    ): string {
        $bytes = self::finishProof($installation);
        if ($bytes === null) {
            // Older QA sessions have an exact fixed-purpose ref in the validated locator.
            Native::require($qa !== null, 'Exact finish ref is unproven; retain local ref and configuration');

            return $qa;
        }
        $finishDigest = hash('sha256', $bytes);
        $proof = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
        $path = $installation->state().'/finish.json';
        Native::require(
            is_string($proof['branch'] ?? null) && ($qa === null || $proof['branch'] === $qa)
            && ($proof['mode'] ?? null) === $mode && ($proof['oid'] ?? null) === $oid
            && ($proof['locator'] ?? null) === $locatorDigest,
            'Exact finish proof does not match this request; retain local ref and configuration: '.$path
        );
        if ($proof['branch'] !== '') {
            Native::run(['git', 'check-ref-format', 'refs/heads/'.$proof['branch']], $installation->main);
        }

        return $proof['branch'];
    }

    /**
     * Reads the exact proof bytes or verifies that the proof is absent
     */
    private static function finishProof(Installation $installation): ?string
    {
        $path = $installation->state().'/finish.json';
        if (!Native::exists($path) && !posix_access($path) && posix_get_last_error() === 2) {
            return null;
        }
        Native::require(
            !is_link($path) && is_file($path) && Native::canonical($path) === $path,
            'Exact finish ref is unproven; retain local ref and configuration: '.$path
        );

        return Native::read($path);
    }

    /**
     * Reports separately verified retirement effects
     *
     * @phpstan-param array<string,mixed> $extra
     */
    private static function report(string $project, string $result, array $extra): void
    {
        echo Native::json([
            'project'             => $project,
            'eligible_closeout'   => true,
            'docker'              => 'verified_absent',
            'source'              => 'verified_absent',
            'git'                 => $result,
            'saved_state'         => 'verified_absent',
            'source_absent'       => true,
            'registration_absent' => true,
            'runtime_absent'      => true,
            'config_absent'       => true,
            'branch_outcome'      => $result
        ] + $extra)."\n";
    }

    /**
     * Qualifies the complete effective removal hooks in both contexts
     */
    private static function hooks(string $main, string $checkout, bool $runtimeFreeFixture): void
    {
        foreach (array_unique([$main, $checkout]) as $directory) {
            foreach (['pre-remove', 'post-remove'] as $phase) {
                $output = Native::text(['wt', 'hook', 'show', $phase, '--format=json'], $directory);
                $hooks = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
                Native::require(str_starts_with(
                    $output,
                    '['
                ) && is_array($hooks) && array_is_list($hooks), 'Worktrunk hook inventory unavailable');
                foreach ($hooks as $hook) {
                    Native::require(
                        !$runtimeFreeFixture && $phase === 'pre-remove' && ($hook['type'] ?? null) === $phase
                        && ($hook['source'] ?? null) === 'project' && ($hook['name'] ?? null) === 'runtime'
                        && ($hook['template'] ?? null) === self::DOWN_HOOK,
                        sprintf(
                            'Unqualified Worktrunk %s hook in %s context; source retained',
                            $phase,
                            $directory === $main ? 'canonical' : 'target'
                        )
                    );
                }
            }
        }
    }

    /**
     * Verifies an owned Git-only fixture has no runtime declarations or effects
     */
    private static function proveRuntimeFree(Installation $installation): void
    {
        $main = $installation->main;
        $project = $installation->project;
        Native::require(Native::text([
            'git',
            'remote'
        ], $main) === '', 'Runtime-free fixture must be a local generated repository without remotes');
        foreach (array_unique([$main, $installation->checkout]) as $directory) {
            foreach (
                [
                'bin/down',
                'compose.yaml',
                'compose.yml',
                'docker-compose.yaml',
                'docker-compose.yml'
                ] as $file
            ) {
                Native::require(
                    !Native::exists($directory.'/'.$file),
                    'Runtime-free fixture has an application lifecycle declaration; use its owning teardown'
                );
            }
        }
        foreach ([$installation->state(), $installation->cache()] as $path) {
            Native::require(
                !Native::exists($path),
                'Runtime-free fixture has generated runtime state; use its owning teardown'
            );
        }
        foreach (['containers', 'volumes', 'networks'] as $kind) {
            Native::require(Native::ids(
                $main,
                $kind,
                $project
            ) === [], 'Runtime-free fixture has native project '.$kind.'; use its owning teardown');
        }
        Native::require(
            Teardown::tags($installation) === [],
            'Runtime-free fixture has task image tags; use its owning teardown'
        );
        $builders = Native::lines(Native::text(['docker', 'buildx', 'ls', '--format', '{{.Name}}'], $main));
        $cache = Native::text([
            'docker',
            'volume',
            'ls',
            '-q',
            '--filter',
            'name=^buildx_buildkit_'.$project.'0_state$'
        ], $main);
        Native::require(!in_array(
            $project,
            $builders,
            true
        ) && $cache === '', 'Runtime-free fixture has a task builder/cache; use its owning teardown');
    }

    /**
     * Verifies the exact delivered PR and source ref without publishing anything
     */
    private static function publication(string $root, string $oid, string $ref, string $pullRequestUrl): void
    {
        $origin = Native::text(['git', 'remote', 'get-url', 'origin'], $root);
        Native::require(
            preg_match('~^(?:git@github\.com:|https://github\.com/)([^/]+/[^/]+?)(?:\.git)?$~D', $origin, $match) === 1,
            'Supported exact GitHub origin required for publication proof'
        );
        Native::require(preg_match('~^https://github\.com/'.preg_quote(
            $match[1],
            '~'
        ).'/pull/[1-9][0-9]*$~D', $pullRequestUrl) === 1, 'Exact origin-owned PR required');
        $proof = Native::query([
            'gh',
            'pr',
            'view',
            $pullRequestUrl,
            '--json',
            'url,state,isDraft,headRefName,headRefOid,baseRefName,mergedAt,mergeCommit'
        ], $root);
        Native::require(
            ($proof['url'] ?? null) === $pullRequestUrl && ($proof['headRefOid'] ?? null) === $oid
            && ($proof['headRefName'] ?? null) === substr(
                $ref,
                strlen('refs/heads/')
            ) && ($proof['baseRefName'] ?? null) === 'develop',
            'Live PR repository/base/head identity mismatch'
        );
        if (($proof['state'] ?? null) === 'OPEN') {
            Native::require(
                ($proof['isDraft'] ?? null) === false,
                'Draft evidence publication is not delivery completion'
            );
            Native::require(
                preg_split('/\s+/', Native::text([
                    'git',
                    'ls-remote',
                    '--exit-code',
                    'origin',
                    $ref
                ], $root)) === [
                    $oid,
                    $ref
                ],
                'Published source unavailable or changed'
            );
        } else {
            $merge = $proof['mergeCommit']['oid'] ?? '';
            Native::require(
                ($proof['state'] ?? null) === 'MERGED' && !empty($proof['mergedAt']) && preg_match(
                    '/^[a-f0-9]{40}$/D',
                    $merge
                ) === 1,
                'PR not delivered; preserve local source'
            );
            Native::run(['git', 'merge-base', '--is-ancestor', $merge, 'refs/remotes/origin/develop'], $root);
        }
    }
}
