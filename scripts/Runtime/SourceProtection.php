<?php

declare(strict_types=1);

namespace Fight\Runtime;

use Fight\Tooling\MountGuard;
use Fight\Tooling\Provider;
use FilesystemIterator;
use Generator;
use JsonException;
use RuntimeException;
use SplFileInfo;
use TypeError;

/**
 * Class SourceProtection
 *
 * @phpstan-type MountTarget array{array{int,int},list<string>}
 */
final class SourceProtection
{
    private const int BATCH_SIZE = 64;

    /**
     * Qualifies live consumers and filesystem protections before retirement
     *
     * @return array<string,MountTarget>
     */
    public static function check(Installation $installation, bool $retireMounts): array
    {
        self::checkConsumers($installation);
        $main = $installation->main;
        $targets = [];
        $parent = stat(dirname($installation->checkout));
        Native::require(is_array($parent), 'Cannot inspect checkout parent');
        $batch = [];
        foreach (self::tree($installation->checkout) as $path) {
            $fileMetadata = self::fileInfo($path, $main, checkFlags: false);
            $type = $fileMetadata['mode'] & 0170000;
            Native::require($fileMetadata['dev'] === $parent['dev'], 'Nested filesystem retained');
            if ($path !== $installation->checkout && $type === 0040000) {
                Native::require(!Native::exists($path.'/.git'), 'Nested Git checkout retained: '.$path);
            }
            Native::require($type !== 0140000, 'Source socket remains');
            if (PHP_OS_FAMILY === 'Darwin') {
                $batch[] = $path;
                // Qualify directories before the walk enters them.
                if ($type === 0040000 || count($batch) === self::BATCH_SIZE) {
                    $targets += self::checkSourceBatch($installation, $retireMounts, $batch);
                    $batch = [];
                }
            }
        }
        if ($batch !== []) {
            $targets += self::checkSourceBatch($installation, $retireMounts, $batch);
        }
        ksort($targets);

        return $targets;
    }

    /**
     * Qualifies native protections on dependency entries and their checkout-local ancestors in batches
     *
     * @phpstan-param list<string> $paths
     */
    public static function checkDependencyEntries(string $main, array $paths): void
    {
        if (PHP_OS_FAMILY !== 'Darwin') {
            return;
        }
        foreach (array_chunk($paths, self::BATCH_SIZE) as $batch) {
            if (self::plainProtectionBatch($main, $batch)) {
                continue;
            }
            // Inspect only an ambiguous batch individually so any protection names the actual path.
            foreach ($batch as $path) {
                self::fileInfo($path, $main);
                Native::require(
                    self::acl($main, $path) === [],
                    'Source ACL protection; no automatic stripping: '.$path
                );
            }
        }
    }

    /**
     * Qualifies Docker and host consumers of the exact checkout
     */
    public static function checkConsumers(Installation $installation, ?callable $verify = null): void
    {
        $roots = [$installation->checkout];
        if (WorktreeLayout::directoryIdentity($installation->state(), 'Runtime configuration') !== null) {
            $roots[] = $installation->state();
        }
        self::checkRoots($installation->main, $roots, $verify);
    }

    /**
     * Qualifies consumers before rechecking the selected Docker resources
     *
     * @phpstan-param non-empty-list<string> $roots
     * @phpstan-param (callable(): void)|null $verify
     */
    public static function checkRoots(string $main, array $roots, ?callable $verify = null): void
    {
        // An older pin would ignore a positional callback and omit the host checks.
        Provider::require(1, ['consumer-recheck']);
        MountGuard::check($main, $roots, checkHost: static function () use ($main, $roots): void {
            foreach ($roots as $root) {
                self::checkHostConsumers($main, $root);
            }
        });
        // Empty networks, unattached volumes, builders and tags are not covered by MountGuard.
        if ($verify !== null) {
            $verify();
        }
    }

    /**
     * Checks for unqualified native host references before directory removal
     */
    public static function checkHostConsumers(string $main, string $directory): void
    {
        DependencyRetirement::checkMounts($directory);
        [
            $status,
            $output,
            $error
        ] = Native::process([
            'lsof',
            '-nP',
            '-Fpuaftn',
            '+D',
            $directory
        ], $main, capture: true, timeout: 60);
        Native::require(in_array($status, [
            0,
            1
        ], true) && trim($error) === '', 'Source consumer visibility unavailable');
        if (trim($output) !== '') {
            self::checkReaders($main, $output);
        }
    }

    /**
     * Checks all targets before releasing only the verified delete rules
     *
     * @phpstan-param array<string,MountTarget> $targets
     */
    public static function release(Installation $installation, array $targets): void
    {
        $verify = static function (string $path, array $identity, array $acl) use ($installation): void {
            $current = self::acl($installation->main, $path);
            Native::require(
                $current === $acl && self::qualifyMount($installation, $path, $current) === $identity,
                'Runtime mount target changed before retirement: '.$path
            );
        };
        foreach ($targets as $path => [$identity, $acl]) {
            $verify($path, $identity, $acl);
        }
        foreach ($targets as $path => [$identity, $acl]) {
            $verify($path, $identity, $acl);
            $installation->verifyTeardownIdentity();
            Native::run(['/bin/chmod', '-a#', '0', $path], $installation->main);
            Native::require(self::acl(
                $installation->main,
                $path
            ) === [], 'Runtime mount target ACL retirement incomplete: '.$path);
            echo 'Released owner delete rule on retired runtime mount target: '.$path."\n";
        }
    }

    /**
     * Qualifies only positively identified Docker file-sharing read handles
     */
    private static function checkReaders(string $main, string $output): void
    {
        Native::require(
            PHP_OS_FAMILY === 'Darwin',
            'Source has an active/unknown reader, writer or cwd; retain source'
        );
        $records = $users = [];
        $pid = null;
        $index = null;
        foreach (Native::lines(trim($output)) as $line) {
            $value = substr($line, 1);
            switch ($line[0] ?? '') {
                case 'p':
                    $pid = $value;
                    $index = null;
                    break;
                case 'u':
                    $users[$pid] = $value;
                    break;
                case 'f':
                    $index = count($records);
                    $records[] = ['pid' => $pid, 'fd' => $value];
                    break;
                case 'a':
                case 't':
                    if ($index !== null) {
                        $records[$index][$line[0]] = $value;
                    }
                    break;
            }
        }
        Native::require($records !== [], 'Source consumer visibility unavailable');
        $qualified = [];
        foreach ($records as $record) {
            $pid = $record['pid'];
            Native::require(is_string($pid) && ctype_digit($pid) && ($users[$pid] ?? null) === (string) posix_getuid()
                && ($record['a'] ?? null) === 'r' && in_array($record['t'] ?? null, ['REG', 'DIR'], true)
                && preg_match(
                    '/^\*?[0-9]+$/D',
                    $record['fd']
                ) === 1, 'Source has active/unknown cwd, writer or reader; retain source');
            if (isset($qualified[$pid])) {
                continue;
            }
            Native::require(
                Native::text([
                    'ps',
                    '-p',
                    $pid,
                    '-o',
                    'comm='
                ], $main) === implode('/', [
                    '/System/Library/Frameworks/Virtualization.framework/Versions/A',
                    'XPCServices/com.apple.Virtualization.VirtualMachine.xpc/Contents/MacOS',
                    'com.apple.Virtualization.VirtualMachine'
                ]),
                'Source reader is not qualified Docker file sharing'
            );
            $account = posix_getpwuid(posix_getuid());
            Native::require(is_array($account), 'Native account visibility unavailable');
            $disk = $account['dir'].'/Library/Containers/com.docker.docker/Data/vms/0/data/Docker.raw';
            Native::require(
                is_file($disk) && in_array('n'.$disk, Native::lines(Native::text([
                    'lsof',
                    '-nP',
                    '-p',
                    $pid,
                    '-Fn'
                ], $main)), true),
                'Virtualization reader lacks actual Docker runtime backing evidence'
            );
            $qualified[$pid] = true;
        }
    }

    /**
     * Checks source protections individually when a batch cannot qualify every entry
     *
     * @phpstan-param non-empty-list<string> $batch
     * @return array<string,MountTarget>
     */
    private static function checkSourceBatch(Installation $installation, bool $retireMounts, array $batch): array
    {
        $main = $installation->main;
        if (self::plainProtectionBatch($main, $batch, allowEscapes: false)) {
            return [];
        }

        $targets = [];
        foreach ($batch as $path) {
            self::fileInfo($path, $main);
            $acl = self::acl($main, $path);
            if ($acl !== []) {
                Native::require($retireMounts, 'Source ACL protection; no automatic stripping: '.$path);
                $targets[$path] = [self::qualifyMount($installation, $path, $acl), $acl];
            }
        }

        return $targets;
    }

    /**
     * Qualifies a bounded batch with no native flags or ACL records
     *
     * @phpstan-param non-empty-list<string> $batch
     */
    private static function plainProtectionBatch(string $main, array $batch, bool $allowEscapes = true): bool
    {
        [$status, $flags, $error] = Native::process(['/usr/bin/stat', '-f', '%f', ...$batch], $main, capture: true);
        if ($status !== 0 || $error !== '' || $flags !== str_repeat("0\n", count($batch))) {
            return false;
        }

        [$status, $listing, $error] = Native::process(['/bin/ls', '-blden', ...$batch], $main, capture: true);

        // Escaped names or link targets can hide line breaks from the final walk's individual ACL check.
        return $status === 0 && $error === '' && ($allowEscapes || !str_contains($listing, '\\'))
            && self::plainListing($listing, count($batch));
    }

    /**
     * Checks for one escaped long-listing record per entry and no ACL records
     */
    private static function plainListing(string $listing, int $count): bool
    {
        if (!str_ends_with($listing, "\n")) {
            return false;
        }
        $lines = Native::lines(substr($listing, 0, -1));
        if (count($lines) !== $count) {
            return false;
        }
        foreach ($lines as $line) {
            if (preg_match('/^[dl-][rwxstST-]{9}@?\s/', $line) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * Checks native filesystem ownership and flags without following links
     *
     * @return array<mixed>
     */
    private static function fileInfo(string $path, string $main, bool $checkFlags = true): array
    {
        clearstatcache(true, $path);
        $fileMetadata = @lstat($path);
        $displayPath = '"'.addcslashes($path, "\0..\37\177..\377\"\\").'"';
        Native::require(is_array($fileMetadata), 'Cannot inspect source filesystem entry: '.$displayPath);
        Native::require(
            $fileMetadata['uid'] === posix_getuid(),
            'Source filesystem entry has a foreign owner: '.$displayPath
        );
        if ($checkFlags && PHP_OS_FAMILY === 'Darwin') {
            [$exit, $output] = Native::process(['/usr/bin/stat', '-f', '%f', $path], $main, capture: true);
            $flags = trim($output);
            Native::require(
                $exit === 0 && preg_match('/^\d+$/D', $flags) === 1,
                'Cannot inspect source filesystem flags: '.$displayPath
            );
            Native::require($flags === '0', 'Source filesystem flags are set: '.$displayPath);
        }

        return $fileMetadata;
    }

    /**
     * Lists descendants without following symlinks
     *
     * @return Generator<int,string>
     */
    private static function tree(string $path): Generator
    {
        yield $path;
        if (!is_link($path) && is_dir($path)) {
            foreach (new FilesystemIterator($path) as $child) {
                Native::require($child instanceof SplFileInfo, 'Cannot inspect selected source');
                yield from self::tree($child->getPathname());
            }
        }
    }

    /**
     * Reads the actual macOS ACL entries
     *
     * @return list<string>
     */
    private static function acl(string $main, string $path): array
    {
        return array_map('trim', array_slice(Native::lines(Native::text(['/bin/ls', '-lden', $path], $main)), 1));
    }

    /**
     * Qualifies the sole owner delete rule on an empty reserved mount target
     *
     * @phpstan-param list<string> $acl
     * @return array{int,int}
     */
    private static function qualifyMount(Installation $installation, string $path, array $acl): array
    {
        $main = $installation->main;
        $checkout = $installation->checkout;
        Native::require(
            in_array($path, [
                $checkout.'/.runs',
                $checkout.'/var',
                $checkout.'/packages/react/dist'
            ], true) && !is_link($path),
            'Source ACL protection outside reserved runtime mount targets: '.$path
        );
        $identity = null;
        foreach (self::tree($path) as $node) {
            $fileMetadata = self::fileInfo($node, $main);
            Native::require(
                ($fileMetadata['mode'] & 0170000) === 0040000,
                'Runtime mount target still contains data, aliases or protections: '.$path
            );
            if ($node === $path) {
                $identity = [$fileMetadata['dev'], $fileMetadata['ino']];
            } else {
                Native::require(self::acl($main, $node) === [], 'Runtime mount descendant ACL protection: '.$node);
            }
        }
        Native::run(['git', 'check-ignore', '--quiet', '--', $path], $checkout);
        $message = implode(' ', [
            'Native macOS account lookup unavailable or unverifiable; retain source and rerun the same',
            'guarded bin/runtime finish from the canonical checkout with native macOS account access.',
            'Do not strip ACLs manually or substitute a guessed owner UUID.'
        ]);
        try {
            $account = posix_getpwuid(posix_getuid());
            Native::require(is_array($account), $message);
            $record = HostRoots::plist([
                '/usr/bin/dscl',
                '-plist',
                '/Search',
                '-read',
                '/Users/'.$account['name'],
                'GeneratedUID',
                'UniqueID'
            ], $main);
            $ids = $record['dsAttrTypeStandard:GeneratedUID'] ?? null;
            Native::require(($record['dsAttrTypeStandard:UniqueID'] ?? null) === [(string) posix_getuid()]
                && is_array($ids) && count($ids) === 1 && preg_match(
                    '/^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}$/D',
                    $ids[0]
                ) === 1, $message);
        } catch (RuntimeException | JsonException | TypeError $error) {
            throw new RuntimeException($message, previous: $error);
        }
        Native::require(
            $acl === ['0: '.strtoupper($ids[0]).' deny delete'],
            'Source ACL protection is not the sole owner delete rule: '.$path
        );

        Native::require($identity !== null, 'Runtime mount identity unavailable');

        return $identity;
    }
}
