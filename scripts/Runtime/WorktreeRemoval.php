<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class WorktreeRemoval
 */
final class WorktreeRemoval
{
    private const DOWN_HOOK = '{{ primary_worktree_path }}/bin/down --worktree {{ worktree_path }}';

    /**
     * Removes a delivered Agent OS checkout through the owning native runtime
     */
    public static function finish(string $root, Installation $target, string $outcome, string $oid, string $pr): int
    {
        Native::require($root === $target->main && $target->isolated, 'Select an exact isolated checkout from main');
        Native::require(Teardown::down($target) === 0, 'Docker teardown incomplete; source retained');
        self::delivery($target, $outcome, $oid, $pr);

        return self::remove($root, $target, $oid, delivered: true, runtimeAlreadyDown: true);
    }

    /**
     * Qualifies one exact published ref before its binding, source or branch is retired
     */
    public static function delivery(Installation $target, string $outcome, string $oid, string $pr): void
    {
        $surviving = realpath($outcome);
        Native::require(
            $surviving !== false && is_file($surviving) && !Native::beneath($surviving, $target->checkout),
            'Record final outcome outside disposable source before Git removal'
        );
        $branch = $target->registration['branch'] ?? '';
        if (!$target->hasRegisteredSource() && ($branch === '' || self::refOid($target->main, $branch) === '')) {
            return;
        }
        Native::require($branch !== '', 'Delivered branch removal requires an exact published ref');
        self::publication($target->main, $oid, 'refs/heads/'.$branch, $pr);
    }

    /**
     * Removes the admitted source/ref and then the remaining runtime directory
     *
     * @phpstan-param (callable(callable(): void): void)|null $prepareQaSource
     */
    public static function remove(
        string $root,
        Installation $target,
        string $oid,
        ?callable $prepareQaSource = null,
        bool $runtimeFreeFixture = false,
        bool $runtimeAlreadyDown = false,
        bool $delivered = false
    ): int {
        $checkout = $target->checkout;
        $cwd = getcwd();
        Native::require(
            $root === $target->main && $target->isolated && $checkout !== $root && $cwd !== false
            && !Native::beneath($cwd, $checkout),
            'Run source removal from outside the exact isolated checkout'
        );
        $qa = !$delivered && !$runtimeFreeFixture;
        Native::require(
            !($delivered && $runtimeFreeFixture) && ($prepareQaSource === null || $qa)
            && preg_match('/^[a-f0-9]{40}$/D', $oid) === 1,
            'An exact delivery, QA or owned fixture revision is required'
        );
        if ($runtimeFreeFixture) {
            self::proveRuntimeFree($target);
        } elseif (!$runtimeAlreadyDown) {
            Native::require(Teardown::down($target) === 0, 'Docker teardown incomplete; source retained');
        }
        $entry = $target->registration;
        $branch = $entry['branch'] ?? '';
        $entries = Native::registrations($root);
        $registered = in_array($checkout, array_column($entries, 'path'), true);
        $present = $registered && Native::exists($checkout);
        if ($registered) {
            Native::require($entry !== null && in_array($entry, $entries, true), 'Source registration changed');
        }
        if (!$present) {
            WorktreeLayout::requireSourceAbsent($checkout);
            foreach ($entries as $other) {
                Native::require(
                    $other['path'] === $checkout || $branch === '' || $other['branch'] !== $branch,
                    'Local ref has a different registered checkout; retained'
                );
            }
        }
        if ($qa && $entry !== null) {
            Native::require(
                preg_match('~^qa/task-\d{5}/'.$oid.'$~D', $branch) === 1,
                'Exact QA-purpose ref/revision required'
            );
        }
        if ($runtimeFreeFixture) {
            Native::require(!str_starts_with($branch, 'qa/'), 'Runtime-free fixture cannot retire a QA ref');
            Native::run(['git', 'merge-base', '--is-ancestor', $oid, 'HEAD'], $root);
        }
        $refOid = $branch === '' ? '' : self::refOid($root, $branch);
        Native::require(
            $refOid === $oid || ($refOid === '' && (!$present || $runtimeFreeFixture && $branch === '')),
            'Exact source ref/OID changed; unique work retained'
        );
        $checkSource = static function () use ($target, $checkout, $oid): void {
            $target->verifyLinkedCheckout();
            Native::require(
                Native::text(['git', 'rev-parse', 'HEAD'], $checkout) === $oid,
                'Source OID changed; unique work retained'
            );
            Native::require(
                Native::text(['git', 'status', '--porcelain', '--untracked-files=all'], $checkout) === '',
                'Dirty/unique source retained'
            );
        };
        if ($present) {
            $checkSource();
        }
        if ($present || $refOid !== '') {
            self::hooks($root, $present ? $checkout : $root, $runtimeFreeFixture);
        }
        if ($present && !$delivered) {
            if ($prepareQaSource !== null) {
                $prepareQaSource($checkSource);
                $checkSource();
            }
            $ignored = Native::ignoredFiles($checkout);
            Native::require($ignored === [], 'Ignored/private output remains: '.($ignored[0] ?? ''));
        }
        if ($qa) {
            $cache = $target->cache();
            if (Native::exists($cache)) {
                SourceProtection::checkRoots($root, 'finish', ['QA cache' => $cache]);
                Native::removeDirectory($cache);
            }
        }
        if ($present && !$runtimeFreeFixture) {
            $target->initializeTeardownLocator(delivered: $delivered);
        }
        if ($present && ($runtimeFreeFixture || $prepareQaSource !== null)) {
            // The separately invoked fixture and Human QA commands still qualify their private source.
            $targets = SourceProtection::check($target, $qa);
            SourceProtection::checkRoots($root, 'finish', ['source' => $checkout]);
            SourceProtection::release($target, $targets);
        }
        $result = 'already_absent';
        if ($registered || $refOid !== '' && $delivered) {
            [$exit, $stdout, $stderr] = Native::process([
                'wt', 'remove', ...($delivered ? ['--force-delete'] : []),
                '--no-hooks', '--foreground', '--format=json', '--yes', '--', $registered ? $checkout : $branch
            ], $root, capture: true, input: '', timeout: null);
            Native::require($exit === 0, 'Worktrunk removal failed (exit '.$exit.'): '.trim($stderr));
            $actual = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
            $result = $actual[0]['branch_outcome'] ?? '';
            $outcomes = $delivered ? ['deleted'] : ['deleted', 'retained_unmerged', 'not_attempted'];
            Native::require(
                is_array($actual) && array_is_list($actual) && count($actual) === 1
                && ($actual[0]['kind'] ?? null) === ($present ? 'worktree' : 'branch_only')
                && ($actual[0]['branch'] ?? null) === $branch
                && (!$present || ($actual[0]['path'] ?? null) === $checkout)
                && in_array($result, $outcomes, true) && ($result !== 'not_attempted' || $branch === ''),
                'Worktrunk did not complete the selected checkout/branch removal: '.$result
            );
        } elseif ($refOid !== '') {
            $result = 'retained_unmerged';
        }
        WorktreeLayout::requireSourceAbsent($checkout);
        $entries = Native::registrations($root);
        Native::require(
            !in_array($checkout, array_column($entries, 'path'), true)
            && ($branch === '' || !in_array($branch, array_column($entries, 'branch'), true))
            && ($branch === '' || self::refOid($root, $branch) === ($result === 'retained_unmerged' ? $oid : '')),
            'Worktrunk retained a registration or unexpected ref; runtime settings retained'
        );
        if ($prepareQaSource !== null && Native::exists($target->state())) {
            SourceProtection::checkRoots($root, 'finish', ['generated settings' => $target->state()]);
        }
        self::removeSettings($target);
        echo Native::json([
            'project'             => $target->project,
            'eligible_closeout'   => true,
            'docker'              => 'verified_absent',
            'source'              => 'verified_absent',
            'git'                 => $result,
            'saved_state'         => 'verified_absent',
            'source_absent'       => true,
            'registration_absent' => true,
            'runtime_absent'      => true,
            'config_absent'       => true,
            'branch_outcome'      => $result,
            'ref'                 => $branch === '' ? null : 'refs/heads/'.$branch,
            'retained_oid'        => $result === 'retained_unmerged' ? $oid : null
        ])."\n";

        return 0;
    }

    /**
     * Removes settings before deleting the locator
     */
    public static function removeSettings(Installation $target): void
    {
        $state = $target->state();
        $cache = $target->cache();
        if (!Native::beneath($cache, $state) && Native::exists($cache)) {
            Native::require($target->verifyTeardownIdentity() !== null, 'Unlocated runtime cache retained: '.$cache);
            Native::removeDirectory($cache);
        }
        if (!Native::exists($state)) {
            return;
        }
        $located = $target->verifyTeardownIdentity() !== null;
        $files = scandir($state);
        Native::require($files !== false, 'Cannot list runtime settings: '.$state);
        $remaining = array_diff($files, ['.', '..', 'locator.json']);
        Native::require($located || $remaining === [], 'Unlocated runtime settings retained: '.$state);
        foreach ($remaining as $name) {
            $path = $state.'/'.$name;
            if (is_dir($path) && !is_link($path)) {
                Native::removeDirectory($path);
            } else {
                Native::require(unlink($path), 'Cannot remove runtime settings: '.$path);
            }
        }
        $locator = $state.'/locator.json';
        if ($located) {
            Native::require(unlink($locator), 'Cannot remove runtime locator: '.$locator);
        }
        Native::require(rmdir($state), 'Cannot remove runtime settings directory: '.$state);
    }

    /**
     * Reads the exact local branch without matching similarly named refs
     */
    private static function refOid(string $root, string $branch): string
    {
        $ref = 'refs/heads/'.$branch;
        $lines = Native::text(['git', 'for-each-ref', '--format=%(refname) %(objectname)', $ref], $root);
        foreach (Native::lines($lines) as $line) {
            [$name, $oid] = explode(' ', $line, 2);
            if ($name === $ref) {
                return $oid;
            }
        }

        return '';
    }

    /**
     * Checks that the only hook is the reviewed legacy teardown hook
     */
    private static function hooks(string $main, string $checkout, bool $runtimeFreeFixture): void
    {
        foreach (array_unique([$main, $checkout]) as $directory) {
            foreach (['pre-remove', 'post-remove'] as $phase) {
                $output = Native::text(['wt', 'hook', 'show', $phase, '--format=json'], $directory);
                $hooks = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
                Native::require(
                    str_starts_with($output, '[') && is_array($hooks) && array_is_list($hooks),
                    'Worktrunk hook inventory unavailable: '.$directory
                );
                foreach ($hooks as $hook) {
                    Native::require(
                        !$runtimeFreeFixture && $phase === 'pre-remove' && ($hook['type'] ?? null) === $phase
                        && ($hook['source'] ?? null) === 'project' && ($hook['name'] ?? null) === 'runtime'
                        && ($hook['template'] ?? null) === self::DOWN_HOOK,
                        'Unqualified Worktrunk '.$phase.' hook in '.$directory.'; source retained'
                    );
                }
            }
        }
    }

    /**
     * Verifies an owned Git-only fixture has no runtime declarations or effects
     */
    private static function proveRuntimeFree(Installation $target): void
    {
        Native::require(Native::text(['git', 'remote'], $target->main) === '', 'Fixture must not have remotes');
        foreach ([$target->main, $target->checkout] as $directory) {
            $declarations = ['bin/down', 'compose.yaml', 'compose.yml', 'docker-compose.yaml', 'docker-compose.yml'];
            foreach ($declarations as $file) {
                Native::require(!Native::exists($directory.'/'.$file), 'Fixture has its own lifecycle: '.$file);
            }
        }
        foreach ([$target->state(), $target->cache()] as $path) {
            Native::require(!Native::exists($path), 'Fixture has runtime state: '.$path);
        }
        Teardown::requireAbsent($target);
    }

    /**
     * Verifies the exact origin-owned PR without publishing anything
     */
    private static function publication(string $root, string $oid, string $ref, string $pullRequestUrl): void
    {
        $origin = Native::text(['git', 'remote', 'get-url', 'origin'], $root);
        Native::require(
            preg_match('~^(?:git@github\.com:|https://github\.com/)([^/]+/[^/]+?)(?:\.git)?$~D', $origin, $match) === 1,
            'Supported exact GitHub origin required for publication proof'
        );
        $prPattern = '~^https://github\.com/'.preg_quote($match[1], '~').'/pull/[1-9][0-9]*$~D';
        Native::require(preg_match($prPattern, $pullRequestUrl) === 1, 'Exact origin-owned PR required');
        $proof = Native::query([
            'gh', 'pr', 'view', $pullRequestUrl, '--json',
            'url,state,headRefName,headRefOid,baseRefName,isCrossRepository,mergedAt,mergeCommit'
        ], $root);
        Native::require(
            ($proof['url'] ?? null) === $pullRequestUrl && ($proof['headRefOid'] ?? null) === $oid
            && ($proof['headRefName'] ?? null) === substr($ref, strlen('refs/heads/'))
            && ($proof['baseRefName'] ?? null) === 'develop' && ($proof['isCrossRepository'] ?? null) === false,
            'Live PR repository/base/head identity mismatch'
        );
        if (($proof['state'] ?? null) === 'OPEN') {
            $remote = Native::text(['git', 'ls-remote', '--exit-code', 'origin', $ref], $root);
            Native::require(preg_split('/\s+/', $remote) === [$oid, $ref], 'Published source unavailable or changed');
        } else {
            $merge = $proof['mergeCommit']['oid'] ?? '';
            Native::require(($proof['state'] ?? null) === 'MERGED' && !empty($proof['mergedAt'])
                && preg_match('/^[a-f0-9]{40}$/D', $merge) === 1, 'PR not delivered; preserve local source');
            Native::run(['git', 'merge-base', '--is-ancestor', $merge, 'refs/remotes/origin/develop'], $root);
        }
    }
}
