<?php

declare(strict_types=1);

namespace Fight\Runtime;

use Fight\Tooling\CheckoutSelection;

/**
 * Class ProjectEnvironment
 *
 * Selects one project and TASK before invoking their native lifecycle owners
 */
final class ProjectEnvironment
{
    /**
     * Resolves a canonical project root to its one registered slug without allocating anything
     */
    public static function registration(string $source, string $root): int
    {
        $installation = self::installation($source);
        $slug = array_search($root, self::projects($installation), true);
        Native::require($slug !== false, 'Project root is not registered in '.$installation.'/var/projects.json');
        echo Native::json(['root' => $root, 'slug' => $slug, 'installation' => $installation])."\n";

        return 0;
    }

    /**
     * Runs one action and reports its exact target and completed effects
     *
     * @phpstan-param list<string> $args
     */
    public static function run(string $source, array $args): int
    {
        [$slug, $action, $selector] = array_pad($args, 3, '');
        $command = array_slice($args, 3);
        $runtimeOnly = $action === 'down' && $command === ['--runtime-only'];
        $main = $selector === '--main';
        $hasTask = preg_match('/^TASK-\d{5}$/D', $selector) === 1;
        $validCommand = $action === 'exec' ? count($command) >= 2
            && preg_match('/^[a-zA-Z0-9_][a-zA-Z0-9_.-]*$/D', $command[0]) === 1 : ($command === [] || $runtimeOnly);
        Native::require(
            $validCommand && in_array(
                $action,
                ['worktree', 'up', 'status', 'logs', 'stop', 'down', 'allocation', 'output', 'exec'],
                true
            ) && ($main ? !$runtimeOnly && !in_array($action, ['worktree', 'allocation'], true) : $hasTask),
            'Invalid lifecycle arguments; see fight-project --help'
        );
        $task = $main ? null : $selector;
        $result = ['slug' => $slug, 'task' => $task, 'action' => $action];
        $completed = [];
        try {
            $installation = self::installation($source);
            $supplier = getenv('FIGHT_INGRESS_SUPPLIER') ?: $installation;
            $root = self::root($installation, $slug);
            $boundRoot = getenv('FIGHT_PROJECT_ROOT');
            Native::require(
                $boundRoot === false || $boundRoot === $root,
                'Project registration differs from the original assignment'
            );
            $boundCheckout = getenv('FIGHT_PROJECT_CHECKOUT');
            $boundBranch = getenv('FIGHT_PROJECT_BRANCH');
            Native::require(
                ($action !== 'allocation' && !$runtimeOnly)
                    || ($boundCheckout !== false && $boundBranch !== false && $boundRoot !== false),
                'This action needs the exact registered TASK checkout, branch and project root'
            );
            if ($runtimeOnly) {
                Native::require(
                    str_starts_with((string) $boundBranch, 'feature/')
                        && getenv('FIGHT_PROJECT_RETIRE_OID') === false && getenv('FIGHT_PROJECT_RETIRE_PR') === false
                        && getenv('FIGHT_PROJECT_RETIRE_OUTCOME') === false,
                    'Runtime-only teardown needs the original isolated Build, not delivery or disposable QA evidence'
                );
            }
            if ($action === 'worktree' && $task !== null && getenv('FIGHT_PROJECT_PLAN_REOPENING') === '1') {
                Native::require(
                    $boundCheckout === false && $boundBranch !== false
                        && self::reopenedBranch($boundBranch, strtolower($task)),
                    'Reopening placement needs an unbound checkout and the authorized replacement branch'
                );
                $slot = WorktreeLayout::allocationRoot($root, $root).'/'.basename($boundBranch);
                WorktreeLayout::requireSourceAbsent($slot);
                $ref = Native::text(['git', 'for-each-ref', '--format=%(refname)', 'refs/heads/'.$boundBranch], $root);
                Native::require(
                    $ref === '' && !in_array($slot, array_column(Native::registrations($root), 'path'), true),
                    'Replacement branch or checkout already exists without a bound preparation'
                );
                $result += ['checkout' => $slot];
                $completed[] = 'checkout_planned';

                return 0;
            }
            $target = $task === null ? self::main($root) : self::task($root, $task, $action, $supplier, $boundCheckout);
            Native::require(
                ($boundCheckout === false || $target === null || $target->checkout === $boundCheckout)
                    && ($boundBranch === false || $target?->registration === null
                        || $target->registration['branch'] === $boundBranch),
                'Checkout or branch differs from the original assignment'
            );
            if ($target === null) {
                $result += ['checkout' => null, 'compose_project' => null];
                $completed = ['runtime_absent', 'already_absent'];

                return 0;
            }
            $result += ['checkout' => $target->checkout, 'compose_project' => $target->project];
            if ($action === 'worktree') {
                $completed[] = 'checkout_ready';

                return 0;
            }
            if ($action === 'allocation') {
                $completed[] = (new ProjectCompose($target))->allocated($supplier, $task) ? 'allocated' : 'unallocated';

                return 0;
            }
            if ($action === 'output') {
                $output = $target->outputPath($target->checkout.'/var');
                WorktreeLayout::check($output);
                $result += ['runtime_output' => $output];

                return 0;
            }
            if ($action === 'down' && $task !== null) {
                $caller = getenv('FIGHT_PROJECT_CALLER') ?: getcwd();
                Native::require(
                    is_string($caller) && !Native::beneath($caller, $target->checkout),
                    'Run down from outside the selected worktree'
                );
            }
            $selection = null;
            if ($task !== null && in_array($action, ['stop', 'down'], true) && $target->hasRegisteredSource()) {
                $selection = ProjectRetirement::lookup($supplier, $target, $task);
            }
            $compose = new ProjectCompose($target);
            $binding = $selection['binding'] ?? null;
            $result += $compose->run($supplier, $task, $action, $completed, $binding, $command, $runtimeOnly);
            if ($action === 'exec') {
                return (int) $result['exit'];
            }
            if ($runtimeOnly) {
                WorktreeRemoval::removeSettings($target);
                Native::require(!$compose->allocated($supplier, $task), 'Runtime teardown is not complete');
                $completed[] = 'unallocated';
            } elseif ($action === 'down' && $task !== null) {
                ProjectRetirement::finish($supplier, $target, $task, $selection, $completed);
            }
        } catch (\RuntimeException $error) {
            throw new \RuntimeException($slug.' '.$action.': '.$error->getMessage(), previous: $error);
        } finally {
            if ($action !== 'exec') {
                echo Native::json($result + ['completed' => $completed])."\n";
            }
        }

        return 0;
    }

    /**
     * Finds the selected map directory or the launcher's canonical Git root
     */
    private static function installation(string $source): string
    {
        return getenv('FIGHT_PROJECT_INSTALLATION') ?: Native::registrations($source)[0]['path'];
    }

    /**
     * Reads and validates the machine-local map of slugs and canonical Git registrations
     *
     * @return array<string, string>
     */
    private static function projects(string $installation): array
    {
        $file = $installation.'/var/projects.json';
        Native::require(realpath($file) === $file && is_file($file), 'Missing or aliased project map: '.$file);
        $json = Native::read($file);
        $map = json_decode($json, flags: JSON_THROW_ON_ERROR);
        Native::require(is_object($map), 'Project map must be a JSON object of slugs and canonical paths');
        // This flat map has exactly one string key and value per item. JSON decoding alone drops duplicate keys.
        preg_match_all('~"(?:[^"\\\\]|\\\\.)*"~s', $json, $tokens);
        Native::require(
            count($tokens[0]) === 2 * count(get_object_vars($map)),
            'Duplicate or invalid project map entry'
        );
        $roots = [];
        foreach (get_object_vars($map) as $name => $path) {
            Native::require(
                preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', (string) $name) === 1
                && is_string($path) && str_starts_with($path, '/') && realpath($path) === $path && is_dir($path),
                'Invalid project slug or canonical path: '.$name
            );
            Native::require(!in_array($path, $roots, true), 'Conflicting slugs for the same canonical project: '.$path);
            Native::require(
                Native::registrations($path)[0]['path'] === $path,
                'Register the canonical Git root: '.$path
            );
            $roots[$name] = $path;
        }

        return $roots;
    }

    /**
     * Resolves the requested slug to the canonical checkout used for lifecycle actions
     */
    private static function root(string $installation, string $slug): string
    {
        $root = self::projects($installation)[$slug] ?? null;
        Native::require($root !== null, 'Unregistered project slug: '.$slug);

        return CheckoutSelection::main($root, $root);
    }

    /**
     * Uses the project's declared primary Compose identity, never the selection slug
     */
    private static function main(string $root): Installation
    {
        if (is_file($root.'/etc/local-tooling.json') || is_file($root.'/var/runtime/secrets/tooling.json')) {
            return IngressClient::target($root);
        }
        $name = basename($root);
        Native::require(
            preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $name) === 1,
            'Declare the primary Compose project in etc/local-tooling.json'
        );

        return new Installation($root, $root, CheckoutSelection::project($name.'-', $root, $root), null, false);
    }

    /**
     * Resolves a native assignment or creates the one vacant source slot for authorized work
     */
    private static function task(
        string $root,
        string $task,
        string $action,
        string $supplier,
        string|false $bound
    ): ?Installation {
        $name = strtolower($task);
        $expected = getenv('FIGHT_PROJECT_BRANCH');
        $base = in_array($action, ['worktree', 'up'], true) ? getenv('FIGHT_PROJECT_BASE_OID') : false;
        Native::require($base === false || preg_match('/^[a-f0-9]{40}$/D', $base) === 1, 'Invalid base OID');
        $restore = $action === 'worktree' && $expected !== false && $base !== false;
        $branch = $restore ? $expected : 'feature/'.$name;
        Native::require(self::taskBranch($branch, $name) && str_starts_with($branch, 'feature/'), 'Invalid branch');
        $reopening = $bound !== false && basename($bound) === basename($branch)
            && self::reopenedBranch($branch, $name);
        $slotName = $reopening ? basename($branch) : $name.($restore ? '-pr-'.substr($base, 0, 12) : '');
        $restoreSlots = [$root.'/.runs/worktrees/'.$slotName, WorktreeLayout::external($root).'/source/'.$slotName];
        $entries = Native::registrations($root);
        // Reconcile a lost response at either native slot, even if the layout declaration changed.
        $registeredSlots = $restore ? array_intersect($restoreSlots, array_column($entries, 'path')) : [];
        Native::require(count($registeredSlots) <= 1, 'Conflicting '.$task.' restoration slots');
        $slot = $bound ?: (reset($registeredSlots) ?: WorktreeLayout::allocationRoot($root, $root).'/'.$slotName);
        $byTask = array_values(array_filter($entries, static function (array $entry) use ($bound, $slot, $name): bool {
            if ($bound !== false) {
                return $entry['path'] === $bound;
            }

            return $entry['path'] === $slot || basename($entry['path']) === $name
                || self::taskBranch($entry['branch'], $name);
        }));
        if ($action === 'down') {
            $claims = $bound === false ? fn (string $path, string $ref): bool => self::taskBranch($ref, $name) : null;
            $locators = Installation::located($root, [$bound ?: $slot], $claims);
            foreach ($locators as $entry) {
                if (
                    self::taskBranch($entry['branch'], $name)
                    && !in_array($entry['path'], array_column($entries, 'path'), true)
                ) {
                    $byTask[] = $entry;
                }
            }
        }
        Native::require(count($byTask) <= 1, 'Conflicting '.$task.' assignments in '.$root);
        $entry = $byTask[0] ?? null;
        if ($entry !== null) {
            Native::require(
                $entry['path'] !== $root && ($expected === false || $expected === $entry['branch'])
                && self::taskBranch($entry['branch'], $name)
                && (!$restore || count(array_keys(array_column($entries, 'branch'), $branch, true)) === 1),
                'Selected slot has a different Git assignment: '.$entry['path']
            );
            $target = Installation::resolve($root, $entry['path'], teardown: $action === 'down');
            Native::require(
                !$restore || Native::text(['git', 'rev-parse', '--verify', 'HEAD'], $target->checkout) === $base,
                'Registered checkout head differs from the verified publication: '.$target->checkout
            );
            if ($target->hasRegisteredSource()) {
                self::record($target->checkout, $task);
            }

            return $target;
        }
        Native::require(
            $bound === false || $action === 'down' || ($restore && in_array($bound, $restoreSlots, true)),
            'Original checkout is not registered'
        );
        WorktreeLayout::requireSourceAbsent($slot);
        $refs = Native::lines(Native::text([
            'git', 'for-each-ref', '--format=%(refname:lstrip=2)', 'refs/heads'
        ], $root));
        $matches = array_values(array_filter($refs, static fn (string $ref): bool =>
            ($expected === false || $expected === $ref) && self::taskBranch($ref, $name)));
        if ($matches !== [] && !$restore) {
            Native::require(
                $action === 'down' && count($matches) === 1,
                'A matching local ref has no selected checkout or teardown locator; original assignment retained'
            );
            self::record($root, $task);
            ProjectRetirement::requireRetainedQaOnly($root, $supplier, $task, $matches[0], $slot);

            return null;
        }
        if ($action === 'down') {
            self::record($root, $task);

            return Installation::resolve($root, $slot, teardown: true);
        }
        Native::require(in_array($action, ['up', 'worktree'], true), 'No registered '.$task.' checkout in '.$root);
        foreach (['pre-switch', 'pre-start', 'post-start', 'post-switch'] as $phase) {
            Native::require(
                Native::query(['wt', 'hook', 'show', $phase, '--format=json'], $root) === [],
                'Qualify the project startup hook before allocating: '.$phase
            );
        }
        $oid = Native::text(['git', 'rev-parse', '--verify', ($base ?: 'HEAD').'^{commit}'], $root);
        $record = Native::text(['git', 'show', $oid.':planning/tasks/'.substr($task, 5).'-TASK.md'], $root);
        Native::require(self::recordId($record, $task), 'Committed allocation base has no matching TASK record');
        Native::require(
            !$restore || !in_array($branch, array_column($entries, 'branch'), true),
            'Restoration branch already has a checkout'
        );
        if ($matches !== []) {
            Native::require(
                Native::text(['git', 'rev-parse', '--verify', 'refs/heads/'.$branch], $root) === $oid,
                'Retained branch differs from the verified publication'
            );
        }
        [$exit] = Native::process([
            'wt', 'switch', ...($matches === [] ? ['--create', $branch, '--base', $oid] : [$branch]),
            '--path', $slot, '--no-cd'
        ], $root);
        Native::require($exit === 0, 'Worktrunk allocation incomplete (exit '.$exit.'); inspect '.$slot);
        $target = Installation::resolve($root, $slot);
        Native::require(
            ($target->registration['branch'] ?? null) === $branch
            && Native::text(['git', 'rev-parse', 'HEAD'], $slot) === $oid,
            'Unexpected Worktrunk allocation: '.$slot
        );

        return $target;
    }

    /**
     * Checks that the selected checkout contains the requested TASK record
     */
    private static function record(string $checkout, string $task): void
    {
        $path = $checkout.'/planning/tasks/'.substr($task, 5).'-TASK.md';
        Native::require(
            is_file($path) && realpath($path) === $path
            && self::recordId(Native::read($path), $task),
            'Missing matching TASK record: '.$path
        );
    }

    /**
     * Checks the TASK identity in the selected record
     */
    private static function recordId(string $record, string $task): bool
    {
        return preg_match('/^id: '.preg_quote($task, '/').'\r?$/m', $record) === 1;
    }

    /**
     * Matches an authorized successor branch for a reopened TASK
     */
    private static function reopenedBranch(string $branch, string $name): bool
    {
        return preg_match('~^feature/'.$name.'-after-pr-[1-9][0-9]*$~D', $branch) === 1;
    }

    /**
     * Matches only the established Work and human QA ref forms
     */
    private static function taskBranch(string $branch, string $name): bool
    {
        return $branch === 'feature/'.$name || str_starts_with($branch, 'feature/'.$name.'-')
            || preg_match('~^qa/'.$name.'/[a-f0-9]{40}$~D', $branch) === 1;
    }
}
