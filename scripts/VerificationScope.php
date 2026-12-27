<?php

declare(strict_types=1);

use Fight\Tooling\VerificationSelection;
use Tooling\Build\PhpSourceInventory;
use Tooling\Planning\PlanningPortfolio;

/**
 * Identifies records, templates and guidance covered by offline Planning and whitespace checks
 */
function scopePlanningPath(string $path): bool
{
    return in_array($path, [
        'AGENTS.md', 'ARCHITECTURE.md', 'README.md', 'planning/CONVENTIONS.md',
        'skills/architecture/LICENSE', 'skills/writing-for-agents/LICENSE', 'skills/compare/assets/report.html',
        'planning/epics/_EPIC_TEMPLATE.md', 'planning/tickets/_TICKET_TEMPLATE.md', 'planning/tasks/_TASK_TEMPLATE.md',
        'planning/wayfinder/_MAP_TEMPLATE.md', 'planning/wayfinder/tickets/_WAYFINDER_TICKET_TEMPLATE.md',
        'planning/tasks/BOARD.md', 'planning/ROADMAP.md', 'planning/wayfinder/README.md',
        'planning/wayfinder/archive/maps/README.md'
    ], true) || fnmatch('docs/engineering/*.md', $path) || fnmatch('docs/design/*.md', $path)
        || fnmatch('skills/*.md', $path) || fnmatch('.pi/skills/*.md', $path)
        || preg_match('~\Aplanning/wayfinder/tickets/(?:archive/)?WF-[0-9]{3}[^/]*\.md\z~', $path) === 1
        || preg_match('~\Aplanning/(?:epics|tickets|tasks)/(?:archive/)?README\.md\z~', $path) === 1
        || preg_match('~\Aplanning/epics/(?:archive/)?[0-9]{5}-EPIC\.md\z~', $path) === 1
        || preg_match('~\Aplanning/tickets/(?:archive/)?[0-9]{5}-TICKET\.md\z~', $path) === 1
        || preg_match('~\Aplanning/tasks/(?:archive/)?[0-9]{5}-TASK\.md\z~', $path) === 1;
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
    if (scopePlanningPath($path)) {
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
        [$shared, ['.gitattributes', '.gitignore', '.dockerignore', '.editorconfig',
            'compose.yaml', 'etc/docker/cli/*', 'bin/build', 'bin/runtime', 'bin/ingress', 'bin/project',
            'scripts/Runtime/*', 'scripts/runtime.php', 'scripts/project.php', 'scripts/runtime-php',
            'scripts/LocalNetworkCommand.php',
            'scripts/Tooling/*', 'scripts/tooling*.php', 'scripts/install-tooling',
            'bin/verify', 'scripts/local_verification.php', 'scripts/LocalVerification.php',
            'bin/verification-scope', 'scripts/verification_scope.php', 'scripts/VerificationScope.php',
            'scripts/PhpSourceInventory.php',
            'scripts/build.php', 'scripts/BuildCache.php', 'scripts/VerificationWorkspace.php',
            '.github/actions/verification-scope/*', '.github/workflows/build.yml',
            'bin/planning-check', 'bin/archive-planning', 'scripts/PlanningPortfolio.php',
            'scripts/planning_portfolio.php', 'scripts/PlanningArchive.php', 'scripts/archive_planning.php',
            'etc/docker/planning/*', '.github/workflows/planning-pass.yml', 'docs/engineering/planning-validation/*']]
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
 * Reads ignored inputs inside the mounted client and Harness source trees, not dependency or build output trees
 *
 * @return list<string>|null
 */
function scopeIgnoredClientAndHarnessPaths(): ?array
{
    return VerificationSelection::records(VerificationSelection::git([
        'ls-files', '-z', '--others', '--ignored', '--exclude-standard', '--',
        'client', 'packages/react', 'harness/pi', ':(exclude)client/node_modules/**', ':(exclude)client/dist/**',
        ':(exclude)packages/react/dist/**', ':(exclude)harness/pi/node_modules/**',
        ':(exclude)harness/pi/vendor/pi-subagents/node_modules/**',
        ':(exclude)harness/pi/vendor/pi-subagents/dist/**',
        ':(exclude)harness/pi/vendor/pi-subagents/build/**'
    ]));
}

/**
 * Adds project-owned inputs that can advance independently of Git and preserves the local gate report format
 *
 * @return array<string, mixed>
 */
function scopeReport(string $baseRef, ?string $headRef): array
{
    $head = $headRef === null ? null : (VerificationSelection::commit($headRef) ?? '');
    $archiveSources = $archiveMaps = [];
    $owners = static function (
        string $path,
        bool $mayDisappear,
        bool $allowArchive
    ) use (
        $head,
        &$archiveSources,
        &$archiveMaps
    ): array {
        $owners = scopeOwners($path);
        if ($owners === [] && !$mayDisappear && scopeWayfinderMap($path, $head)) {
            $archiveMaps[$path] = true;

            return ['planning'];
        }
        if (
            $owners === [] && $allowArchive && $mayDisappear && PlanningPortfolio::isWayfinderMapPath($path)
            && dirname($path) === 'planning/wayfinder' && ($head !== null || !file_exists($path))
        ) {
            $archiveSources[] = $path;

            return ['planning'];
        }
        if ($owners !== [] && $mayDisappear && str_ends_with($path, '.md') && !in_array('planning', $owners, true)) {
            $owners[] = 'planning';
        }

        return $owners;
    };
    $select = static fn (bool $allowArchive): array => VerificationSelection::report(
        $baseRef,
        $head ?? $headRef,
        ['php', 'frontend', 'pi_harness', 'planning', 'browser_smoke'],
        static fn (string $path, bool $mayDisappear): array => $owners($path, $mayDisappear, $allowArchive),
        static fn (string $path): bool => scopePlanningPath($path) || PlanningPortfolio::isWayfinderMapPath($path),
        static function (array $visible): array {
            $root = getcwd();
            $ignored = scopeIgnoredClientAndHarnessPaths();
            if ($root === false || $ignored === null) {
                throw new RuntimeException('Could not read ignored project inputs.');
            }
            $owned = [...PhpSourceInventory::paths($root), ...(new PlanningPortfolio($root))->markdownPaths()];

            return [...$ignored, ...array_diff($owned, $visible)];
        }
    );
    $result = $select(true);
    // Accept stock archive paths only after proving both sides of the selected comparison.
    foreach ($archiveSources as $path) {
        $comparison = $result['comparison_base'];
        if (
            !isset($archiveMaps['planning/wayfinder/archive/maps/'.basename($path)])
            || !is_string($comparison) || !scopeWayfinderMap($path, $comparison)
        ) {
            $result = $select(false);
            break;
        }
    }
    $passes = $result['passes'];
    if ($result['planning_only']) {
        $passes['planning']['reason'] .= ' (offline planning and guidance inputs only)';
    }
    if ($headRef === null && !$passes['planning']['selected']) {
        $root = getcwd();
        $reason = null;
        try {
            clearstatcache(true);
            if ($root === false) {
                throw new RuntimeException('Could not identify checkout.');
            }
            if (in_array(false, (new PlanningPortfolio($root))->markdownLinkState(), true)) {
                $reason = 'A local Planning Markdown link destination is missing.';
            }
        } catch (RuntimeException) {
            $reason = 'Could not verify Planning link destinations.';
        }
        if ($reason !== null) {
            $passes['planning'] = ['selected' => true, 'reason' => $reason];
        }
    }
    $passes['frontend']['browser_smoke'] = $passes['browser_smoke'];
    unset($passes['browser_smoke']);
    $result['passes'] = $passes;

    return $result;
}

/**
 * Checks the Planning owner's map label in the working file or exact candidate blob
 */
function scopeWayfinderMap(string $path, ?string $head): bool
{
    if ($head === '' || !PlanningPortfolio::isWayfinderMapPath($path)) {
        return false;
    }
    if ($head === null) {
        $absolute = getcwd().'/'.$path;
        $text = realpath($path) === $absolute && is_file($path) ? @file_get_contents($path) : false;
    } else {
        $mode = VerificationSelection::git(['ls-tree', '--format=%(objectmode)', $head, '--', ':(literal)'.$path]);
        if (!in_array($mode, ["100644\n", "100755\n"], true)) {
            return false;
        }
        $text = VerificationSelection::git(['show', $head.':'.$path, '--']);
    }

    return is_string($text) && PlanningPortfolio::hasWayfinderMapLabel($text);
}
