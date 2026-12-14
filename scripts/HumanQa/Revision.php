<?php

declare(strict_types=1);

namespace Fight\HumanQa;

use Fight\Runtime\Native;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Class Revision
 *
 * Selects a fixed TASK commit and qualifies the host setup boundary
 */
final class Revision
{
    public const string OID = '/^[a-f0-9]{40}$/D';

    /**
     * Resolves explicit or TASK-owned published source before allocating anything
     *
     * @return array{string, string}
     */
    public static function select(string $root, string $main, string $task, ?string $ref): array
    {
        Native::require(preg_match('/^TASK-[0-9]{5}$/D', $task) === 1, 'Expected exact TASK-NNNNN');
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/planning/tasks'));
        $matches = [];
        foreach ($files as $file) {
            if ($file->getFilename() === substr($task, 5).'-TASK.md' && $file->isFile()) {
                $matches[] = $file->getPathname();
            }
        }
        Native::require(count($matches) === 1, 'Unknown or ambiguous TASK; no allocation performed');
        $record = Native::read($matches[0]);
        Native::require(preg_match('/\A---\n(.*?)^---$/ms', $record, $metadata) === 1
            && preg_match('/^id: '.$task.'$/m', $metadata[1]) === 1, 'Invalid TASK identity');
        if ($ref === null) {
            preg_match('/^pr:([^\n]*)$/m', $metadata[1], $field);
            $pullRequestNumber = trim($field[1] ?? '');
            $origin = Native::text(['git', 'remote', 'get-url', 'origin'], $main);
            $originPattern = '~^(?:git@github\.com:|https://github\.com/)([^/]+/[^/]+?)(?:\.git)?$~D';
            Native::require(
                preg_match($originPattern, $origin, $repositoryMatch) === 1
                && preg_match(
                    '~^https://github\.com/'.preg_quote($repositoryMatch[1], '~').'/pull/[1-9][0-9]*$~D',
                    $pullRequestNumber
                ) === 1,
                'No unambiguous TASK-owned publication; use --ref REVISION'
            );
            $proof = Native::query([
                'gh', 'pr', 'view', $pullRequestNumber, '--json', 'url,title,state,headRefName,headRefOid,baseRefName'
            ], $main);
            Native::require(
                ($proof['url'] ?? null) === $pullRequestNumber && str_starts_with($proof['title'] ?? '', $task.' — ')
                && preg_match('~^feature/'.strtolower($task).'(?:-[a-z0-9-]+)?$~D', $proof['headRefName'] ?? '') === 1
                && ($proof['baseRefName'] ?? null) === 'develop'
                && in_array($proof['state'] ?? null, ['OPEN', 'MERGED'], true)
                && preg_match(self::OID, $proof['headRefOid'] ?? '') === 1,
                'Publication identity/state ambiguous; use --ref REVISION'
            );
            $ref = $proof['headRefOid'];
            $source = $pullRequestNumber;
        } else {
            Native::require(
                $ref !== '' && !str_starts_with($ref, '-') && preg_match('/\s/u', $ref) === 0,
                'Invalid explicit revision'
            );
            $source = '--ref '.$ref;
        }
        $resolve = static fn (string $value): array => Native::process(
            [
                'git', '-c', 'core.warnAmbiguousRefs=true', 'rev-parse',
                '--verify', '--end-of-options', $value.'^{commit}'
            ],
            $main,
            capture: true
        );
        [$exit, $output, $error] = $resolve($ref);
        if ($exit !== 0) {
            $oid = $ref;
            if (preg_match(self::OID, $ref) !== 1) {
                $refs = [];
                foreach (
                    Native::lines(Native::text([
                    'git', 'ls-remote', 'origin', $ref, 'refs/heads/'.$ref, 'refs/tags/'.$ref, 'refs/tags/'.$ref.'^{}'
                    ], $main)) as $row
                ) {
                    [$value, $name] = explode("\t", $row, 2);
                    $refs[$name] = $value;
                }
                foreach (array_keys($refs) as $name) {
                    if (isset($refs[$name.'^{}'])) {
                        unset($refs[$name]);
                    }
                }
                Native::require(count($refs) === 1, 'Unavailable or ambiguous remote revision; use an exact full OID');
                $oid = reset($refs);
            }
            Native::require(preg_match(self::OID, $oid) === 1, 'Invalid remote revision');
            Native::run(['git', 'fetch', '--no-tags', 'origin', $oid], $main, capture: true);
            [$exit, $output, $error] = $resolve($oid);
        }
        Native::require($exit === 0 && trim($error) === '', 'Ambiguous or unavailable revision; use a full commit OID');
        $oid = trim($output);
        Native::require(preg_match(self::OID, $oid) === 1, 'Revision did not resolve to a full commit OID');

        return [$oid, $source];
    }

    /**
     * Checks the operator's fixed host wrappers, PHP bootstrap and Docker model
     */
    public static function qualify(string $root, string $oid): void
    {
        $paths = [
            '.config/wt.toml', '.dockerignore', 'compose.yaml', 'bin/composer', 'bin/client', 'bin/pi-dependencies',
            'bin/runtime', 'bin/database', 'bin/console', 'bin/validations',
            'scripts/runtime-php', 'scripts/runtime.php'
        ];
        foreach (['etc/docker', 'scripts/Runtime'] as $directory) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory));
            foreach ($files as $file) {
                if (!$file->isDir() || $file->isLink()) {
                    $paths[] = substr($file->getPathname(), strlen($root) + 1);
                }
            }
        }
        [$exit, $tree] = Native::process([
            'git', 'ls-tree', '-rz', $oid, '--', ...$paths, 'etc/docker', 'scripts/Runtime'
        ], $root, capture: true);
        Native::require($exit === 0, 'Cannot read selected host setup boundary');
        $observed = [];
        foreach (explode("\0", rtrim($tree, "\0")) as $row) {
            [$metadata, $path] = explode("\t", $row, 2);
            [$mode, $kind, $blob] = explode(' ', $metadata);
            $local = $root.'/'.$path;
            Native::require(
                in_array($mode, ['100644', '100755'], true) && $kind === 'blob'
                && is_file($local) && Native::canonical($local) === $local && !is_link($local),
                'Unsupported revision: unsafe setup path '.$path
            );
            [$status, $content] = Native::process(['git', 'cat-file', 'blob', $blob], $root, capture: true);
            Native::require(
                $status === 0 && Native::read($local) === $content
                && ((fileperms($local) & 0111) !== 0) === ($mode === '100755'),
                'Unsupported revision: changed host setup boundary '.$path
            );
            $observed[] = $path;
        }
        sort($observed);
        sort($paths);
        Native::require($paths === $observed, 'Unsupported revision: incomplete documented setup boundary');
        foreach (
            ['composer.lock', 'client/package-lock.json', 'docs/engineering/SUPER_ADMIN_BOOTSTRAP.md',
            'docs/engineering/INVITATION_EMAIL.md'] as $path
        ) {
            Native::require(
                str_starts_with(Native::text(['git', 'ls-tree', $oid, '--', $path], $root), '100644 blob '),
                'Unsupported revision: missing locked/documented synthetic setup '.$path
            );
        }
    }

    /**
     * Checks that Worktrunk and Git cannot run startup hooks
     */
    public static function creationHooks(string $checkout): void
    {
        foreach (['pre-switch', 'pre-start', 'post-start', 'post-switch'] as $phase) {
            Native::require(
                Native::text(['wt', 'hook', 'show', $phase, '--format=json'], $checkout) === '[]',
                'Unqualified effective Worktrunk '.$phase.' hook; no host execution authorized'
            );
        }
        [$exit, $hooksPath] = Native::process(['git', 'config', '--get', 'core.hooksPath'], $checkout, capture: true);
        Native::require(
            $exit === 1 || ($exit === 0 && str_starts_with(trim($hooksPath), '/')),
            'Relative/unavailable Git hooksPath cannot be qualified before allocation'
        );
        $hooks = Native::text(['git', 'rev-parse', '--path-format=absolute', '--git-path', 'hooks'], $checkout);
        Native::require(
            !is_executable($hooks.'/post-checkout'),
            'Executable Git post-checkout hook; no host execution authorized'
        );
    }
}
