<?php

declare(strict_types=1);

namespace Fight\Runtime;

use Fight\Tooling\MountGuard;
use Fight\Tooling\Provider;
use JsonException;
use RuntimeException;

/**
 * Class Recovery
 *
 * Keeps one private, replaceable recovery record per isolated allocation
 *
 * @phpstan-type ObservedObject array{kind:'containers'|'networks'|'volumes'|'image_tags',
 *     id:string, identity:string, mounts?:list<array{mixed,mixed,mixed}>, driver?:mixed, changed?:bool}
 * @phpstan-type Inventory array<string,ObservedObject>
 * @phpstan-type Operation 'compose-build'|'compose-start'|'compose-remove'|'docker-build'|'docker-run'
 * @phpstan-type StorageLabels array<string,array<string,?string>>
 * @phpstan-type ComposeBuildSelection array{services:list<string>,runtimeDependencies?:bool,withDependencies?:bool}
 * @phpstan-type CleanupResult array{project:string,complete:bool,removed:array<string,int>,
 *     failures:list<string>,recovery:string}
 */
final class Recovery
{
    public const LABEL = 'io.fight.allocation';

    private const BUILD_LABEL = 'io.fight.build-change';
    private const RUN_LABEL = 'io.fight.run-change';
    private const STORAGE_LABEL = 'io.fight.compose-change';

    private readonly string $directory;
    /** @var array{int,int}|null */
    private ?array $identity = null;
    private ?string $bytes = null;
    /** @var array{int,int}|null */
    private ?array $fileIdentity = null;

    /**
     * Constructs Recovery
     */
    private function __construct(private readonly Installation $installation)
    {
        $account = posix_getpwuid(posix_getuid());
        $home = $account['dir'] ?? '';
        Native::require($home !== '' && $home !== '/', 'Native account home unavailable for runtime recovery');
        $root = $home.'/.fight-runtime-recovery';
        foreach ([$installation->main, $installation->checkout, $installation->state()] as $path) {
            Native::require(!Native::beneath($root, $path), 'Recovery store overlaps the installation');
        }
        $this->directory = $root.'/'.hash('sha256', $installation->main."\0".$installation->checkout);
    }

    /**
     * Reads and reconciles a saved record without creating or changing state
     *
     * @phpstan-return array{version: 1, phase: string, resources: Inventory}|null
     */
    public static function inspect(Installation $installation): ?array
    {
        return self::access($installation, false, static function (self $store, ?array $record): ?array {
            if ($record === null) {
                return null;
            }
            $resources = $store->reconcile($record);

            return ['version' => $record['version'], 'phase' => $record['phase'], 'resources' => $resources];
        });
    }

    /**
     * Registers an empty allocation before generating configuration or starting Docker resources
     */
    public static function register(Installation $installation, callable $prepare): void
    {
        $register = static function (self $store, ?array $record) use ($prepare): bool {
            if ($record === null) {
                if (!$store->canRegister()) {
                    return false;
                }
                $record = $store->initial();
            }
            Native::require($record['phase'] !== 'cleanup', 'Resume the selected down before starting this allocation');
            $record['resources'] = $store->reconcile($record);
            $store->clearChange($record);
            $record['phase'] = 'preparing';
            $store->save($record);
            $prepare($record['allocation']);
            $record['resources'] = $store->reconcile($record);
            $record['phase'] = 'ready';
            $store->save($record);

            return true;
        };
        if (!self::access($installation, true, $register, static fn (self $store): bool => $store->canRegister())) {
            $prepare(null);
        }
    }

    /**
     * Records intent and live observations around an authorized Docker effect
     *
     * Standalone tooling builds require a recovery allocation even before application setup.
     *
     * @phpstan-param Operation $operation
     * @phpstan-param callable(?string, list<string>): mixed $effect
     * @phpstan-param list<string> $tags Explicit direct-build destinations
     * @phpstan-param list<string> $composeOptions Global options of the actual Compose command
     * @phpstan-param ComposeBuildSelection|null $composeBuild Selection for the read-only build plan, if supported
     */
    public static function change(
        Installation $installation,
        string $operation,
        callable $effect,
        array $tags = [],
        array $composeOptions = [],
        ?array $composeBuild = null,
        bool $registerBuild = false
    ): mixed {
        if (!$installation->isolated) {
            return $effect(null, []);
        }

        $change = static function (
            self $store,
            ?array $record
        ) use (
            $effect,
            $operation,
            $tags,
            $composeOptions,
            $composeBuild,
            $registerBuild
        ): mixed {
            if ($record === null && $registerBuild) {
                $state = $store->installation->state();
                Native::require(
                    !Native::exists($state.'/output'),
                    'Restore the original recovery record before standalone setup with surviving output'
                );
                Native::require($store->canRegister(), 'Retire the original legacy allocation before standalone setup');
                Native::require(
                    !Native::exists($state.'/allocation.json') && !Native::exists($state.'/task.env'),
                    'Run bin/runtime setup to register this retired application allocation before standalone setup'
                );
                $store->installation->verifyLinkedCheckout();
                $store->installation->writeLocator(recovery: true);
                $record = $store->initial();
                $record['phase'] = 'ready';
            }
            if ($record === null) {
                $store->inventory(null);
                Native::require(
                    !Native::exists($store->installation->state().'/allocation.json'),
                    'Run bin/runtime setup to register this retired allocation before changing it'
                );

                return $effect(null, []);
            }
            Native::require($record['phase'] !== 'cleanup', 'Resume the selected down before changing this allocation');
            Native::require($record['phase'] !== 'preparing', 'Resume bin/runtime setup for the original allocation');
            $storageLabels = $operation === 'compose-start' ? [] : null;
            $record['resources'] = $store->reconcile($record, $storageLabels);
            $store->clearChange($record);
            $record['operation'] = $operation;
            $arguments = [];
            $fragment = [];
            $change = bin2hex(random_bytes(16));
            if ($operation === 'compose-build' || $operation === 'compose-start') {
                $record['compose_change'] = $change;
                $fragment = $store->composeFragment($record['allocation'], $change, $storageLabels);
                if ($composeBuild !== null) {
                    $record['build_tags'] = $store->composeBuildTags($fragment, $composeOptions, $composeBuild);
                }
            } elseif ($operation === 'docker-build') {
                $record['build_tags'] = [$change => $store->localTags($tags)];
                $arguments = ['--label', self::BUILD_LABEL.'='.$change];
            } elseif ($operation === 'docker-run') {
                $record['run_change'] = $change;
                $arguments = ['--label', self::RUN_LABEL.'='.$change];
            } else {
                $store->installation->recoveryDeclarations($record['allocation']);
            }
            $record['phase'] = 'changing';
            $store->save($record);
            $proof = $store->composeProof($record);
            if ($proof !== null) {
                $store->writeComposeProof($proof, $fragment === [] ? '{}' : Native::json($fragment));
                $arguments = ['--file', $proof];
            }
            try {
                $result = $effect($record['allocation'], $arguments);
            } finally {
                $store->clearChange($record, forget: false);
            }
            if (!is_int($result) || $result === 0) {
                $record['resources'] = $store->reconcile($record);
                $store->clearChange($record);
                $record['phase'] = 'ready';
                $store->save($record);
            }

            return $result;
        };

        return self::access($installation, true, $change, $registerBuild ? static fn (): bool => true : null);
    }

    /**
     * Persists cleanup intent before native effects and clears it only after verified completion
     *
     * @phpstan-param callable(Inventory, callable(): Inventory, array{int,int}|false|null): CleanupResult $effect
     * @phpstan-param callable(Inventory, callable(): Inventory, string): CleanupResult $legacyDocker
     * @phpstan-return CleanupResult|null
     */
    public static function cleanup(Installation $installation, callable $effect, callable $legacyDocker): ?array
    {
        $needsSlot = static function (self $store): bool {
            $legacy = $store->installation->hasLegacyLocator();
            $empty = $store->inventory(null) === [];
            $state = $store->installation->state();
            Native::require(
                $legacy || !Native::exists($state.'/output')
                || (!Native::exists($state.'/allocation.json') && !$store->installation->hasLocator()),
                'Restore the original recovery record before retiring registered output'
            );

            return $empty && !$legacy && $store->installation->hasRegisteredSource();
        };
        $entered = false;
        $cleanup = static function (self $store, ?array $record) use ($effect, $needsSlot, &$entered): ?array {
            $entered = true;
            $output = $store->installation->state().'/output';
            if ($record === null) {
                if (!$needsSlot($store)) {
                    return null;
                }
                if (WorktreeLayout::directoryIdentity($output, 'Recovery output') === null) {
                    return $effect([], static fn (): array => [], null);
                }
                $record = $store->initial();
            }
            $resources = $store->reconcile($record);
            if ($record['phase'] !== 'cleanup') {
                $record['resources'] = $resources;
                try {
                    $record['output'] = WorktreeLayout::directoryIdentity($output, 'Recovery output');
                } catch (RuntimeException) {
                    $record['output'] = false;
                }
                $record['phase'] = 'cleanup';
                $store->save($record);
            } else {
                $store->checkMounts();
            }
            $verify = static fn (): array => $store->reconcile($record);
            $outputIdentity = array_key_exists('output', $record) ? $record['output'] : false;
            Native::require(
                $outputIdentity === null || $outputIdentity === false
                || (is_array($outputIdentity) && array_keys($outputIdentity) === [0, 1]
                    && is_int($outputIdentity[0]) && is_int($outputIdentity[1])),
                'Invalid saved output identity; restore the original recovery record'
            );
            $result = $effect(
                $resources,
                $verify,
                is_array($outputIdentity) ? [$outputIdentity[0], $outputIdentity[1]] : $outputIdentity
            );
            if ($result['complete']) {
                Native::require($verify() === [], 'Recovery record retained: Docker resources remain');
                Teardown::requireAbsent($store->installation);
                $store->checkMounts();
                Native::require(
                    WorktreeLayout::directoryIdentity($output, 'Recovery output') === null,
                    'Recovery record retained: output is still present'
                );
                $pending = $store->composeProof($record);
                if ($pending !== null && self::info($pending) !== null) {
                    $store->checkRecord();
                    self::privateEntry($pending, 0100000, 0600);
                    $store->guardCleanupFile($pending, 'pending Compose settings');
                    $store->clearChange($record);
                }
                $store->guardCleanupFile($store->file(), 'recovery record');
                $store->checkRecord();
                Native::require(@unlink($store->file()), 'Docker cleanup verified; cannot close recovery record');
            }

            return $result;
        };

        try {
            return self::access($installation, true, $cleanup, $needsSlot);
        } catch (RuntimeException $error) {
            if ($entered || !$installation->hasLegacyLocator(pinned: true)) {
                throw $error;
            }
            $store = new self($installation);
            // An otherwise valid slot could be locked by a concurrent registered operation.
            $legacySlot = static function () use ($store): array {
                WorktreeLayout::check($store->directory);
                $slot = self::info($store->directory);
                Native::require(
                    $slot === null || !in_array($slot['mode'] & 0777, [0700, 0500], true),
                    'Recovery slot may be in use; retry the original selection'
                );

                return $slot === null ? [] : [$slot['dev'], $slot['ino'], $slot['mode'], $slot['uid']];
            };
            $slot = $legacySlot();
            $daemon = $store->daemon();
            $legacyInventory = static function () use ($installation, $store, $daemon, $legacySlot, $slot): array {
                $installation->verifyTeardownIdentity();
                Native::require(
                    $installation->hasLegacyLocator(pinned: true) && $store->daemon() === $daemon
                    && $legacySlot() === $slot
                    && self::info($store->file()) === null
                    && self::info($store->directory.'/registration.next') === null,
                    'Cannot substantiate legacy Docker shutdown; restore the original recovery store'
                );

                return $store->inventory(null);
            };
            $resources = $legacyInventory();
            $verify = static function () use ($legacyInventory, $resources): array {
                $remaining = $legacyInventory();
                Native::require(
                    array_diff_key($remaining, $resources) === []
                    && $remaining === array_intersect_key($resources, $remaining),
                    'Legacy Docker inventory changed; restore the original recovery store'
                );

                return $remaining;
            };

            return $legacyDocker($resources, $verify, $error->getMessage());
        }
    }

    /**
     * Builds a non-secret Compose fragment carrying the allocation on owned native objects
     *
     * @phpstan-param array<string,mixed> $model
     * @return array<string,mixed>
     */
    public static function labels(Installation $installation, array $model, string $allocation): array
    {
        $store = new self($installation);
        $labels = ['labels' => [self::LABEL => $allocation]];
        $fragment = [];
        foreach ($model['services'] as $key => $service) {
            foreach ($service['volumes'] ?? [] as $mount) {
                if (($mount['type'] ?? null) === 'bind') {
                    $store->requireSeparate($mount['source']);
                }
            }
            $fragment['services'][$key] = $labels;
            if (isset($service['build'])) {
                $fragment['services'][$key]['build'] = $labels;
            }
        }
        foreach (['volumes', 'networks'] as $kind) {
            foreach ($model[$kind] ?? [] as $key => $definition) {
                if (($definition['external'] ?? false) !== true) {
                    $fragment[$kind][$key] = $labels;
                }
            }
        }

        return $fragment;
    }

    /**
     * Validates and locks the physical slot before accessing the record
     */
    private static function access(
        Installation $installation,
        bool $write,
        callable $operation,
        ?callable $needsSlot = null
    ): mixed {
        $store = new self($installation);
        $store->checkRoot();
        $directory = $store->directory;
        $root = dirname($directory);
        if (self::info($root) !== null) {
            self::privateEntry($root, 0040000, 0700);
        }
        if (self::info($directory) === null) {
            if ($needsSlot === null) {
                return $operation($store, null);
            }
            if (!$needsSlot($store)) {
                return null;
            }
            $store->checkMounts();
            @mkdir($root, 0700);
            self::privateEntry($root, 0040000, 0700);
            @mkdir($directory, 0700);
        }
        $info = self::privateEntry($directory, 0040000, 0700);
        $store->identity = [$info['dev'], $info['ino']];
        $lock = @fopen($directory, 'rb');
        Native::require(is_resource($lock), 'Cannot open the private recovery slot');
        $lockedHere = false;
        try {
            $lockedHere = flock($lock, ($write ? LOCK_EX : LOCK_SH) | LOCK_NB);
            Native::require($lockedHere, 'Recovery slot in use; retry the same selection');
            $locked = fstat($lock);
            Native::require(
                $locked !== false && [$locked['dev'], $locked['ino']] === $store->identity,
                'Recovery slot replaced during lock'
            );
            $store->checkSlot();
            [$store->bytes, $store->fileIdentity] = $store->read();
            try {
                $record = $store->bytes === null ? null : json_decode($store->bytes, true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException $error) {
                throw new RuntimeException('Invalid recovery record; restore the original state', previous: $error);
            }
            if ($store->bytes !== null) {
                Native::require(
                    is_array($record) && ($record['version'] ?? null) === 1
                    && in_array($record['phase'] ?? null, ['preparing', 'ready', 'changing', 'cleanup'], true)
                    && is_string($record['allocation'] ?? null)
                    && preg_match('/^[a-f0-9]{32}$/D', $record['allocation']) === 1
                    && is_array($record['resources'] ?? null),
                    'Invalid or unsupported recovery record; restore the original state before retrying'
                );
                $store->verifyAllocation($record);
            }

            return $operation($store, $record);
        } finally {
            if ($lockedHere && $write && !Native::exists($store->file()) && $store->slotUnchanged()) {
                @rmdir($directory);
            }
            fclose($lock);
        }
    }

    /**
     * Reads a bounded batch of native observations in requested order
     *
     * @phpstan-param list<string> $command
     * @phpstan-param list<string> $ids
     * @return iterable<string,mixed>
     */
    private static function inspectObjects(string $root, array $command, string $format, array $ids): iterable
    {
        foreach (array_chunk($ids, 50) as $batch) {
            $rows = Native::lines(Native::text(['docker', ...$command, '--format', $format, ...$batch], $root));
            Native::require(count($batch) === count($rows), 'Docker inventory changed during inspection');
            foreach ($rows as $index => $row) {
                yield $batch[$index] => json_decode($row, true, flags: JSON_THROW_ON_ERROR);
            }
        }
    }

    /**
     * Reads physical metadata or proves the entry absent
     *
     * @return array<string|int,int>|null
     * @phpstan-impure
     */
    private static function info(string $path): ?array
    {
        clearstatcache(true, $path);
        $info = @lstat($path);
        if ($info === false) {
            Native::require(!posix_access($path) && posix_get_last_error() === 2, 'Cannot inspect recovery location');

            return null;
        }

        return $info;
    }

    /**
     * Validates a private entry without accepting symlinks or file hard links
     *
     * @return array<string|int,int>
     */
    private static function privateEntry(string $path, int $type, int $mode): array
    {
        $info = self::info($path);
        Native::require(
            $info !== null && $info['uid'] === posix_getuid()
            && in_array($info['mode'] & 0177777, [$type | $mode, $type | ($mode & ~0200)], true)
            && ($type !== 0100000 || $info['nlink'] === 1),
            'Unsafe recovery location; restore the original owner-only store without links'
        );
        self::checkAcl($path);

        return $info;
    }

    /**
     * Checks macOS access-control entries for additional writers
     */
    private static function checkAcl(string $path): void
    {
        if (PHP_OS_FAMILY === 'Darwin') {
            foreach (array_slice(Native::lines(Native::text(['/bin/ls', '-lde', $path], '/')), 1) as $line) {
                $denyOnly = str_contains($line, ' deny ') && !str_contains($line, ' allow ');
                Native::require($denyOnly, 'Unsafe recovery ACL');
            }
        }
    }

    /**
     * Validates an operation label before comparing native objects
     */
    private static function changeIdentity(mixed $change): ?string
    {
        Native::require(
            $change === null || (is_string($change) && preg_match('/^[a-f0-9]{32}$/D', $change) === 1),
            'Invalid Docker change identity; restore the original recovery record'
        );

        return $change;
    }

    /**
     * Checks the private store and its native account parents
     */
    private function checkRoot(): void
    {
        $root = dirname($this->directory);
        WorktreeLayout::check($root);
        for ($path = dirname($root); $path !== '/'; $path = dirname($path)) {
            $info = self::info($path);
            Native::require(
                $info !== null && in_array($info['uid'], [0, posix_getuid()], true) && ($info['mode'] & 0022) === 0,
                'Recovery store has an untrusted parent'
            );
            self::checkAcl($path);
        }
    }

    /**
     * Checks whether the allocation needs registration rather than a legacy locator
     */
    private function canRegister(): bool
    {
        if ($this->inventory(null) !== [] || $this->hasLegacyBuilder()) {
            Native::require(
                $this->installation->hasLegacyLocator(),
                'No matching recovery record or legacy locator; restore original evidence or contact the resource owner'
            );

            return false;
        }

        return true;
    }

    /**
     * Checks for an existing locator that can substantiate legacy builder cleanup
     */
    private function hasLegacyBuilder(): bool
    {
        return $this->installation->hasLegacyLocator()
            && Teardown::hasReservedBuilder($this->installation);
    }

    /**
     * Builds the original Git, checkout, runtime and daemon identity record
     *
     * @return array<string,mixed>
     */
    private function initial(): array
    {
        return [
            'version'      => 1,
            'allocation'   => bin2hex(random_bytes(16)),
            'installation' => $this->installation->recoveryIdentity(),
            'daemon'       => $this->daemon(),
            'phase'        => 'preparing',
            'resources'    => []
        ];
    }

    /**
     * Validates the saved allocation and lists only matching live objects
     *
     * @phpstan-param array<string,mixed> $record
     * @phpstan-param StorageLabels|null $storageLabels Receives Compose labels when requested
     *
     * @phpstan-return Inventory
     */
    private function reconcile(array $record, ?array &$storageLabels = null): array
    {
        $this->checkRecord();
        $this->verifyAllocation($record);
        $changing = $record['phase'] === 'changing';
        $operation = $record['operation'] ?? null;
        $compose = $changing ? $this->composeProof($record) : null;
        $composeChange = $compose === null ? null : $record['compose_change'];
        // Older pending Compose records can prove containers, but cannot prove tag destinations.
        $proof = $changing ? match ($operation) {
            'compose-build', 'docker-build' => ['builds' => $record['build_tags'] ?? []],
            'compose-start' => [
                'builds'  => $record['build_tags'] ?? [],
                'compose' => $compose,
                'storage' => $composeChange
            ],
            'docker-run' => ['run' => self::changeIdentity($record['run_change'] ?? null)],
            null => ['compose' => $compose],
            default => []
        } : [];
        $live = $this->inventory($record['allocation'], $proof, $storageLabels);
        foreach ($live as $key => &$resource) {
            $proven = $resource['changed'] ?? false;
            unset($resource['changed']);
            Native::require(
                ($record['resources'][$key] ?? null) === $resource || $proven,
                'Unobserved or replaced Docker '.$resource['kind'].'; inspect the original allocation'
            );
        }
        unset($resource);
        $this->verifyAllocation($record);
        $this->checkRecord();

        return $live;
    }

    /**
     * Validates that the Git, runtime and Docker daemon identities still match
     *
     * @param array<string,mixed> $record
     */
    private function verifyAllocation(array $record): void
    {
        $identity = $this->installation->recoveryIdentity(allowMissingSource: true);
        $saved = $record['installation'] ?? null;
        Native::require(is_array($saved['source'] ?? null), 'Recovery record has no original Git worktree identity');
        if ($identity['source'] === null) {
            $saved['source'] = null;
        }
        Native::require($saved === $identity, 'Recovery allocation changed; retain original source and runtime');
        Native::require(
            ($record['daemon'] ?? null) === $this->daemon(),
            'Recovery Docker daemon changed; select the original daemon'
        );
    }

    /**
     * Returns the unique Compose input used to identify containers created by a pending command
     *
     * @param array<string,mixed> $record
     */
    private function composeProof(array $record): ?string
    {
        $change = $record['compose_change'] ?? null;
        if ($change === null) {
            return null;
        }
        $change = self::changeIdentity($change);
        Native::require(!str_contains($this->directory, ','), 'Cannot verify Compose input paths containing commas');

        return $this->directory.'/compose-'.$change.'.json';
    }

    /**
     * Adds operation labels without altering the Compose hash of already observed storage
     *
     * @phpstan-param StorageLabels|null $storageLabels
     * @return array<string,mixed>
     */
    private function composeFragment(string $allocation, string $change, ?array $storageLabels): array
    {
        $owned = $this->installation->recoveryDeclarations($allocation);
        $fragment = [];
        foreach ($owned['builds'] as $service) {
            // An image built for one service must not authorize another service's tags.
            $fragment['services'][$service]['build']['labels'][self::BUILD_LABEL] = substr(
                hash('sha256', $change."\0".$service),
                0,
                32
            );
        }
        if ($storageLabels !== null) {
            foreach (['networks', 'volumes'] as $kind) {
                $existing = $storageLabels[$kind] ?? [];
                foreach ($owned[$kind] as $name) {
                    $label = array_key_exists($name, $existing) ? $existing[$name] : $change;
                    if ($label !== null) {
                        $fragment[$kind][$name]['labels'][self::STORAGE_LABEL] = $label;
                    }
                }
            }
        }

        return $fragment;
    }

    /**
     * Maps the selected Compose build targets' exact tags to their service-specific proof
     *
     * @phpstan-param array<string,mixed> $fragment
     * @phpstan-param list<string> $options
     * @phpstan-param ComposeBuildSelection $selection
     *
     * @return array<string,list<string>>
     */
    private function composeBuildTags(array $fragment, array $options, array $selection): array
    {
        if (!isset($fragment['services'])) {
            return [];
        }
        $installation = $this->installation;
        for ($i = 0; isset($options[$i]); ++$i) {
            [$option, $value] = array_pad(explode('=', $options[$i], 2), 2, null);
            $value ??= $options[++$i] ?? '';
            if ($option === '--profile' && $value !== '') {
                continue;
            }
            if (!in_array($option, ['-f', '--file'], true) || $value === '-') {
                return [];
            }
            $file = str_starts_with($value, '/') ? $value : $installation->checkout.'/'.$value;
            // Do not read a stream twice or use a partial model to predict its possible outputs.
            if (!is_file($file) || is_link($file)) {
                return [];
            }
        }
        $compose = [...$installation->compose(), ...$options];
        $environment = Installation::environment(true);
        $services = $selection['services'];
        if ($services !== [] && ($selection['runtimeDependencies'] ?? false)) {
            // Compose selects runtime services first; build --print adds their build-context targets separately.
            [$exit, $json] = Native::process(
                [...$compose, 'config', '--no-env-resolution', '--format', 'json', ...$services],
                $installation->checkout,
                $environment,
                capture: true,
                input: ''
            );
            $active = $exit === 0 ? json_decode($json, true)['services'] ?? null : null;
            if (!is_array($active) || array_diff($services, array_keys($active)) !== []) {
                return [];
            }
            $services = array_keys($active);
        }
        $withDependencies = $services !== [] && ($selection['withDependencies'] ?? false);
        $dependencyOption = $withDependencies ? ['--with-dependencies'] : [];
        [$exit, $json] = Native::process(
            [...$compose, 'build', '--print', ...$dependencyOption, '--', ...$services],
            $installation->checkout,
            $environment,
            capture: true,
            input: ''
        );
        $plan = $exit === 0 ? json_decode($json, true) : null;
        $builds = [];
        foreach ($plan['group']['default']['targets'] ?? [] as $name) {
            $target = $plan['target'][$name] ?? [];
            $service = $target['labels']['com.docker.compose.service'] ?? '';
            $label = $fragment['services'][$service]['build']['labels'][self::BUILD_LABEL] ?? null;
            if (
                $label !== null && ($target['labels']['com.docker.compose.project'] ?? null) === $installation->project
                && ($target['output'] ?? null) === ['type=docker']
            ) {
                $builds[$label] = $this->localTags($target['tags'] ?? []);
            }
        }

        return $builds;
    }

    /**
     * Normalizes supported destinations to the spelling in Docker's local tag inventory
     *
     * @phpstan-param list<string> $destinations
     *
     * @return list<string>
     */
    private function localTags(array $destinations): array
    {
        $tags = [];
        $prefix = preg_quote($this->installation->project.'-', '~');
        $pattern = sprintf(
            '~^(?:(?:docker\.io|index\.docker\.io)/(?:library/)?)?(%s[a-z0-9_.-]+)(?::([\w][\w.-]*))?$~D',
            $prefix
        );
        foreach ($destinations as $destination) {
            if (preg_match($pattern, $destination, $parts) === 1) {
                $tags[] = $parts[1].':'.($parts[2] ?? 'latest');
            }
        }

        return array_values(array_unique($tags));
    }

    /**
     * Writes only at the recorded path so a killed writer does not leave untracked scratch
     */
    private function writeComposeProof(string $path, string $contents): void
    {
        $this->checkRecord();
        $mask = umask(0077);
        try {
            $stream = @fopen($path, 'xb');
        } finally {
            umask($mask);
        }
        Native::require(is_resource($stream), 'Cannot create the pending Compose input');
        try {
            Native::require(
                fwrite($stream, $contents) === strlen($contents) && fflush($stream),
                'Cannot write the pending Compose input'
            );
        } finally {
            fclose($stream);
        }
    }

    /**
     * Holds exact saved files that are still in use after Docker teardown
     */
    private function guardCleanupFile(string $path, string $targetClass): void
    {
        Provider::require(1, ['host-readers']);
        $main = $this->installation->main;
        MountGuard::requireIdleHost($main, $path, 'down', $targetClass);
    }

    /**
     * Removes the input without discarding its recorded identity during an unsettled change
     *
     * @param array<string,mixed> $record
     */
    private function clearChange(array &$record, bool $forget = true): void
    {
        $path = $this->composeProof($record);
        if ($path !== null && self::info($path) !== null) {
            $this->checkRecord();
            self::privateEntry($path, 0100000, 0600);
            Native::require(@unlink($path), 'Cannot clear the pending Compose input');
        }
        if ($forget) {
            unset(
                $record['operation'],
                $record['compose_change'],
                $record['build_change'],
                $record['build_tags'],
                $record['run_change']
            );
        }
    }

    /**
     * Lists project-labeled objects and task image tags without reading settings or secrets
     *
     * @phpstan-param array{builds?:array<string,list<string>>,compose?:?string,run?:?string,storage?:?string} $proof
     * @phpstan-param StorageLabels|null $storageLabels
     *
     * @phpstan-return Inventory
     */
    private function inventory(?string $allocation, array $proof = [], ?array &$storageLabels = null): array
    {
        $root = $this->installation->main;
        $project = $this->installation->project;
        $result = [];
        $kinds = ['containers' => 'container', 'networks' => 'network', 'volumes' => 'volume', 'image_tags' => 'image'];
        foreach ($kinds as $kind => $noun) {
            $ids = $kind === 'image_tags' ? Teardown::tags($this->installation) : Native::ids($root, $kind, $project);
            $filter = match ($noun) {
                'container' => implode('', [
                    '{"identity":{{json .Id}},"name":{{json .Name}},',
                    '"mounts":{{json .Mounts}},"labels":{{json .Config.Labels}}}'
                ]),
                'volume' => '{"identity":{{json .CreatedAt}},"driver":{{json .Driver}},"labels":{{json .Labels}}}',
                'network' => '{"identity":{{json .Id}},"name":{{json .Name}},"labels":{{json .Labels}}}',
                'image' => '{"identity":{{json .Id}},"labels":{{json (index .Config "Labels")}}}'
            };
            foreach (self::inspectObjects($root, [$noun, 'inspect'], $filter, $ids) as $id => $item) {
                Native::require(
                    is_string($item['identity'] ?? null) && $item['identity'] !== '',
                    'Docker identity unavailable'
                );
                $labels = $item['labels'] ?? [];
                $label = $labels[self::LABEL] ?? null;
                if ($allocation === null) {
                    Native::require(
                        !array_key_exists(self::LABEL, $labels),
                        'Docker allocation label found but the recovery record is missing; restore the original record'
                    );
                }
                $owned = $allocation === null || $label === $allocation;
                Native::require(
                    $owned && ($noun === 'image' || ($labels['com.docker.compose.project'] ?? null) === $project),
                    'Docker '.$kind.' do not match the recovery allocation; restore original evidence'
                );
                $key = $kind.':'.($item['name'] ?? $id);
                $result[$key] = [
                    'kind'     => $kind,
                    'id'       => $noun === 'container' || $noun === 'network' ? $item['identity'] : $id,
                    'identity' => $item['identity']
                ];
                if ($noun === 'container') {
                    Native::require(is_array($item['mounts'] ?? null), 'Docker mount inventory unavailable');
                    $mounts = [];
                    foreach ($item['mounts'] as $mount) {
                        $mounts[] = [$mount['Type'], $mount['Source'], $mount['Destination']];
                    }
                    sort($mounts);
                    $result[$key]['mounts'] = $mounts;
                    // Compose records the input path without changing the merged service hash.
                    $files = $labels['com.docker.compose.project.config_files'] ?? '';
                    $fromCompose = isset($proof['compose']) && in_array($proof['compose'], explode(',', $files), true);
                    $fromRun = isset($proof['run']) && ($labels[self::RUN_LABEL] ?? null) === $proof['run'];
                    $result[$key]['changed'] = $fromCompose || $fromRun;
                } elseif ($noun === 'image') {
                    $build = $labels[self::BUILD_LABEL] ?? '';
                    $result[$key]['changed'] = in_array($id, $proof['builds'][$build] ?? [], true);
                } else {
                    if ($noun === 'volume') {
                        $result[$key]['driver'] = $item['driver'];
                    }
                    $label = $labels[self::STORAGE_LABEL] ?? null;
                    $result[$key]['changed'] = isset($proof['storage']) && $label === $proof['storage'];
                    $name = $labels['com.docker.compose.'.$noun] ?? null;
                    if ($storageLabels !== null && is_string($name)) {
                        $storageLabels[$kind][$name] = self::changeIdentity($label);
                    }
                }
                if ($result[$key]['changed'] === false) {
                    unset($result[$key]['changed']);
                }
            }
        }
        ksort($result);

        return $result;
    }

    /**
     * Checks the recovery location against configured Docker bind sources before writing
     */
    private function checkMounts(): void
    {
        $root = $this->installation->main;
        $containers = Native::lines(Native::text(['docker', 'ps', '-aq', '--no-trunc'], $root));
        $localVolumes = [];
        foreach (self::inspectObjects($root, ['container', 'inspect'], '{{json .Mounts}}', $containers) as $mounts) {
            foreach ($mounts ?? [] as $mount) {
                if (($mount['Type'] ?? null) === 'bind') {
                    $this->requireSeparate($mount['Source']);
                }
                if (($mount['Type'] ?? null) === 'volume' && ($mount['Driver'] ?? null) === 'local') {
                    $localVolumes[$mount['Name']] = true;
                }
            }
        }
        $volumes = self::inspectObjects($root, ['volume', 'inspect'], '{{json .Options}}', array_keys($localVolumes));
        foreach ($volumes as $options) {
            $device = $options['device'] ?? null;
            if (is_string($device) && str_starts_with($device, '/')) {
                $this->requireSeparate($device);
            }
        }
    }

    /**
     * Requires the configured mount to stay outside the recovery store
     */
    private function requireSeparate(string $source): void
    {
        $physical = Native::canonical($source);
        $root = dirname($this->directory);
        Native::require(
            !Native::beneath($root, $physical) && !Native::beneath($physical, $root),
            'Recovery store overlaps a configured Docker mount; leave it unchanged and resolve the mount with its owner'
        );
    }

    /**
     * Reads the selected daemon identity
     */
    private function daemon(): string
    {
        $id = Native::text(['docker', 'info', '--format', '{{.ID}}'], $this->installation->main);
        Native::require($id !== '' && $id !== '<no value>', 'Docker daemon identity unavailable');

        return $id;
    }

    /**
     * Returns the committed record path in the selected slot
     */
    private function file(): string
    {
        return $this->directory.'/registration.json';
    }

    /**
     * Writes the complete record atomically after rechecking the original slot
     *
     * @param array<string,mixed> $record
     */
    private function save(array $record): void
    {
        $this->checkMounts();
        $this->checkRecord();
        $this->verifyAllocation($record);
        $bytes = Native::json($record)."\n";
        $temporary = $this->directory.'/registration.next';
        if (Native::exists($temporary)) {
            self::privateEntry($temporary, 0100000, 0600);
            Native::require(@unlink($temporary), 'Cannot clear the interrupted recovery write');
        }
        $mask = umask(0077);
        try {
            $stream = @fopen($temporary, 'xb');
        } finally {
            umask($mask);
        }
        Native::require(is_resource($stream), 'Cannot stage the recovery write; retain original state');
        try {
            Native::require(
                fwrite($stream, $bytes) === strlen($bytes) && fflush($stream) && fsync($stream),
                'Recovery write incomplete'
            );
            $info = fstat($stream);
            Native::require($info !== false, 'Cannot identify the staged recovery record');
            $this->checkRecord();
            Native::require(@rename($temporary, $this->file()), 'Cannot commit recovery write; old record retained');
            $this->bytes = $bytes;
            $this->fileIdentity = [$info['dev'], $info['ino']];
            $this->checkRecord();
        } finally {
            fclose($stream);
        }
    }

    /**
     * Reads the private record and its file identity without following aliases
     *
     * @return array{?string, ?array{int,int}}
     */
    private function read(): array
    {
        $file = $this->file();
        if (self::info($file) === null) {
            return [null, null];
        }
        $before = self::privateEntry($file, 0100000, 0600);
        $bytes = Native::read($file);
        $after = self::info($file);
        $keys = array_flip(['dev', 'ino', 'size', 'mtime']);
        $unchanged = $after !== null && array_intersect_key($before, $keys) === array_intersect_key($after, $keys);
        Native::require($unchanged, 'Recovery file changed during read');

        return [$bytes, [$before['dev'], $before['ino']]];
    }

    /**
     * Checks the record bytes and file identity against the admitted preimage
     */
    private function checkRecord(): void
    {
        $this->checkSlot();
        Native::require($this->read() === [$this->bytes, $this->fileIdentity], 'Recovery record was replaced');
    }

    /**
     * Checks the owner, paths and original slot identity
     */
    private function checkSlot(): void
    {
        WorktreeLayout::check($this->directory);
        self::privateEntry(dirname($this->directory), 0040000, 0700);
        self::privateEntry($this->directory, 0040000, 0700);
        Native::require($this->slotUnchanged(), 'Original recovery slot changed');
    }

    /**
     * Checks whether the original physical slot is still at its path
     */
    private function slotUnchanged(): bool
    {
        $info = self::info($this->directory);

        return $info !== null && [$info['dev'], $info['ino']] === $this->identity;
    }
}
