<?php

declare(strict_types=1);

namespace App\Adapter\Installation;

use Generator;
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

    /**
     * Constructs CheckoutRoot
     */
    public function __construct(
        public string $target,
        private string $hostPath,
        private CheckoutMetadata $metadata = new CheckoutMetadata()
    ) {
        if (!self::absolute($hostPath) || !self::absolute($target)) {
            throw new UnexpectedValueException();
        }
        clearstatcache(true);
        $stat = @($this->metadata->status)($target);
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
     * Projects a contained bind path into the verified canonical Host root
     */
    public function hostLocator(string $path): string
    {
        if (!$this->contains($path)) {
            throw new UnexpectedValueException();
        }

        return $this->hostPath.substr($path, strlen($this->target));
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

        if (($this->metadata->canonicalPath)($path) !== $path) {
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
        $stat = @($this->metadata->status)($path);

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
        $handle = @($this->metadata->open)($path, 'rb');
        if ($handle === false) {
            throw new UnexpectedValueException();
        }
        try {
            $opened = ($this->metadata->openStatus)($handle);
            if (
                $opened === false || self::identity($opened) !== self::identity($stat) || $opened['nlink'] !== 1
                || $parentIdentity !== $this->directory($parent) || ($this->metadata->canonicalPath)($path) !== $path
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
     * Reads entries incrementally so the observer can refuse excess registrations early
     *
     * @return Generator<int, string>
     */
    public function entries(string $path): Generator
    {
        $this->directory($path);
        $directory = @($this->metadata->openDirectory)($path);
        if ($directory === false) {
            throw new UnexpectedValueException();
        }
        try {
            while (($entry = ($this->metadata->nextEntry)($directory)) !== false) {
                if ($entry !== '.' && $entry !== '..') {
                    yield $path.'/'.$entry;
                }
            }
        } finally {
            ($this->metadata->closeDirectory)($directory);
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
        $stat = @($this->metadata->status)($path);
        if (
            $stat === false || ($stat['mode'] & 0170000) !== $type || ($stat['mode'] & 0022) !== 0
            || $stat['uid'] !== $this->owner || $stat['dev'] !== $this->device
            || ($type === 0040000 && (!($this->metadata->readable)($path) || !($this->metadata->searchable)($path)))
        ) {
            throw new UnexpectedValueException();
        }

        return $stat;
    }
}
