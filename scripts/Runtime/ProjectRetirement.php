<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class ProjectRetirement
 *
 * Hands exact binding retirement and source removal to their native owners
 */
final class ProjectRetirement
{
    /**
     * Qualifies the selected binding without creating registry or checkout state
     *
     * @return array<string,mixed>
     */
    public static function lookup(string $supplier, Installation $target, ?string $task): array
    {
        $selection = DomainBinding::lookup(
            $supplier,
            $target,
            null,
            allowMissing: !self::explicitSupplier(),
            includeInstance: true
        );
        Native::require(($selection['binding']['task'] ?? $task) === $task, 'Binding belongs to another TASK');

        return $selection;
    }

    /**
     * Verifies an unchanged QA ref is all that remains without selecting a checkout for teardown
     */
    public static function requireRetainedQaOnly(
        string $root,
        string $supplier,
        string $task,
        string $branch,
        string $slot
    ): void {
        $oid = getenv('FIGHT_PROJECT_RETIRE_OID') ?: '';
        Native::require(
            preg_match('/^[a-f0-9]{40}$/D', $oid) === 1 && $branch === 'qa/'.strtolower($task).'/'.$oid
                && getenv('FIGHT_PROJECT_RETIRE_PR') === false && getenv('FIGHT_PROJECT_RETIRE_OUTCOME') === false
                && Native::text(['git', 'rev-parse', '--verify', 'refs/heads/'.$branch], $root) === $oid,
            'A matching local ref has no selected checkout or teardown locator; original assignment retained'
        );
        $slots = [$slot, ...WorktreeLayout::qaSlots($root, strtolower($task), $oid)];
        foreach (Native::registrations($root) as $entry) {
            Native::require(
                $entry['branch'] !== $branch && !in_array($entry['path'], $slots, true),
                'QA slot or ref has a registered owner: '.$entry['path']
            );
        }
        $registry = DomainBinding::inventory($supplier, required: self::explicitSupplier());
        $bindings = $registry['projects'][$root]['bindings'] ?? [];
        Native::require(!in_array($task, array_column($bindings, 'task'), true), 'Original TASK binding remains');
        foreach ($slots as $checkout) {
            WorktreeLayout::requireSourceAbsent($checkout);
            $target = new Installation($root, $checkout, Installation::project($root, $checkout), null, true);
            Native::require(
                !Native::exists($target->state()) && !Native::exists($target->cache()),
                'Unowned QA runtime settings retained: '.$checkout
            );
            Teardown::requireAbsent($target);
        }
    }

    /**
     * Removes only the exact binding and delivered or disposable QA source
     *
     * @phpstan-param list<string> $completed
     * @phpstan-param ?array<string,mixed> $selection
     */
    public static function finish(
        string $supplier,
        Installation $target,
        string $task,
        ?array $selection,
        array &$completed
    ): void {
        if ($target->registration === null) {
            WorktreeLayout::requireSourceAbsent($target->checkout);
            Native::require(!Native::exists($target->state()), 'Unlocated runtime settings retained');
            $completed[] = 'already_absent';

            return;
        }
        [$oid, $pr, $outcome] = self::evidence($target, $task);
        $saved = $target->state().'/domain-retirement.json';
        $proof = null;
        if (Native::exists($saved)) {
            Native::require(is_file($saved) && realpath($saved) === $saved, 'Invalid saved domain retirement path');
            $proof = json_decode(Native::read($saved), true, flags: JSON_THROW_ON_ERROR);
            Native::require(
                DomainRetirement::valid($proof) && $proof['root'] === $target->main
                    && $proof['checkout'] === $target->checkout && $proof['supplier'] === $supplier,
                'Saved retirement does not match the original project and supplier'
            );
        } elseif ($selection === null || $selection['binding'] === null) {
            Native::require(
                $selection !== null || !isset(DomainBinding::inventory($supplier)['projects'][$target->main]),
                'Original enrolled checkout no longer registered; missing domain retirement proof'
            );
            self::remove($target, $task);
            $completed[] = 'source_retired';

            return;
        }
        $state = $proof === null ? 'uncommitted' : DomainRetirement::result($supplier, $proof)['state'];
        if ($state === 'uncommitted') {
            Native::require(
                is_array($binding = $selection['binding'] ?? null)
                    && Native::text(['git', 'rev-parse', 'HEAD'], $target->checkout) === $oid,
                'Original binding retirement requires the selected source and OID'
            );
            if ($pr !== false && $outcome !== false) {
                WorktreeRemoval::delivery($outcome, $oid, $pr)(
                    $target->main,
                    $target->checkout,
                    'refs/heads/'.$target->registration['branch']
                );
            }
            $target->initializeTeardownLocator();
            $plan = DomainCommand::plan($supplier, $target, null, null, false, true, null, null, null, false, $proof);
            if ($proof === null) {
                $proof = $plan['retirement'];
                Native::require(
                    $proof['checkout_id'] === $binding['id'] && $proof['host'] === $binding['host'],
                    'Binding changed during teardown; retain its original assignment'
                );
                Native::writePrivate($saved, Native::json($proof)."\n", exclusive: true);
            }
            DomainCommand::apply($supplier, $plan['plan'], $proof);
        } else {
            Native::require($state === 'retired', 'Original binding retirement not verified: '.$state);
        }
        $completed[] = 'binding_retired';
        DomainRetirement::guard($supplier, $proof, $selection === null ? 'removed' : 'registered', [
            PHP_BINARY, dirname(__DIR__).'/project.php', '--finish-guarded', $target->main,
            $target->checkout, $task, Native::json($proof)
        ]);
        $completed[] = 'source_retired';
    }

    /**
     * Removes source within the supplier’s inherited writer lock
     */
    public static function guarded(string $root, string $checkout, string $task, mixed $proof): int
    {
        Native::require(DomainRetirement::valid($proof) && $proof['root'] === $root && $proof['checkout'] === $checkout
            && is_resource($lock = @fopen('php://fd/3', 'r')), 'Original supplier guard required');
        $target = Installation::resolve($root, $checkout, teardown: true);
        $phase = $target->hasRegisteredSource() ? 'registered' : 'removed';
        Native::require(
            DomainRetirement::result($proof['supplier'], $proof)['cleanup'] === $phase,
            'Original binding retirement no longer qualifies'
        );
        self::remove($target, $task);
        fclose($lock);

        return 0;
    }

    /**
     * Checks whether the original supplier requires an existing registry
     */
    private static function explicitSupplier(): bool
    {
        return getenv('FIGHT_INGRESS_SUPPLIER') !== false && getenv('FIGHT_PROJECT_IMPLICIT_SUPPLIER') !== '1';
    }

    /**
     * Uses the shared delivery or QA guard after checking the original engine
     */
    private static function remove(Installation $target, string $task): void
    {
        $target->verifyComposeDaemon();
        [$oid, $pr, $outcome] = self::evidence($target, $task);
        if ($pr !== false && $outcome !== false) {
            WorktreeRemoval::finish($target->main, $target, $outcome, $oid, $pr, runtimeAlreadyDown: true);
        } else {
            WorktreeRemoval::remove(
                $target->main,
                $target,
                $oid,
                prepareQaSource: static function (callable $recheckSource) use ($target): void {
                    if (Native::ignoredFiles($target->checkout) !== []) {
                        DependencyRetirement::retire($target, $recheckSource);
                    }
                },
                runtimeAlreadyDown: true
            );
        }
    }

    /**
     * Requires an original delivery or QA identity, never just a TASK selection
     *
     * @return array{string,string|false,string|false}
     */
    private static function evidence(Installation $target, string $task): array
    {
        $oid = getenv('FIGHT_PROJECT_RETIRE_OID') ?: '';
        $pr = getenv('FIGHT_PROJECT_RETIRE_PR');
        $outcome = getenv('FIGHT_PROJECT_RETIRE_OUTCOME');
        $qa = $pr === false && $outcome === false
            && ($target->registration['branch'] ?? null) === 'qa/'.strtolower($task).'/'.$oid;
        Native::require(
            preg_match('/^[a-f0-9]{40}$/D', $oid) === 1 && (($pr && $outcome) || $qa),
            'Source retained: supply the exact retirement OID with original delivery or disposable QA evidence'
        );

        return [$oid, $pr, $outcome];
    }
}
