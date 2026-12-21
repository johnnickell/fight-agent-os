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
     * Runs one action and reports its exact target and completed effects
     *
     * @phpstan-param list<string> $args
     */
    public static function run(string $source, array $args): int
    {
        [$slug, $action, $selector] = array_pad($args, 3, '');
        $main = $selector === '--main';
        Native::require(
            count($args) === 3 && in_array($action, ['worktree', 'up', 'status', 'logs', 'stop', 'down'], true)
            && ($main ? $action !== 'worktree' : preg_match('/^TASK-\d{5}$/D', $selector) === 1),
            'Use project SLUG {worktree|up|status|logs|stop|down} {TASK-NNNNN|--main}'
        );
        $provider = Native::registrations($source)[0]['path'];
        $installation = getenv('FIGHT_PROJECT_INSTALLATION') ?: $provider;
        $root = self::root($installation, $slug);
        $task = $main ? null : $selector;
        $firstParty = $root === $provider;
        $supplier = $firstParty ? $root : (getenv('FIGHT_INGRESS_SUPPLIER') ?: $installation);
        $target = $task === null ? self::main($root, $firstParty) : self::task($root, $task, $action);
        $compose = new ProjectCompose($target, $firstParty);
        $result = [
            'slug'            => $slug,
            'task'            => $task,
            'action'          => $action,
            'checkout'        => $target->checkout,
            'compose_project' => $target->project
        ];
        $completed = [];
        try {
            if ($task !== null && in_array($action, ['stop', 'down'], true) && $target->hasRegisteredSource()) {
                [$availability] = DomainRetirement::inventory($supplier);
                if (in_array($availability, ['available', 'legacy'], true)) {
                    $binding = DomainBinding::lookup($supplier, $target, null)['binding'];
                    Native::require(($binding['task'] ?? $task) === $task, 'Binding belongs to another TASK');
                }
            }
            if ($action === 'worktree') {
                $completed[] = 'checkout_ready';
            } elseif ($action === 'down' && $task !== null) {
                $caller = getenv('FIGHT_PROJECT_CALLER') ?: getcwd();
                Native::require(
                    is_string($caller) && !Native::beneath($caller, $target->checkout),
                    'Run down from outside the selected worktree'
                );
                $compose->down();
                $completed[] = 'runtime_absent';
                ProjectRetirement::finish($supplier, $target, $task, $completed);
            } else {
                $result += $compose->act($supplier, $task, $action, $completed);
            }
        } finally {
            echo Native::json($result + ['completed' => $completed])."\n";
        }

        return 0;
    }

    /**
     * Reads the machine-local slug map and qualifies a single canonical Git registration
     */
    private static function root(string $installation, string $slug): string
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
        $root = $roots[$slug] ?? null;
        Native::require($root !== null, 'Unregistered project slug: '.$slug);

        return CheckoutSelection::main($root, $root);
    }

    /**
     * Uses the project's declared primary Compose identity, never the selection slug
     */
    private static function main(string $root, bool $firstParty): Installation
    {
        if ($firstParty || Native::exists($root.'/etc/local-tooling.json')) {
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
    private static function task(string $root, string $task, string $action): Installation
    {
        $name = strtolower($task);
        $branch = 'feature/'.$name;
        $slot = WorktreeLayout::allocationRoot($root, $root).'/'.$name;
        $entries = Native::registrations($root);
        $byTask = array_values(array_filter($entries, static fn (array $entry): bool =>
            $entry['path'] === $slot || basename($entry['path']) === $name
            || self::taskBranch($entry['branch'], $name)));
        if ($action === 'down') {
            foreach (Installation::located($root) as $entry) {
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
                $entry['path'] !== $root && self::taskBranch($entry['branch'], $name),
                'Selected slot has a different Git assignment: '.$entry['path']
            );
            $target = Installation::resolve($root, $entry['path'], teardown: $action === 'down');
            if ($target->hasRegisteredSource()) {
                self::record($target->checkout, $task);
            }

            return $target;
        }
        self::record($root, $task);
        WorktreeLayout::requireSourceAbsent($slot);
        $refs = Native::lines(Native::text([
            'git', 'for-each-ref', '--format=%(refname:lstrip=2)', 'refs/heads'
        ], $root));
        Native::require(
            !array_any($refs, static fn (string $ref): bool => self::taskBranch($ref, $name)),
            'A matching local ref has no selected checkout or teardown locator; original assignment retained'
        );
        if ($action === 'down') {
            return Installation::resolve($root, $slot, teardown: true);
        }
        Native::require(in_array($action, ['up', 'worktree'], true), 'No registered '.$task.' checkout in '.$root);
        foreach (['pre-switch', 'pre-start', 'post-start', 'post-switch'] as $phase) {
            Native::require(
                Native::query(['wt', 'hook', 'show', $phase, '--format=json'], $root) === [],
                'Qualify the project startup hook before allocating: '.$phase
            );
        }
        $oid = Native::text(['git', 'rev-parse', 'HEAD'], $root);
        $record = Native::text(['git', 'show', $oid.':planning/tasks/'.substr($task, 5).'-TASK.md'], $root);
        Native::require(self::recordId($record, $task), 'Committed allocation base has no matching TASK record');
        [$exit] = Native::process(
            ['wt', 'switch', '--create', $branch, '--base', $oid, '--path', $slot, '--no-cd'],
            $root
        );
        Native::require($exit === 0, 'Worktrunk allocation incomplete (exit '.$exit.'); inspect '.$slot);
        $target = Installation::resolve($root, $slot);
        Native::require(
            ($target->registration['branch'] ?? null) === $branch
            && Native::text(['git', 'rev-parse', 'HEAD'], $slot) === $oid,
            'Unexpected Worktrunk allocation: '.$slot
        );
        self::record($slot, $task);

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
     * Matches only the established Work and human QA ref forms
     */
    private static function taskBranch(string $branch, string $name): bool
    {
        return $branch === 'feature/'.$name || str_starts_with($branch, 'feature/'.$name.'-')
            || preg_match('~^qa/'.$name.'/[a-f0-9]{40}$~D', $branch) === 1;
    }
}
