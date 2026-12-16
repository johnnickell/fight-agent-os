<?php

declare(strict_types=1);

namespace Fight\Runtime;

use JsonException;
use RuntimeException;

/**
 * Class Recovery
 *
 * Keeps one private, replaceable recovery record per isolated allocation
 *
 * @phpstan-type ObservedObject array{kind:'containers'|'networks'|'volumes'|'image_tags',
 *     id:string, identity:string, mounts?:list<array{mixed,mixed,mixed}>, driver?:mixed}
 * @phpstan-type Inventory array<string,ObservedObject>
 * @phpstan-type CleanupResult array{project:string,complete:bool,removed:array<string,int>,
 *     failures:list<string>,recovery:string}
 */
final class Recovery
{
    public const LABEL = 'io.fight.allocation';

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
        WorktreeLayout::check($root);
        for ($path = $home; $path !== '/'; $path = dirname($path)) {
            $info = self::info($path);
            Native::require(
                $info !== null && in_array($info['uid'], [0, posix_getuid()], true) && ($info['mode'] & 0022) === 0,
                'Recovery store has an untrusted parent'
            );
            self::checkAcl($path);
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
     */
    public static function change(Installation $installation, callable $effect, bool $compose = false): mixed
    {
        if (!$installation->isolated) {
            return $effect(null);
        }

        $change = static function (self $store, ?array $record) use ($effect, $compose): mixed {
            if ($record === null) {
                $store->inventory(null);
                Native::require(
                    !Native::exists($store->installation->state().'/allocation.json'),
                    'Run bin/runtime setup to register this retired allocation before changing it'
                );

                return $effect(null);
            }
            Native::require($record['phase'] !== 'cleanup', 'Resume the selected down before changing this allocation');
            Native::require($record['phase'] !== 'preparing', 'Resume bin/runtime setup for the original allocation');
            $record['resources'] = $store->reconcile($record);
            if ($compose) {
                $store->installation->verifyRecoveryModel($record['allocation']);
            }
            $record['phase'] = 'changing';
            $store->save($record);
            $result = $effect($record['allocation']);
            if (!is_int($result) || $result === 0) {
                $record['resources'] = $store->reconcile($record, observeChange: true);
                $record['phase'] = 'ready';
                $store->save($record);
            }

            return $result;
        };

        return self::access($installation, true, $change);
    }

    /**
     * Persists cleanup intent before native effects and clears it only after verified completion
     *
     * @phpstan-param callable(Inventory, callable(): Inventory): CleanupResult $effect
     * @phpstan-return CleanupResult|null
     */
    public static function cleanup(Installation $installation, callable $effect): ?array
    {
        $needsSlot = static fn (self $store): bool => $store->inventory(null) === []
            && $store->installation->hasRegisteredSource() && !$store->hasLegacyBuilder();

        $cleanup = static function (self $store, ?array $record) use ($effect, $needsSlot): ?array {
            if ($record === null) {
                if (!$needsSlot($store)) {
                    return null;
                }
                $record = $store->initial();
            }
            $resources = $store->reconcile($record);
            if ($record['phase'] !== 'cleanup') {
                $record['resources'] = $resources;
                $record['phase'] = 'cleanup';
                $store->save($record);
            } else {
                $store->checkMounts();
            }
            $verify = static fn (): array => $store->reconcile($record);
            $result = $effect($resources, $verify);
            if ($result['complete']) {
                Native::require($verify() === [], 'Recovery record retained: Docker resources remain');
                Teardown::requireAbsent($store->installation);
                $store->checkMounts();
                $store->checkRecord();
                Native::require(@unlink($store->file()), 'Docker cleanup verified; cannot close recovery record');
            }

            return $result;
        };

        return self::access($installation, true, $cleanup, $needsSlot);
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
     * Checks whether the allocation needs registration rather than a legacy locator
     */
    private function canRegister(): bool
    {
        if ($this->inventory(null) !== [] || $this->hasLegacyBuilder()) {
            Native::require(
                $this->installation->hasLocator(),
                'Legacy Docker resources have no original locator; retain them and recover the locator'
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
        return $this->installation->hasLocator()
            && !Native::exists($this->installation->state().'/allocation.json')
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
     * @param array<string,mixed> $record
     *
     * @phpstan-return Inventory
     */
    private function reconcile(array $record, bool $observeChange = false): array
    {
        $this->checkRecord();
        $this->verifyAllocation($record);
        $live = $this->inventory($record['allocation']);
        foreach ($live as $key => $resource) {
            $previous = $record['resources'][$key] ?? null;
            Native::require(
                $previous === $resource || ($record['phase'] === 'changing' && ($previous === null || $observeChange)),
                'Unobserved or replaced Docker '.$resource['kind'].'; inspect the original allocation'
            );
        }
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
     * Lists project-labeled objects and task image tags without reading settings or secrets
     *
     * @phpstan-return Inventory
     */
    private function inventory(?string $allocation): array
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
                'image' => '{"identity":{{json .Id}},"labels":{{json .Config.Labels}}}'
            };
            foreach (self::inspectObjects($root, [$noun, 'inspect'], $filter, $ids) as $id => $item) {
                Native::require(
                    is_string($item['identity'] ?? null) && $item['identity'] !== '',
                    'Docker identity unavailable'
                );
                $labels = $item['labels'] ?? [];
                Native::require(
                    ($labels[self::LABEL] ?? null) === $allocation
                    && ($noun === 'image' || ($labels['com.docker.compose.project'] ?? null) === $project),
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
                }
                if ($noun === 'volume') {
                    $result[$key]['driver'] = $item['driver'];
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
