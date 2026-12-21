<?php

declare(strict_types=1);

use Tooling\Build\PhpSourceInventory;
use Tooling\Planning\PlanningPortfolio;

/**
 * Reads Git metadata without fetching objects, refreshing the index on disk, or using replace refs
 *
 * @param string[] $arguments Git arguments as individual strings
 *
 * @phpstan-param list<string> $arguments
 */
function scopeGit(array $arguments): ?string
{
    $process = proc_open(
        ['git', '-c', 'core.fsmonitor=false', '--no-optional-locks', '--no-replace-objects', ...$arguments],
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
 * Splits Git's NUL-terminated records without interpreting filename bytes
 *
 * @return list<string>|null
 */
function scopeRecords(?string $output): ?array
{
    if ($output === null || ($output !== '' && !str_ends_with($output, "\0"))) {
        return null;
    }

    return $output === '' ? [] : explode("\0", substr($output, 0, -1));
}

/**
 * Maps paths to pass owners, with cross-stack smoke selecting its owning Frontend pass
 *
 * @param string $path Repository-relative file path
 * @param boolean $forSelection False for fingerprints: PHP application input belongs to smoke, not client checks
 *
 * @return list<string>
 */
function scopeOwners(string $path, bool $forSelection = true): array
{
    if (str_starts_with($path, 'planning/') && str_ends_with($path, '.md')) {
        return ['planning'];
    }

    $frontend = ['frontend'];
    $smoke = ['frontend', 'browser_smoke'];
    $app = $forSelection ? ['php', ...$smoke] : ['php', 'browser_smoke'];
    $shared = ['php', ...$smoke, 'pi_harness', 'planning'];
    // Put narrower tooling/config paths before their owning source directories.
    $rules = [
        [$frontend, ['client/tests/*', 'client/stories/*', 'client/.storybook/*', 'client/vitest*',
            'client/eslint.config.mjs', 'client/.prettierrc.json', 'packages/react/tests/*',
            'packages/react/stories/*']],
        [$smoke, ['client/*', 'packages/react/*', 'bin/client', 'bin/browser-smoke', 'scripts/browser_smoke*',
            'etc/docker/client-browser/*', '.github/actions/native-client/*', '.github/actions/native-browser/*',
            '.github/workflows/client-checks.yml']],
        [['php'], ['tests/*', 'phpcs.xml', 'phpunit.xml', 'phpstan.neon', 'rector.php', 'deptrac.php',
            'bin/php-pass', 'bin/phpunit', 'bin/backend-*', 'bin/architecture', 'scripts/PhpPass.php',
            'scripts/php_pass.php', 'scripts/backend_*', 'scripts/php_syntax.php', 'scripts/test_migrations.php',
            '.github/workflows/php-pass.yml']],
        [$app, ['bootstrap/*', 'config/*', 'database/*', 'public/*', 'resources/*', 'src/*', 'templates/*',
            'composer.json', 'composer.lock', 'cli-config.php', 'migrations.php', '.env.example',
            'bin/openapi', 'scripts/openapi.php', 'scripts/OpenApi/*', 'bin/validations', 'scripts/validations.php',
            'docs/api/*', 'etc/docker/fpm/*', 'etc/docker/https/*', 'etc/docker/php/*', 'etc/docker/ingress/*',
            'bin/composer', 'bin/database', 'bin/console', 'scripts/console.php', 'scripts/guarded_test_database.php',
            'scripts/password_corpus.php', '.github/actions/native-php/*', '.github/actions/native-php-cleanup/*']],
        [['pi_harness'], ['harness/pi/*', '.pi/*', 'bin/harness-check', 'bin/pi-dependencies',
            'bin/bind-land-target', 'scripts/bind_land_target.php', 'scripts/LandTargetBinding.php',
            '.github/workflows/harness-pass.yml']],
        [['planning'], ['bin/planning-check', 'bin/archive-planning', 'scripts/PlanningPortfolio.php',
            'scripts/planning_portfolio.php', 'scripts/PlanningArchive.php', 'scripts/archive_planning.php',
            'etc/docker/planning/*',
            '.github/workflows/planning-pass.yml']],
        [$shared, ['AGENTS.md', '.gitattributes', '.gitignore', '.dockerignore', '.editorconfig',
            'compose.yaml', 'etc/docker/cli/*', 'bin/build', 'bin/runtime', 'bin/ingress', 'bin/project',
            'scripts/Runtime/*', 'scripts/runtime.php', 'scripts/project.php', 'scripts/runtime-php',
            'scripts/LocalNetworkCommand.php',
            'scripts/Tooling/*', 'scripts/tooling*.php', 'scripts/install-tooling',
            'bin/verify', 'scripts/local_verification.php', 'scripts/LocalVerification.php',
            'bin/verification-scope', 'scripts/verification_scope.php', 'scripts/VerificationScope.php',
            'scripts/PhpSourceInventory.php',
            'scripts/build.php', 'scripts/BuildCache.php', 'scripts/VerificationWorkspace.php',
            '.github/actions/verification-scope/*', '.github/workflows/build.yml',
            'docs/engineering/BUILD.md', 'docs/engineering/EXECUTION.md', 'docs/engineering/LOCAL_TOOLING.md',
            'docs/engineering/RESOURCE_LIFECYCLE.md', 'docs/engineering/planning-validation/*', 'README.md']],
        // Agent guidance and source references are not application inputs; fnmatch here also covers nested guides.
        [['pi_harness'], ['ARCHITECTURE.md', 'docs/engineering/*.md', 'docs/design/*.md']]
    ];
    // PHP syntax and style scan scripts/ recursively, even for tools owned by another pass.
    $checkedByPhp = str_starts_with($path, 'scripts/') && str_ends_with($path, '.php');
    foreach ($rules as [$owners, $patterns]) {
        foreach ($patterns as $pattern) {
            if (fnmatch($pattern, $path)) {
                return $checkedByPhp && !in_array('php', $owners, true) ? ['php', ...$owners] : $owners;
            }
        }
    }

    return [];
}

/**
 * Reads committed paths and whether each may no longer be a file
 *
 * @return array<array-key, boolean>|null
 */
function scopeCommittedPaths(string $base, string $head): ?array
{
    // Compare deletes and adds independently so both sides of any rename are classified.
    $records = scopeRecords(scopeGit(['diff', '--raw', '-z', '--no-renames', '--no-relative',
        '--no-ext-diff', '--no-textconv', '--ignore-submodules=none', $base, $head, '--']));
    if ($records === null || count($records) % 2 !== 0) {
        return null;
    }
    $paths = [];
    foreach (array_chunk($records, 2) as $pair) {
        [$header, $path] = $pair;
        if (
            $path === ''
            || preg_match('/\A:[0-7]{6} ([0-7]{6}) [0-9a-f]+ [0-9a-f]+ ([ADMT])\z/', $header, $fields) !== 1
        ) {
            return null;
        }
        [, $mode, $status] = $fields;
        // A symlink can stop resolving without a Git type change.
        $paths[$path] = $status === 'D' || $status === 'T' || ($status === 'M' && $mode === '120000');
    }

    return $paths;
}

/**
 * Reads ignored inputs inside the mounted client and Harness source trees, not dependency or build output trees
 *
 * @return list<string>|null
 */
function scopeIgnoredClientAndHarnessPaths(): ?array
{
    return scopeRecords(scopeGit(['ls-files', '-z', '--others', '--ignored', '--exclude-standard', '--',
        'client', 'packages/react', 'harness/pi', ':(exclude)client/node_modules/**', ':(exclude)client/dist/**',
        ':(exclude)packages/react/dist/**', ':(exclude)harness/pi/node_modules/**',
        ':(exclude)harness/pi/vendor/pi-subagents/node_modules/**',
        ':(exclude)harness/pi/vendor/pi-subagents/dist/**',
        ':(exclude)harness/pi/vendor/pi-subagents/build/**']));
}

/**
 * Reads local changed paths, including ignored owner inputs, and whether each may no longer be a file
 *
 * @return array<array-key, boolean>|null
 */
function scopeWorkingPaths(): ?array
{
    $index = scopeRecords(scopeGit(['ls-files', '-v', '-z', '--full-name', ':/']));
    if ($index === null) {
        return null;
    }
    foreach ($index as $entry) {
        // Sparse and assume-unchanged entries can conceal local changes from status.
        if ($entry === '' || $entry[0] === 'S' || str_contains('abcdefghijklmnopqrstuvwxyz', $entry[0])) {
            return null;
        }
    }

    $status = scopeRecords(scopeGit(['status', '--porcelain=v1', '-z', '--no-renames',
        '--untracked-files=all', '--ignore-submodules=none']));
    if ($status === null) {
        return null;
    }
    $paths = [];
    foreach ($status as $entry) {
        $code = substr($entry, 0, 2);
        if (
            strlen($entry) < 4 || $entry[2] !== ' ' || strpbrk($code, 'URC') !== false
            || in_array($code, ['AA', 'DD'], true)
        ) {
            return null;
        }
        $path = substr($entry, 3);
        $paths[$path] = ($paths[$path] ?? false) || strpbrk($code, 'DT') !== false;
    }

    $visible = scopeRecords(scopeGit(['ls-files', '-z', '--cached', '--others', '--exclude-standard']));
    $ignored = scopeIgnoredClientAndHarnessPaths();
    $root = getcwd();
    if ($visible === null || $ignored === null || $root === false) {
        return null;
    }
    try {
        // An ignored source file has no Git baseline, so it cannot be reported unaffected.
        $ownerPaths = [...PhpSourceInventory::paths($root), ...(new PlanningPortfolio($root))->markdownPaths()];
        foreach ([...$ignored, ...array_diff($ownerPaths, $visible)] as $path) {
            $paths[$path] = $paths[$path] ?? false;
        }
    } catch (RuntimeException | UnexpectedValueException) {
        return null;
    }

    return $paths;
}

/**
 * Selects Planning when Git cannot show a missing local link destination
 */
function scopePlanningLinkReason(): ?string
{
    $root = getcwd();
    if ($root === false) {
        return 'Could not verify Planning link destinations.';
    }
    try {
        // The runner checks scope again after execution; read live filesystem state each time.
        clearstatcache(true);
        $links = (new PlanningPortfolio($root))->markdownLinkState();
    } catch (RuntimeException) {
        return 'Could not verify Planning link destinations.';
    }

    return in_array(false, $links, true) ? 'A local Planning Markdown link destination is missing.' : null;
}

/**
 * Resolves a caller-supplied ref to a commit without treating it as a Git option
 */
function scopeCommit(string $ref): ?string
{
    if (str_starts_with($ref, 'refs/')) {
        $exactRef = scopeGit(['show-ref', '--verify', '--hash', '--', $ref]);
        if ($exactRef === null) {
            return null;
        }
        $ref = trim($exactRef);
    } elseif ($ref !== 'HEAD' && preg_match('/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/', $ref) !== 1) {
        $symbolic = scopeGit(['-c', 'core.warnAmbiguousRefs=true', 'rev-parse', '--verify',
            '--symbolic-full-name', '--end-of-options', $ref]);
        if ($symbolic === null || !str_starts_with($symbolic, 'refs/')) {
            return null;
        }

        return scopeCommit(trim($symbolic));
    }
    $result = scopeGit(['rev-parse', '--verify', '--end-of-options', $ref.'^{commit}']);

    return $result === null ? null : trim($result);
}

/**
 * Selects passes from a unique merge base, or selects all when evidence is incomplete
 *
 * @return array<string, mixed>
 */
function scopeReport(string $baseRef, ?string $headRef): array
{
    $baseTip = scopeCommit($baseRef);
    $head = scopeCommit($headRef ?? 'HEAD');
    $comparisonBase = null;
    $fallback = null;
    $paths = [];
    if ($baseTip === null || $head === null) {
        $fallback = 'The requested base or candidate commit is unavailable.';
    } elseif (scopeGit(['rev-parse', '--is-shallow-repository']) !== "false\n") {
        $fallback = 'Git history is shallow or could not be verified.';
    } else {
        $mergeBases = explode("\n", trim(scopeGit(['merge-base', '--all', $baseTip, $head]) ?? ''));
        if ($mergeBases === [''] || count($mergeBases) !== 1) {
            $fallback = 'Git could not establish one comparison base.';
        } else {
            $comparisonBase = $mergeBases[0];
            $committed = scopeCommittedPaths($comparisonBase, $head);
            $working = $headRef === null ? scopeWorkingPaths() : [];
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
    foreach ($paths as $pathKey => $mayDisappear) {
        $path = (string) $pathKey;
        $owners = scopeOwners($path);
        if ($owners === []) {
            $fallback = 'No verification owner is known for '.$path.'.';
            break;
        }
        // Planning validates links to Markdown files even outside the planning directory.
        if ($mayDisappear && str_ends_with($path, '.md') && !in_array('planning', $owners, true)) {
            $owners[] = 'planning';
        }
        foreach ($owners as $owner) {
            $matched[$owner][] = $path;
        }
    }

    $checkPlanningLinks = $headRef === null && $fallback === null && !isset($matched['planning']);
    $planningLinkReason = $checkPlanningLinks ? scopePlanningLinkReason() : null;
    $decisions = [];
    foreach (['php', 'frontend', 'pi_harness', 'planning', 'browser_smoke'] as $pass) {
        $inputs = $matched[$pass] ?? [];
        $reason = $fallback ?? ($pass === 'planning' ? $planningLinkReason : null);
        $decisions[$pass] = [
            'selected' => $reason !== null || $inputs !== [],
            'reason'   => $reason ?? ($inputs === [] ? 'No owned input changed.' : sprintf(
                '%d matching path(s); first: %s',
                count($inputs),
                $inputs[0]
            ))
        ];
    }
    $decisions['frontend']['browser_smoke'] = $decisions['browser_smoke'];
    unset($decisions['browser_smoke']);

    return [
        'base_ref'        => $baseRef,
        'base_tip'        => $baseTip,
        'comparison_base' => $comparisonBase,
        'candidate'       => $head,
        'scope'           => $headRef === null ? 'working_tree' : 'commit',
        'fallback'        => $fallback,
        'passes'          => $decisions
    ];
}
