<?php

declare(strict_types=1);

namespace Fight\HumanQa;

use Fight\Runtime\DependencyRetirement;
use Fight\Runtime\DomainBinding;
use Fight\Runtime\Ingress;
use Fight\Runtime\Installation;
use Fight\Runtime\Native;
use Fight\Runtime\SourceProtection;
use Fight\Runtime\Teardown;
use Fight\Runtime\WorktreeLayout;
use Fight\Runtime\WorktreeRemoval;
use RuntimeException;
use Throwable;

/**
 * Class Command
 *
 * Manages one fixed-revision human QA environment without changing role authority
 *
 * @phpstan-type Entry array{path: string|null, branch: string, task: string, revision: string, ref_revision?: string}
 */
final class Command
{
    private const string QA_REF = '~^qa/(task-[0-9]{5})/([a-f0-9]{40})$~D';
    private const string QA_SLUG = '/^qa-(task-[0-9]{5})-([a-f0-9]{40})$/D';

    private static bool $interrupted = false;
    private readonly string $main;

    /**
     * Constructs Command
     *
     * Resolves the canonical resource owner for the operator checkout
     */
    private function __construct(private readonly string $root)
    {
        $this->main = Installation::resolve($root)->main;
    }

    /**
     * Checks a pending signal between native effects, never racing cleanup with a child command
     */
    public static function checkInterruption(): void
    {
        pcntl_signal_dispatch();
        Native::require(!self::$interrupted, 'interrupted');
    }

    /**
     * Parses the existing QA commands and reports safe errors
     *
     * @phpstan-param list<string> $arguments
     */
    public static function run(string $root, array $arguments): int
    {
        $usage = "Usage: bin/qa {up TASK-NNNNN [--ref REVISION]|list|down SELECTOR}\n";
        if (
            $arguments === ['--help'] || $arguments === ['-h'] || (count($arguments) === 2
            && in_array($arguments[0], ['up', 'list', 'down'], true) && in_array($arguments[1], ['--help', '-h'], true))
        ) {
            echo $usage;

            return 0;
        }
        $action = array_shift($arguments);
        $task = $ref = null;
        if ($action === 'up') {
            while (($argument = array_shift($arguments)) !== null) {
                if ($ref === null && ($argument === '--ref' || str_starts_with($argument, '--ref='))) {
                    $ref = $argument === '--ref' ? (array_shift($arguments) ?? '') : substr($argument, 6);
                } elseif ($task === null && !str_starts_with($argument, '-')) {
                    $task = $argument;
                } else {
                    $task = null;
                    break;
                }
            }
        }
        $valid = match ($action) {
            'up' => $task !== null && $ref !== '',
            'list' => $arguments === [],
            'down' => count($arguments) === 1 && !str_starts_with($arguments[0], '-'),
            default => false,
        };
        if (!$valid) {
            fwrite(STDERR, $usage);

            return 2;
        }
        umask(0077);
        try {
            Native::require(function_exists('pcntl_signal'), 'Pinned host PHP lacks required signal handling');
            foreach ([SIGINT, SIGTERM] as $signal) {
                Native::require(pcntl_signal($signal, static function (): void {
                    self::$interrupted = true;
                }, restart_syscalls: false), 'Cannot register QA interruption handler');
            }
            $qa = new self($root);
            $exit = match ($action) {
                'up' => $qa->up((string) $task, $ref),
                'down' => $qa->serialize(fn (): int => $qa->down($arguments[0])),
                'list' => $qa->inventory(),
            };
            self::checkInterruption();

            return $exit;
        } catch (Throwable $error) {
            if (function_exists('pcntl_signal_dispatch')) {
                pcntl_signal_dispatch();
            }
            if (self::$interrupted) {
                fwrite(STDERR, "QA operation interrupted; inspect bin/qa list and retry exact down\n");

                return 130;
            }
            fwrite(STDERR, 'QA operation incomplete: '.self::diagnostic($error)."\n");

            return 1;
        }
    }

    /**
     * Writes one safe JSON record to the operator
     *
     * @phpstan-param array<string,mixed> $data
     */
    private static function output(array $data): void
    {
        echo Native::json($data)."\n";
        fflush(STDOUT);
    }

    /**
     * Returns a known safe diagnostic without captured child output
     */
    private static function diagnostic(Throwable $error): string
    {
        if ($error instanceof RuntimeException) {
            return $error->getMessage();
        }

        return 'native tooling/setup unavailable; inspect privately and use bin/qa list';
    }

    /**
     * Checks that only one checkout path claims each QA ref
     *
     * @phpstan-param array<int,Entry> $entries
     */
    private static function checkCompetingPaths(array $entries): void
    {
        $paths = [];
        foreach ($entries as $entry) {
            if ($entry['path'] === null) {
                continue;
            }
            $other = $paths[$entry['branch']] ?? null;
            Native::require($other === null, 'Competing QA paths: '.$other.' and '.$entry['path']);
            $paths[$entry['branch']] = $entry['path'];
        }
    }

    /**
     * Starts one environment or reuses its verified running state
     */
    private function up(string $task, ?string $ref): int
    {
        [$oid, $source] = Revision::select($this->root, $this->main, $task, $ref);

        return $this->serialize(function () use ($task, $oid, $source): int {
            $slug = strtolower($task);
            $entries = $this->environments(slots: $this->slots($slug, $oid), task: $slug);
            self::checkCompetingPaths($entries);
            $active = array_values(array_filter($entries, fn (array $entry): bool => !$this->checkRetired($entry)));
            Native::require(
                count($active) <= 1,
                'Ambiguous QA sessions: '.implode(', ', array_column($active, 'path'))
            );
            $entry = $active[0] ?? null;
            Native::require($entry === null || $entry['path'] !== null, 'QA ref changed; unique work retained');
            $checkout = $entry['path'] ?? $this->location($slug, $oid);
            $project = Installation::project($this->main, $checkout);
            self::output([
                'selected_revision' => $oid,
                'source'            => $source,
                'planned_checkout'  => $checkout,
                'project'           => $project
            ]);
            if ($entry !== null) {
                Native::require(
                    $entry['revision'] === $oid,
                    'A different QA revision exists; down its exact checkout before up'
                );
                $state = $this->state($entry);
                Native::require(
                    $state['status'] === 'running',
                    'Existing QA environment is stopped/partial; use its exact down command, then up'
                );
            } else {
                Revision::qualify($this->root, $oid);
                Revision::creationHooks($this->main);
                Ingress::ready($this->main);
                $enrolled = DomainBinding::inventory($this->main)['projects'][$this->main] ?? null;
                try {
                    Ingress::checkLeaf($this->main, $enrolled['namespace'] ?? $project.'.localhost');
                } catch (RuntimeException $error) {
                    $command = $this->shellCommand('https', ['setup', '--ingress', '--worktree', $checkout]);
                    throw new RuntimeException(
                        $error->getMessage().'; before allocation, prepare the exact leaf: '.$command,
                        previous: $error
                    );
                }
                $entry = [
                    'path'     => $checkout,
                    'branch'   => 'qa/'.$slug.'/'.$oid,
                    'task'     => $task,
                    'revision' => $oid
                ];
                $state = $this->create($entry, $project);
            }
            self::output($state + [
                'scenario'       => Scenario::path($this->installation($entry)),
                'scenario_state' => 'activate only a pending synthetic account; no password printed'
            ]);

            return 0;
        });
    }

    /**
     * Creates the exact QA worktree, keeping an interruption locator before the first native effect
     *
     * @phpstan-param Entry $entry
     * @return array<string,string|null>
     */
    private function create(array $entry, string $project): array
    {
        ['path' => $checkout, 'branch' => $branch, 'revision' => $oid, 'task' => $task] = $entry;
        Native::require($checkout !== null, 'Missing QA allocation path');
        $registration = ['path' => $checkout, 'branch' => $branch];
        $installation = new Installation($this->main, $checkout, $project, $registration, true);
        $hold = $this->vacancyHold(strtolower($task), $oid);
        Native::require($hold === null, $hold ?? '');
        $ref = Native::text([
            'git', 'for-each-ref', '--format=%(refname) %(objectname)', 'refs/heads/'.$branch
        ], $this->main);
        Native::require($ref === '' || $ref === 'refs/heads/'.$branch.' '.$oid, 'QA ref changed; unique work retained');
        self::checkInterruption();
        $installation->writeLocator();
        try {
            Native::run([
                'wt', 'switch', $branch, '--path', $checkout, '--no-cd', '--format=json',
                ...($ref === '' ? ['--create', '--base', $oid] : [])
            ], $this->main, capture: true);
            $this->checkSource($entry);
            Revision::qualify($checkout, $oid);
            Revision::creationHooks($checkout);
            $binding = DomainBinding::ensure($installation, $task, false);
            $installation->admitStorage();
            $installation->prepare($binding['host'] ?? $project.'.localhost', initialize: true);
            self::checkInterruption();
            Scenario::prepare($this->root, $installation);
            self::checkInterruption();
            $state = $this->state($entry);
            Native::require($state['status'] === 'running', 'Application/scenario readiness incomplete');
            self::checkInterruption();

            return $state;
        } catch (Throwable $error) {
            try {
                $this->dispose($entry);
            } catch (Throwable $hold) {
                fwrite(STDERR, 'Cleanup hold: '.self::diagnostic($hold).'; retry: '.$this->downCommand($checkout)."\n");
            }
            throw $error;
        }
    }

    /**
     * Lists native QA registrations, interruption locators and retained refs
     *
     * @phpstan-param list<string>|null $slots
     * @return list<Entry>
     */
    private function environments(?string $branch = null, ?array $slots = null, ?string $task = null): array
    {
        $claims = $task === null ? null : fn (string $path, string $ref): bool => $this->claimsTask($path, $ref, $task);
        $entries = [];
        foreach (Native::registrations($this->main) as $entry) {
            if (
                ($branch !== null && $entry['branch'] !== $branch)
                || ($claims !== null && !$claims($entry['path'], $entry['branch']))
            ) {
                continue;
            }
            if (preg_match(self::QA_REF, $entry['branch'], $match) === 1) {
                Native::require(
                    ($task === null || $match[1] === $task) && $this->known($entry['path'], $match[1], $match[2]),
                    'QA ref registered at an unexpected path; inspect ownership'
                );
                if ($task !== null) {
                    $slots = [...($slots ?? []), ...$this->slots($match[1], $match[2])];
                }
                $entries[$entry['path']] = $entry + ['task' => strtoupper($match[1]), 'revision' => $match[2]];
            } else {
                Native::require($claims === null, 'QA checkout has a different registered owner: '.$entry['path']);
            }
        }
        $refs = [];
        $prefix = 'refs/heads/qa/'.($task === null ? '' : $task.'/');
        $rows = Native::lines(Native::text(['git', 'for-each-ref', '--format=%(refname:short) %(objectname)',
            $prefix], $this->main));
        foreach ($rows as $row) {
            [$ref, $actual] = explode(' ', $row, 2);
            if ($branch !== null && $ref !== $branch) {
                continue;
            }
            Native::require(
                preg_match(self::QA_REF, $ref, $match) === 1,
                'Unknown QA-purpose ref; inspect native Git inventory'
            );
            if ($task !== null) {
                $slots = [...($slots ?? []), ...$this->slots($match[1], $match[2])];
            }
            $refs[$ref] = [
                'path'         => null,
                'branch'       => $ref,
                'task'         => strtoupper($match[1]),
                'revision'     => $match[2],
                'ref_revision' => $actual
            ];
        }
        if ($slots !== null) {
            $this->checkSlotState($slots);
        }
        foreach (Installation::located($this->main, $slots, $claims) as $entry) {
            $checkout = $entry['path'];
            if (preg_match(self::QA_REF, $entry['branch'], $match) === 1) {
                Native::require(
                    ($task === null || $match[1] === $task) && $this->known($checkout, $match[1], $match[2])
                    && ($entries[$checkout]['branch'] ?? $entry['branch']) === $entry['branch'],
                    'Invalid or competing QA teardown locator: '.$checkout
                );
                $entries[$checkout] ??= $entry + ['task' => strtoupper($match[1]), 'revision' => $match[2]];
            } else {
                Native::require($claims === null, 'QA slot has a different teardown locator: '.$checkout);
            }
        }
        $branches = array_column($entries, 'branch', 'branch');

        return [...array_values($entries), ...array_values(array_diff_key($refs, $branches))];
    }

    /**
     * Checks for a possible claim before qualifying its registration or locator
     */
    private function claimsTask(string $path, string $branch, string $task): bool
    {
        return str_starts_with($branch, 'qa/'.$task.'/')
            || (preg_match(self::QA_SLUG, basename($path), $match) === 1 && $match[1] === $task
                && in_array($path, $this->slots($task, $match[2]), true));
    }

    /**
     * Checks whether an unchanged retained ref is free of unowned residue
     *
     * @phpstan-param Entry $entry
     */
    private function checkRetired(array $entry): bool
    {
        if (($entry['ref_revision'] ?? null) !== $entry['revision']) {
            return false;
        }
        $hold = $this->vacancyHold(strtolower($entry['task']), $entry['revision']);
        Native::require($hold === null, $hold ?? '');

        return true;
    }

    /**
     * Finds the first evidence that a fixed QA slot is not vacant without claiming it
     */
    private function vacancyHold(string $task, string $oid): ?string
    {
        $slots = $this->slots($task, $oid);
        $branch = 'qa/'.$task.'/'.$oid;
        foreach (Native::registrations($this->main) as $native) {
            if ($native['branch'] === $branch || in_array($native['path'], $slots, true)) {
                return 'QA slot or ref already has a registered owner: '.$native['path'];
            }
        }
        foreach ($slots as $checkout) {
            WorktreeLayout::check($checkout);
            $installation = new Installation(
                $this->main,
                $checkout,
                Installation::project($this->main, $checkout),
                null,
                true
            );
            foreach ([$checkout, $installation->state(), $installation->cache()] as $path) {
                if (Native::exists($path)) {
                    return 'Unowned QA path retained: '.$path;
                }
            }
            if (!$this->runtimeAbsent($installation)) {
                return 'Unowned QA native resources retained: '.$installation->project.' ('.$checkout.')';
            }
        }

        return null;
    }

    /**
     * Checks native project resources including local tags and the optional builder
     */
    private function runtimeAbsent(Installation $installation): bool
    {
        $project = $installation->project;
        foreach (['containers', 'volumes', 'networks'] as $kind) {
            if (Native::ids($this->main, $kind, $project) !== []) {
                return false;
            }
        }

        return Teardown::tags($installation) === [] && !in_array($project, Native::lines(Native::text(
            ['docker', 'buildx', 'ls', '--format', '{{.Name}}'],
            $this->main
        )), true) && Native::text([
            'docker', 'volume', 'ls', '-q', '--filter', 'name=^buildx_buildkit_'.$project.'0_state$'
        ], $this->main) === '';
    }

    /**
     * Reports readiness only after native service, exact source, fixture and HTTPS checks
     *
     * @phpstan-param Entry $entry
     * @return array<string,string|null>
     */
    private function state(array $entry): array
    {
        if ($entry['path'] === null) {
            $hold = 'QA ref changed; unique work retained';
            if (($entry['ref_revision'] ?? null) === $entry['revision']) {
                $hold = $this->vacancyHold(strtolower($entry['task']), $entry['revision']);
            }

            return [
                'task'            => $entry['task'],
                'revision'        => $entry['revision'],
                'actual_revision' => $entry['ref_revision'] ?? null,
                'checkout'        => null,
                'project'         => null,
                'status'          => $hold === null ? 'stopped (retained ref only)' : 'partial',
                'url'             => null,
                'down'            => null,
                'hold'            => $hold
            ];
        }
        $installation = $this->installation($entry);
        $checkout = $entry['path'];
        $ids = Native::ids($this->main, 'containers', $installation->project);
        $containers = $ids === [] ? [] : Native::query(['docker', 'inspect', ...$ids], $this->main);
        $services = [];
        $running = $healthy = [];
        foreach ($containers as $container) {
            $service = $container['Config']['Labels']['com.docker.compose.service'] ?? '';
            $services[] = $service;
            $running[] = $container['State']['Running'] === true;
            $healthy[] = $container['State']['Running'] === true
                && ($container['State']['Health']['Status'] ?? 'healthy') === 'healthy';
        }
        $required = ['web', 'https', 'https_php', 'postgres', 'postgres_test', 'mailcatcher'];
        $complete = array_diff($required, $services) === [] && !in_array(false, $healthy, true);
        $registered = in_array(
            ['path' => $checkout, 'branch' => $entry['branch']],
            Native::registrations($this->main),
            true
        );
        $actual = is_dir($checkout) ? Native::text(['git', 'rev-parse', 'HEAD'], $checkout) : null;
        $page = Scenario::path($installation);
        $ready = $registered && $actual === $entry['revision'] && is_file($page) && !is_link($page)
            && Native::canonical($page) === $page && (fileperms($page) & 0777) === 0600;
        $status = !$ready || in_array(true, $running, true) ? 'partial' : 'stopped';
        $url = null;
        if ($complete && $ready) {
            Ingress::ready($this->main);
            $host = Scenario::host($installation);
            Ingress::live($this->main, $host, retry: false);
            $connection = DomainBinding::namespace($host) === null ? ['--resolve', $host.':443:127.0.0.1'] : [];
            foreach (['invitation_activation', 'login'] as $form) {
                Native::text([
                    'curl', '--noproxy', '*', '--fail', '--silent', '--show-error', '--connect-timeout', '3',
                    '--max-time', '10', ...$connection,
                    '--output', '/dev/null', 'https://'.$host.'/api/v1/validations/'.$form
                ], $this->main);
            }
            $status = 'running';
            $url = 'https://'.$host;
        }

        return [
            'task'            => $entry['task'],
            'revision'        => $entry['revision'],
            'actual_revision' => $actual,
            'checkout'        => $checkout,
            'project'         => $installation->project,
            'status'          => $status,
            'url'             => $url,
            'down'            => $this->downCommand($checkout)
        ];
    }

    /**
     * Lists without creating a lock or modifying any environment
     */
    private function inventory(): int
    {
        $entries = $this->environments();
        self::checkCompetingPaths($entries);
        foreach ($entries as $entry) {
            $this->checkSlotState($this->slots(strtolower($entry['task']), $entry['revision']));
        }
        $inventory = 'available';
        try {
            Native::text(['docker', 'info', '--format', '{{.ID}}'], $this->main);
        } catch (RuntimeException) {
            $inventory = 'unavailable';
        }
        $rows = [];
        foreach ($entries as $entry) {
            if ($inventory !== 'unavailable') {
                try {
                    $rows[] = $this->state($entry);
                    continue;
                } catch (Throwable $error) {
                    $inventory = 'incomplete';
                    fwrite(STDERR, 'QA inventory incomplete: '.self::diagnostic($error)."\n");
                }
            }
            $rows[] = [
                'task'     => $entry['task'],
                'revision' => $entry['revision'],
                'checkout' => $entry['path'],
                'status'   => 'unavailable',
                'url'      => null,
                'down'     => $entry['path'] === null ? null : $this->downCommand($entry['path'])
            ];
        }
        self::output(['inventory' => $inventory, 'environments' => $rows]);

        return $inventory === 'available' ? 0 : 1;
    }

    /**
     * Resolves a matching QA entry or an exact original absolute QA path
     */
    private function down(string $selector): int
    {
        $requested = null;
        if (str_starts_with($selector, '/')) {
            Native::require(
                preg_match(self::QA_SLUG, basename($selector), $match) === 1
                && $this->known($selector, $match[1], $match[2]),
                'No matching QA environment; use the exact original QA checkout path'
            );
            $branch = 'qa/'.$match[1].'/'.$match[2];
            $requested = [
                'path'     => $selector,
                'task'     => strtoupper($match[1]),
                'revision' => $match[2],
                'branch'   => $branch
            ];
            $entries = $this->environments($branch, $this->slots($match[1], $match[2]));
        } else {
            $entries = $this->environments();
        }
        $matches = array_values(array_filter($entries, static fn (array $entry): bool => in_array(
            $selector,
            [$entry['path'], $entry['branch'], $entry['task'], $entry['revision'],
                $entry['path'] === null ? null : basename($entry['path'])],
            true
        )));
        Native::require(
            count($matches) <= 1,
            'Ambiguous QA selector; matches: '.implode(', ', array_map(
                static fn (array $entry): string => $entry['path'] ?? $entry['branch'],
                $matches
            ))
        );
        $entry = $matches[0] ?? $requested;
        Native::require(
            $entry !== null && $entry['path'] !== null,
            'No matching QA checkout; use the exact original QA checkout path'
        );
        $branch = $entry['branch'];
        self::checkCompetingPaths(array_filter(
            $entries,
            static fn (array $item): bool => $item['branch'] === $branch
        ));

        if ($requested === null) {
            $this->checkSlotState($this->slots(strtolower($entry['task']), $entry['revision']));
        }

        foreach ($entries as $candidate) {
            if ($candidate['branch'] === $branch && isset($candidate['ref_revision'])) {
                $this->checkRetired($candidate);
                break;
            }
        }

        return $this->dispose($entry);
    }

    /**
     * Removes runtime first, then retires eligible dependencies and guarded source
     *
     * @phpstan-param Entry $entry
     */
    private function dispose(array $entry): int
    {
        $installation = $this->installation($entry, teardown: true);
        $checkout = $installation->checkout;
        $cache = $installation->cache();
        if ($installation->registration === null) {
            Native::require(!Native::exists($cache), 'Unowned QA execution cache retained; refusing teardown');
            Native::require(!Native::exists($checkout) && !Native::exists($installation->state())
                && $this->runtimeAbsent($installation), 'Unowned QA path or resources; refusing teardown');

            return WorktreeRemoval::remove($this->main, $installation, $entry['revision'], qaRevision: true);
        }
        clearstatcache(true);
        $originalSource = @lstat($checkout);
        Native::require(Teardown::down($installation) === 0, 'Docker teardown incomplete; source retained');
        $checkSource = function () use ($installation, $entry, $checkout, $originalSource): void {
            $installation->verifyTeardownIdentity();
            if (!is_array($originalSource)) {
                WorktreeLayout::requireSourceAbsent($checkout);

                return;
            }
            $installation->verifyLinkedCheckout();
            $this->checkSource($entry);
            clearstatcache(true);
            $current = @lstat($checkout);
            Native::require(
                is_array($current) && $current['dev'] === $originalSource['dev']
                && $current['ino'] === $originalSource['ino'],
                'QA source identity changed; cache and source retained'
            );
        };
        $checkSource();
        if (is_array($originalSource)) {
            DependencyRetirement::retire($installation, $checkSource);
            DomainBinding::locked($this->main, function () use ($installation, $entry, $checkSource): void {
                $checkSource();
                $data = DomainBinding::inventory($this->main);
                $project = $data['projects'][$this->main] ?? null;
                if ($project === null || DomainBinding::native($installation)[2] === null) {
                    return;
                }
                $binding = DomainBinding::current($installation);
                if ($binding !== null) {
                    Native::require($binding['task'] === $entry['task'], 'QA domain binding has a different owner');
                    $checkSource();
                    DomainBinding::persist($this->main, $data, $installation, $project['namespace'], null);
                }
            });
        }
        // Retire the cache before removal discards its ownership and retry locator.
        if (Native::exists($cache)) {
            SourceProtection::checkHostConsumers($this->main, $cache);
            SourceProtection::checkBindConsumers($this->main, $cache);
            Teardown::requireAbsent($installation);
            $checkSource();
            Native::removeDirectory($cache);
        }

        return WorktreeRemoval::remove($this->main, $installation, $entry['revision'], qaRevision: true);
    }

    /**
     * Checks live registration, commit and clean source before source effects
     *
     * @phpstan-param Entry $entry
     */
    private function checkSource(array $entry): void
    {
        $checkout = $entry['path'];
        Native::require($checkout !== null, 'Missing QA source path');
        $registration = ['path' => $checkout, 'branch' => $entry['branch']];
        Native::require(
            in_array($registration, Native::registrations($this->main), true)
            && Native::text(['git', 'rev-parse', 'HEAD'], $checkout) === $entry['revision']
            && Native::text(['git', 'status', '--porcelain', '--untracked-files=all'], $checkout) === '',
            'Missing, dirty or changed QA source; source/dependencies retained'
        );
    }

    /**
     * Resolves the exact QA-selected project and rejects conflicting registrations or locators
     *
     * @phpstan-param Entry $entry
     */
    private function installation(array $entry, bool $teardown = false): Installation
    {
        $checkout = $entry['path'];
        Native::require(
            $checkout !== null && $this->known($checkout, strtolower($entry['task']), $entry['revision']),
            'QA checkout alias refused'
        );
        $installation = Installation::resolve($this->main, $checkout, removed: true, teardown: $teardown);
        Native::require(
            $installation->checkout === $checkout
            && ($installation->registration === null || $installation->registration['branch'] === $entry['branch']),
            'QA path has a different owner; refusing operation'
        );

        return $installation;
    }

    /**
     * Serializes up and down with an operating-system lock, not a process record
     */
    private function serialize(callable $operation): int
    {
        $directory = $this->main.'/var/worktrees';
        Native::require(Native::canonical($directory) === $directory, 'Aliased runtime state refused');
        Native::mkdir($directory);
        $path = $directory.'/.qa.lock';
        Native::require(!Native::exists($path) || (!is_link($path) && is_file($path)), 'Unsafe QA lock refused');
        $lock = @fopen($path, 'c+b');
        Native::require(is_resource($lock), 'Cannot open QA lock');
        try {
            clearstatcache(true, $path);
            $opened = fstat($lock);
            $named = lstat($path);
            Native::require(is_array($opened) && is_array($named) && ($named['mode'] & 0170000) === 0100000
                && $opened['ino'] === $named['ino'] && $opened['dev'] === $named['dev'], 'Unsafe QA lock refused');
            Native::require(flock($lock, LOCK_EX), 'Cannot acquire QA lock');
            self::checkInterruption();

            return $operation();
        } finally {
            fclose($lock);
        }
    }

    /**
     * Builds a fresh QA checkout path
     */
    private function location(string $task, string $oid): string
    {
        return WorktreeLayout::allocationRoot($this->main, $this->root).'/qa-'.$task.'-'.$oid;
    }

    /**
     * Checks exact current and former QA paths without relocating existing checkouts
     */
    private function known(string $checkout, string $task, string $oid): bool
    {
        if (!in_array($checkout, $this->slots($task, $oid), true)) {
            return false;
        }
        WorktreeLayout::check($checkout);

        return true;
    }

    /**
     * Lists every legal owner path for one QA-purpose ref
     *
     * @return list<string>
     */
    private function slots(string $task, string $oid): array
    {
        $slug = 'qa-'.$task.'-'.$oid;

        return [
            $this->main.'/.runs/worktrees/'.$slug,
            dirname($this->main).'/.worktrees/'.$slug,
            WorktreeLayout::external($this->main).'/source/'.$slug
        ];
    }

    /**
     * Checks for competing runtime state even when neither root has a locator
     *
     * @phpstan-param list<string> $slots
     */
    private function checkSlotState(array $slots): void
    {
        foreach (array_unique($slots) as $checkout) {
            WorktreeLayout::state($this->main, $checkout, Installation::project($this->main, $checkout));
        }
    }

    /**
     * Formats an exact retry command for the operator
     */
    private function downCommand(string $checkout): string
    {
        return $this->shellCommand('qa', ['down', $checkout]);
    }

    /**
     * Formats an operator command for display only
     *
     * @phpstan-param list<string> $arguments
     */
    private function shellCommand(string $command, array $arguments): string
    {
        return implode(' ', array_map(escapeshellarg(...), [$this->root.'/bin/'.$command, ...$arguments]));
    }
}
