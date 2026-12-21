<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class ProjectRetirement
 *
 * Keeps guarded source removal separate from safe runtime shutdown
 */
final class ProjectRetirement
{
    /**
     * Resolves the selected binding without creating registry or checkout state
     *
     * @return array<string,mixed>
     */
    public static function lookup(string $supplier, Installation $target): array
    {
        [$availability] = DomainRetirement::inventory($supplier);
        if ($availability === 'missing' && getenv('FIGHT_INGRESS_SUPPLIER') === false) {
            [, , $id] = DomainBinding::native($target);
            Native::require($id === null, 'Original local domain registry missing for marked checkout');

            return ['state' => 'unenrolled', 'binding' => null];
        }

        return DomainBinding::lookup($supplier, $target, null);
    }

    /**
     * Removes an exact binding and finishes only delivered or QA-purpose source
     *
     * @phpstan-param list<string> $completed
     */
    public static function finish(string $supplier, Installation $target, string $task, array &$completed): void
    {
        $source = $target->hasRegisteredSource();
        if ($target->registration === null) {
            WorktreeLayout::requireSourceAbsent($target->checkout);
            Native::require(!Native::exists($target->state()), 'Unlocated runtime settings retained');
            $completed[] = 'already_absent';

            return;
        }
        $oid = self::removalOid($target, $task);
        Native::require(
            !$source || Native::text(['git', 'rev-parse', 'HEAD'], $target->checkout) === $oid,
            'Selected source no longer matches the retirement OID'
        );
        $planned = null;
        $saved = $target->state().'/domain-retirement.json';
        if (Native::exists($saved)) {
            Native::require(is_file($saved) && realpath($saved) === $saved, 'Invalid saved domain retirement path');
            $proof = json_decode(Native::read($saved), true, flags: JSON_THROW_ON_ERROR);
        } else {
            if (!$source) {
                $registry = DomainBinding::inventory($supplier);
                Native::require(
                    !isset($registry['projects'][$target->main]),
                    'Original enrolled checkout no longer registered; missing domain retirement proof'
                );
                self::remove($target, $task);
                $completed[] = 'source_retired';

                return;
            }
            $binding = self::lookup($supplier, $target)['binding'];
            if ($binding === null) {
                self::remove($target, $task);
                $completed[] = 'source_retired';

                return;
            }
            Native::require($binding['task'] === $task, 'Binding belongs to another TASK');
            $target->initializeTeardownLocator();
            $planned = DomainCommand::plan(
                $supplier,
                $target,
                null,
                null,
                false,
                true,
                null,
                null,
                null,
                report: false
            );
            $proof = $planned['retirement'];
            Native::writePrivate($saved, Native::json($proof)."\n", exclusive: true);
        }
        Native::require(
            DomainRetirement::valid($proof) && $proof['root'] === $target->main
            && $proof['checkout'] === $target->checkout && $proof['supplier'] === $supplier,
            'Saved retirement does not match original project and supplier'
        );
        $result = DomainRetirement::result($supplier, $proof);
        if ($source && $result['state'] === 'uncommitted') {
            $planned ??= DomainCommand::plan(
                $supplier,
                $target,
                null,
                null,
                false,
                true,
                null,
                null,
                null,
                report: false,
                originalRetirement: $proof
            );
            DomainCommand::apply($supplier, $planned['plan'], $proof);
        }
        $phase = $source ? 'registered' : 'removed';
        Native::require(
            DomainRetirement::result($supplier, $proof)['cleanup'] === $phase,
            'Registry cannot verify retirement of the original checkout'
        );
        $completed[] = 'binding_retired';
        DomainRetirement::guard($supplier, $proof, $phase, [
            PHP_BINARY, dirname(__DIR__).'/project.php', '--finish-guarded', $target->main,
            $target->checkout, $task, Native::json($proof)
        ]);
        $completed[] = 'source_retired';
    }

    /**
     * Runs as the synchronous child of the original supplier guard
     */
    public static function guarded(string $root, string $checkout, string $task, mixed $proof): int
    {
        Native::require(DomainRetirement::valid($proof) && $proof['root'] === $root && $proof['checkout'] === $checkout
            && is_resource($lock = @fopen('php://fd/3', 'r')), 'Original supplier guard required');
        // Keep the inherited descriptor open until the entire source effect returns.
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
     * Checks delivery or disposable QA evidence before source retirement
     */
    private static function remove(Installation $target, string $task): void
    {
        $target->verifyComposeDaemon();
        $oid = self::removalOid($target, $task);
        $pr = getenv('FIGHT_PROJECT_RETIRE_PR');
        $outcome = getenv('FIGHT_PROJECT_RETIRE_OUTCOME');
        if (is_string($pr) && is_string($outcome)) {
            WorktreeRemoval::finish($target->main, $target, $outcome, $oid, $pr, runtimeAlreadyDown: true);

            return;
        }
        WorktreeRemoval::remove($target->main, $target, $oid, prepareQaSource: static function (): void {
            // The shared guard still requires clean QA source and no ignored files.
        }, runtimeAlreadyDown: true);
    }

    /**
     * Requires the original checkout's delivery or QA identity before retiring a binding
     */
    private static function removalOid(Installation $target, string $task): string
    {
        $oid = getenv('FIGHT_PROJECT_RETIRE_OID') ?: '';
        Native::require(
            preg_match('/^[a-f0-9]{40}$/D', $oid) === 1,
            'Source retained: supply FIGHT_PROJECT_RETIRE_OID and the original delivery or QA evidence'
        );
        $pr = getenv('FIGHT_PROJECT_RETIRE_PR');
        $outcome = getenv('FIGHT_PROJECT_RETIRE_OUTCOME');
        Native::require(
            (is_string($pr) && is_string($outcome)) || ($pr === false && $outcome === false
            && ($target->registration['branch'] ?? null) === 'qa/'.strtolower($task).'/'.$oid),
            'Source retained: exact published delivery or matching disposable QA ref required'
        );

        return $oid;
    }
}
