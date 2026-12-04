<?php

declare(strict_types=1);

namespace App\Adapter\Installation;

use Closure;
use UnexpectedValueException;

/**
 * Class CheckoutRoot
 *
 * Reads only regular, owner-controlled Git metadata under one observed read-only mount
 */
final readonly class CheckoutRoot
{
    private int $device;
    private int $owner;
    /** @var Closure(string): (resource|false) */
    private Closure $openMetadata;

    /**
     * Constructs CheckoutRoot
     *
     * @phpstan-param (Closure(string): (resource|false))|null $openMetadata
     */
    public function __construct(
        public string $target,
        private string $hostPath,
        ?Closure $openMetadata = null
    ) {
        $this->openMetadata = $openMetadata ?? static fn (string $path) => @fopen($path, 'rb');
        if (!self::absolute($hostPath) || !self::absolute($target)) {
            throw new UnexpectedValueException();
        }
        clearstatcache(true);
        $stat = @lstat($target);
        if ($stat === false || !function_exists('posix_geteuid') || posix_geteuid() === 0) {
            throw new UnexpectedValueException();
        }
        $this->device = $stat['dev'];
        $this->owner = posix_geteuid();
        $this->directory($target);
    }

    /**
     * Maps an absolute host locator to the bind without opening the host path
     */
    public function map(string $path): ?string
    {
        if (!self::absolute($path)) {
            throw new UnexpectedValueException();
        }

        $contained = $path === $this->hostPath || str_starts_with($path, $this->hostPath.'/');

        return $contained ? $this->target.substr($path, strlen($this->hostPath)) : null;
    }

    /**
     * Validates each component and returns the identity of a searchable directory
     */
    public function directory(string $path): string
    {
        if (!$this->contains($path)) {
            throw new UnexpectedValueException();
        }
        $current = $this->target;
        $stat = $this->inspect($current, 0040000);
        $relative = substr($path, strlen($current) + 1);
        foreach ($relative === '' ? [] : explode('/', $relative) as $segment) {
            $current .= '/'.$segment;
            $stat = $this->inspect($current, 0040000);
        }

        if (realpath($path) !== $path) {
            throw new UnexpectedValueException();
        }

        return self::identity($stat);
    }

    /**
     * Classifies a child without following a symlink or traversing an unqualified parent
     */
    public function kind(string $path): ?int
    {
        $this->directory(dirname($path));
        if (!$this->contains($path)) {
            throw new UnexpectedValueException();
        }
        clearstatcache(true, $path);
        $stat = @lstat($path);

        return $stat === false ? null : $stat['mode'] & 0170000;
    }

    /**
     * Reads bounded metadata after validating the opened regular file against the observed locator
     *
     * This is observation, not a hardened writer against the approved local owner changing Git metadata.
     *
     * @return array{string, string}
     */
    public function file(string $path, int $limit = 4096): array
    {
        $parent = dirname($path);
        $parentIdentity = $this->directory($parent);
        if (!$this->contains($path)) {
            throw new UnexpectedValueException();
        }
        $stat = $this->inspect($path, 0100000);
        if ($stat['size'] > $limit || $stat['nlink'] !== 1) {
            throw new UnexpectedValueException();
        }
        $handle = ($this->openMetadata)($path);
        if ($handle === false) {
            throw new UnexpectedValueException();
        }
        try {
            $opened = fstat($handle);
            if (
                $opened === false || self::identity($opened) !== self::identity($stat) || $opened['nlink'] !== 1
                || $parentIdentity !== $this->directory($parent) || realpath($path) !== $path
            ) {
                throw new UnexpectedValueException();
            }
            $contents = stream_get_contents($handle, $limit + 1);
            if ($contents === false || strlen($contents) > $limit || strlen($contents) !== $stat['size']) {
                throw new UnexpectedValueException();
            }

            return [$contents, self::identity($stat)];
        } finally {
            fclose($handle);
        }
    }

    /**
     * Checks this path without reading it
     */
    public function contains(string $path): bool
    {
        return self::absolute($path) && ($path === $this->target || str_starts_with($path, $this->target.'/'));
    }

    /**
     * Rejects noncanonical paths before any access
     */
    private static function absolute(string $path): bool
    {
        return strlen($path) <= 4096 && str_starts_with($path, '/') && preg_match('/[\p{C}\\\\]/u', $path) === 0
            && array_intersect(explode('/', substr($path, 1)), ['', '.', '..']) === [];
    }

    /**
     * Represents an observed physical object, not a stable registration identity
     *
     * @param array{dev:int, ino:int, uid:int, gid:int, mode:int} $stat
     */
    private static function identity(array $stat): string
    {
        return implode(':', [$stat['dev'], $stat['ino'], $stat['uid'], $stat['gid'], $stat['mode']]);
    }

    /**
     * Checks for symlinks, unexpected mounts and metadata writable by a different owner
     *
     * @return array{dev:int, ino:int, uid:int, gid:int, mode:int, nlink:int, size:int}
     */
    private function inspect(string $path, int $type): array
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if (
            $stat === false || ($stat['mode'] & 0170000) !== $type || ($stat['mode'] & 0022) !== 0
            || $stat['uid'] !== $this->owner || $stat['dev'] !== $this->device
            || ($type === 0040000 && (!is_readable($path) || !is_executable($path)))
        ) {
            throw new UnexpectedValueException();
        }

        return $stat;
    }
}
