<?php

declare(strict_types=1);

namespace Fight\Runtime;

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
    public static function checkConsumers(Installation $installation): void
    {
        self::checkBindConsumers($installation->main, $installation->checkout);
        self::checkHostConsumers($installation->main, $installation->checkout);
    }

    /**
     * Qualifies configured host mounts of running and stopped containers against one protected directory
     */
    public static function checkBindConsumers(string $main, string $directory): void
    {
        clearstatcache(true);
        Native::require(realpath($directory) === $directory && is_dir($directory), 'Protected bind target changed');
        $ancestors = self::bindAncestors($directory);
        $directoryId = array_key_first($ancestors);
        $ids = Native::lines(Native::text(['docker', 'ps', '-aq', '--no-trunc'], $main));
        if ($ids === []) {
            return;
        }
        $containers = Native::query(['docker', 'inspect', '--type', 'container', ...$ids], $main);
        Native::require(
            array_is_list($containers) && array_column($containers, 'Id') === $ids,
            'Docker container inventory changed or is incomplete'
        );
        $volumeNames = [];
        foreach ($containers as $container) {
            Native::require(is_array($container['Mounts'] ?? null), 'Docker mount inventory unavailable');
            foreach ($container['Mounts'] as $mount) {
                Native::require(is_string($mount['Type'] ?? null), 'Docker mount type unavailable');
                if ($mount['Type'] === 'volume') {
                    $name = $mount['Name'] ?? null;
                    Native::require(
                        is_string($name) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D', $name) === 1,
                        'Docker volume name unavailable'
                    );
                    $volumeNames[$name] = $name;
                }
            }
        }
        $volumes = [];
        if ($volumeNames !== []) {
            $inventory = Native::query(['docker', 'volume', 'inspect', ...array_values($volumeNames)], $main);
            Native::require(
                array_is_list($inventory) && array_column($inventory, 'Name') === array_values($volumeNames),
                'Docker volume inventory changed or is incomplete'
            );
            $volumes = array_column($inventory, null, 'Name');
        }
        foreach ($containers as $container) {
            foreach ($container['Mounts'] as $mount) {
                if ($mount['Type'] === 'tmpfs') {
                    continue;
                }
                $configured = match ($mount['Type']) {
                    'bind' => $mount['Source'] ?? null,
                    'volume' => self::volumeSource($mount, $volumes[$mount['Name']]),
                    default => throw new RuntimeException('Unknown Docker mount storage ownership')
                };
                if ($mount['Type'] === 'volume' && $configured === false) {
                    continue;
                }
                $source = self::bindSource($configured, $directoryId);
                if ($source === null) {
                    Ingress::dockerSocket($main);
                    $running = $container['State']['Running'] ?? null;
                    Native::require(is_bool($running), 'Missing Docker bind has unknown container state');
                    Native::require(
                        !$running,
                        'Unresolved running Docker mount source: '.substr($container['Id'], 0, 12)
                    );
                    continue;
                }
                $sourceAncestors = self::bindAncestors($source);
                Native::require(
                    !isset($sourceAncestors[$directoryId]),
                    'Docker bind consumes the protected directory: '.substr($container['Id'], 0, 12)
                );
                $parent = $ancestors[array_key_first($sourceAncestors)] ?? null;
                if ($parent !== null) {
                    Native::require(is_string($mount['Destination'] ?? null), 'Docker bind destination unavailable');
                    self::checkParentMount($main, $container, $mount['Destination'], $parent, $directory);
                }
                self::checkFileAlias($source, $directory, $container['Id']);
            }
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
     * Checks parent-only bind exposure without stopping foreign services
     *
     * @phpstan-param array<string,mixed> $container
     */
    public static function checkParentMount(
        string $main,
        array $container,
        string $destination,
        string $source,
        string $directory
    ): void {
        $target = rtrim($destination, '/').'/'.substr($directory, strlen(rtrim($source, '/')) + 1);
        Native::require(
            $container['State']['Running'] === true,
            'Parent mount requires live consumer qualification'
        );
        // Only Docker-declared read-only tmpfs mounts can qualify for the fallback.
        $coveringMount = '';
        foreach (($container['HostConfig']['Tmpfs'] ?? []) as $path => $options) {
            if (
                is_string($path) && is_string($options) && preg_match('~^(?:/[A-Za-z0-9_.-]+)+$~D', $path) === 1
                && in_array('ro', explode(',', $options), true) && !in_array('rw', explode(',', $options), true)
                && str_starts_with($target, $path.'/') && strlen($path) > strlen($coveringMount)
            ) {
                $coveringMount = $path;
            }
        }
        $configuration = [];
        foreach (['WorkingDir', 'Entrypoint', 'Cmd'] as $key) {
            foreach ((array) ($container['Config'][$key] ?? null) as $value) {
                Native::require(is_string($value), 'Container configuration cannot be qualified');
                Native::require(!str_contains($value, "\0"), 'Container configuration cannot be qualified');
                $configuration[] = $value;
            }
        }
        $mountCheck = <<<'SH'
            export LC_ALL=C
            coveringMount=$2
            verify_mask() {
                [ -n "$coveringMount" ] && [ "$(realpath -e "$coveringMount")" = "$coveringMount" ] || return 1
                device=$(stat -c '%Hd:%Ld' -- "$coveringMount") || return 1
                namespace=$(readlink "/proc/$$/ns/mnt") || return 1
                # Read the probe's mount namespace, not the Docker configuration alone.
                # Reject stacked mounts, aliases of the tmpfs and any deeper mount in its subtree.
                awk -v cover="$coveringMount" -v device="$device" -v namespace="$namespace" '
                    $5 == cover {
                        at_cover++
                        for (i = 7; i <= NF && $i != "-"; i++) {}
                        if ($3 == device && $4 == "/" && $6 ~ /(^|,)ro(,|$)/ &&
                            NF == i + 3 && $(i+1) == "tmpfs" && $(i+2) == "tmpfs") id = $1
                    }
                    $3 == device { on_device++ }
                    index($5, cover "/") == 1 { deeper++ }
                    END {
                        if (!id || at_cover != 1 || on_device != 1 || deeper) exit 1
                        print namespace ":" id ":" device
                    }
                ' "/proc/$$/mountinfo"
            }
            SH;
        $script = <<<'SH'
            mask=
            if ! target=$(realpath -- "$1" 2>/dev/null); then
                case "$1/" in *'/../'*|*'/./'*|*'//'*) exit 2 ;; esac
                mask=$(verify_mask) || exit 2
                # A process may still have a kernel reference below the mask from an older view.
                target=$coveringMount
            fi
            within_target() {
                case "$1" in "$target"|"$target"/*) exit 3 ;; esac
            }
            check_path() {
                case "$1" in
                    /*) path=$1 ;;
                    */*|.|..) path=$2/$1 ;;
                    *) [ -e "$2/$1" ] || [ -L "$2/$1" ] || return; path=$2/$1 ;;
                esac
                # Some realpath implementations preserve a leading double slash.
                while [ "${path#//}" != "$path" ]; do path=${path#/}; done
                # Walking out via .. still depends on the directory the path enters.
                prefix=$path/
                while [ "${prefix#*/../}" != "$prefix" ]; do
                    prefix=${prefix%/../*}
                    check_resolved "${prefix:-/}"
                    prefix=$prefix/
                done
                check_resolved "$path"
            }
            check_resolved() {
                # For a not-yet-created descendant, check its nearest existing parent.
                entry=$1
                while [ ! -e "$entry" ]; do
                    [ ! -L "$entry" ] || exit 2
                    entry=${entry%/*}
                    [ -n "$entry" ] || entry=/
                done
                resolved=$(realpath "$entry") || exit 2
                if [ -d "$resolved" ]; then [ -x "$resolved" ] || exit 2; fi
                within_target "$resolved"
            }
            arguments_as_lines() {
                # Preserve each NUL-delimited field, encoding multiline fields separately.
                xargs -0 sh -c '
                    newline="
            "
                    for argument do
                        case "$argument" in
                            *"$newline"*)
                                bytes=$(printf "%s" "$argument" | od -An -v -to1) || exit 2
                                printf "O" || exit 2
                                for byte in $bytes; do printf "\\\\0%s" "$byte" || exit 2; done
                                printf "\n" || exit 2
                                ;;
                            *) printf "L%s\n" "$argument" || exit 2 ;;
                        esac
                    done
                ' arguments-as-lines
            }
            backtick='`'
            check_text() {
                # Qualify a literal argument before interpreting any shell text within it.
                while IFS= read -r record; do
                    case "$record" in
                        L*) line=${record#L} ;;
                        O*) line=$(printf '%b_' "${record#O}") || exit 2; line=${line%_} ;;
                        *) exit 2 ;;
                    esac
                    case "$line" in
                        /*|./*|../*) check_path "$line" "$1" ;;
                        */*)
                            first=$1/${line%%/*}
                            if [ -e "$first" ] || [ -L "$first" ]; then check_path "$line" "$1"; fi
                            ;;
                    esac
                    tokens=$(printf '%s\n' "$line" | grep -oE "\"[^\"]*\"|'[^']*'|[^[:space:]\"'$backtick=:;|&<>()]+")
                    case $? in 0) ;; 1) continue ;; *) exit 2 ;; esac
                    while IFS= read -r token; do
                        case "$token" in
                            \"*\") token=${token#\"}; token=${token%\"} ;;
                            \'*\') token=${token#\'}; token=${token%\'} ;;
                        esac
                        case "$token" in -?*=*) token=${token#*=} ;; esac
                        [ -z "$token" ] || check_path "$token" "$1"
                    done <<EOF
            $tokens
            EOF
                done
            }
            if [ -z "$mask" ]; then
                working=$(pwd -P) || exit 2
                arguments=$(arguments_as_lines) || exit 2
                check_text "$working" <<EOF
            $arguments
            EOF
            fi
            for process in /proc/[0-9]*; do
                [ "$process" = "/proc/$$" ] && continue
                [ -d "$process" ] || continue
                [ -r "$process/cmdline" ] && [ -r "$process/maps" ] && [ -r "$process/fd" ] || exit 2
                [ "$process/root" -ef "/proc/$$/root" ] && [ "$process/ns/mnt" -ef "/proc/$$/ns/mnt" ] || exit 2
                working=$(readlink "$process/cwd") || exit 2
                case "$working" in /*' (deleted)') exit 2 ;; /*) ;; *) exit 2 ;; esac
                if [ -z "$mask" ]; then
                    arguments=$(arguments_as_lines < "$process/cmdline") || exit 2
                    check_text "$working" <<EOF
            $arguments
            EOF
                fi
                # The kernel already reports resolved paths for mappings and handles.
                mappings=$(cat "$process/maps") || exit 2
                while read -r range perms offset device inode mapped; do
                    within_target "${mapped% (deleted)}"
                done <<EOF
            $mappings
            EOF
                for descriptor in "$process/cwd" "$process/exe" "$process"/fd/*; do
                    [ -L "$descriptor" ] || continue
                    value=$(readlink "$descriptor") || { [ ! -L "$descriptor" ] && continue; exit 2; }
                    within_target "${value% (deleted)}"
                done
            done
            if [ -n "$mask" ]; then
                [ "$(verify_mask)" = "$mask" ] || exit 2
                printf '%s\n' "$mask"
            fi
            exit 0
            SH;
        [$status, $mask] = Native::process([
            'docker',
            'exec',
            '-i',
            $container['Id'],
            'sh',
            '-c',
            $mountCheck."\n".$script,
            'parent-bind-consumer-check',
            $target,
            $coveringMount
        ], $main, capture: true, input: implode("\0", $configuration)."\0", timeout: 60);
        $id = substr($container['Id'], 0, 12);
        Native::require($status !== 3, 'Parent-mounted container consumes candidate directory: '.$id);
        if ($status === 0 && $mask !== '') {
            // Docker's tmpfs may be root-only. Keep the consumer scan under the configured identity;
            // use root only to prove the matched cover has no entries through which lookup can continue.
            $emptyCover = <<<'SH'
                mask=$(verify_mask) || exit 2
                entries=$(find "$coveringMount" -mindepth 1 -maxdepth 1 -print -quit) || exit 2
                [ -z "$entries" ] && [ "$(verify_mask)" = "$mask" ] || exit 2
                printf '%s\n' "$mask"
                SH;
            [$status, $verified, $error] = Native::process([
                'docker',
                'exec',
                '--user',
                '0:0',
                $container['Id'],
                'sh',
                '-c',
                $mountCheck."\n".$emptyCover,
                'parent-bind-empty-cover-check',
                $target,
                $coveringMount
            ], $main, capture: true, timeout: 60);
            Native::require(
                $status === 0 && $error === '' && $verified === $mask,
                'Parent-mounted container mask emptiness unavailable: '.$id
            );
        }
        Native::require(
            $status === 0,
            'Parent-mounted container process visibility unavailable with configured identity: '.$id
        );
    }

    /**
     * Returns a configured host path or false for ordinary Docker-managed storage
     *
     * @param array<string,mixed> $mount
     * @param array<string,mixed> $volume
     */
    private static function volumeSource(array $mount, array $volume): string|false
    {
        $uncertain = 'Unknown Docker volume storage ownership: '.$volume['Name'];
        Native::require(
            ($mount['Driver'] ?? null) === 'local' && ($volume['Driver'] ?? null) === 'local'
            && ($volume['Scope'] ?? null) === 'local' && array_key_exists('Options', $volume)
            && is_string($volume['Mountpoint'] ?? null) && str_starts_with($volume['Mountpoint'], '/')
            && ($mount['Source'] ?? null) === $volume['Mountpoint'],
            $uncertain
        );
        $options = $volume['Options'];
        if ($options === null || $options === []) {
            return false;
        }
        // These local-driver types leave the device unchanged. The bind operation comes from the flags.
        Native::require(
            is_array($options) && count($options) === 3
            && in_array($options['type'] ?? null, ['none', 'bind'], true)
            && is_string($options['device'] ?? null) && is_string($options['o'] ?? null),
            $uncertain
        );
        $flags = explode(',', $options['o']);
        // Moby's Linux mount parser sets or clears flags without replacing the bind device.
        // Propagation applies after the bind; an explicit remount can skip the initial bind entirely.
        Native::require(
            array_intersect($flags, ['bind', 'rbind']) !== []
            && array_diff($flags, [
                'bind', 'rbind', 'defaults',
                'ro', 'rw', 'dev', 'nodev', 'exec', 'noexec', 'suid', 'nosuid',
                'sync', 'async', 'dirsync', 'mand', 'nomand',
                'atime', 'noatime', 'diratime', 'nodiratime', 'relatime', 'norelatime', 'strictatime', 'nostrictatime',
                'private', 'rprivate', 'shared', 'rshared', 'slave', 'rslave', 'unbindable', 'runbindable'
            ]) === [],
            $uncertain
        );

        return $options['device'];
    }

    /**
     * Checks a multiply linked mount source for aliases in the protected tree
     */
    private static function checkFileAlias(string $source, string $directory, string $container): void
    {
        $sourceMetadata = @stat($source);
        Native::require(is_array($sourceMetadata), 'Docker bind path identity unavailable');
        if (($sourceMetadata['mode'] & 0170000) === 0040000 || $sourceMetadata['nlink'] < 2) {
            return;
        }
        foreach (self::tree($directory) as $path) {
            clearstatcache(true, $path);
            $entry = @lstat($path);
            Native::require(is_array($entry), 'Docker bind alias check unavailable');
            Native::require(
                $entry['dev'] !== $sourceMetadata['dev'] || $entry['ino'] !== $sourceMetadata['ino'],
                'Docker bind aliases the protected directory contents: '.substr($container, 0, 12)
            );
        }
    }

    /**
     * Resolves an existing bind or proves a missing component is outside the protected tree
     */
    private static function bindSource(mixed $source, string $directoryId): ?string
    {
        $uncertain = 'Docker bind source cannot be resolved; consumer visibility unavailable';
        Native::require(
            is_string($source) && str_starts_with($source, '/') && !str_contains($source, "\0"),
            $uncertain
        );
        clearstatcache(true);
        $resolved = realpath($source);
        if ($resolved !== false) {
            return $resolved;
        }

        $parent = '/';
        $parts = explode('/', trim($source, '/'));
        Native::require(array_intersect($parts, ['', '.', '..']) === [], $uncertain);
        foreach ($parts as $part) {
            Native::require(
                !isset(self::bindAncestors($parent)[$directoryId]),
                'Missing Docker bind overlaps the protected directory'
            );
            Native::require(is_dir($parent) && posix_access($parent, POSIX_R_OK | POSIX_X_OK), $uncertain);
            $entry = rtrim($parent, '/').'/'.$part;
            $resolved = realpath($entry);
            if ($resolved === false) {
                // PHP's file predicates alone cannot distinguish absent entries from failed lookup.
                Native::require(
                    @lstat($entry) === false && !posix_access($entry) && posix_get_last_error() === 2, // ENOENT
                    $uncertain
                );

                return null;
            }
            $parent = $resolved;
        }
        throw new RuntimeException($uncertain);
    }

    /**
     * Maps physical ancestors by identity, including case and Unicode aliases on macOS
     *
     * @return non-empty-array<string,string>
     */
    private static function bindAncestors(string $path): array
    {
        $ancestors = [];
        while (true) {
            clearstatcache(true, $path);
            $entry = @stat($path);
            Native::require(is_array($entry), 'Docker bind path identity unavailable');
            $ancestors[$entry['dev'].':'.$entry['ino']] ??= $path;
            if ($path === '/') {
                return $ancestors;
            }
            $path = dirname($path);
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
