<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Project\SourceDescriptor;

/**
 * Class CheckoutEvidence
 *
 * Holds a bounded, private observation of one approved checkout, not filesystem or write authority
 */
final readonly class CheckoutEvidence
{
    private const int MARKER_FACT = 7;

    /** @var list<SourceDescriptor> */
    public array $sources;
    public string $worktree;
    public string $commonDirectory;
    public int $availableLinkedWorktrees;
    public int $unavailableLinkedWorktrees;
    public string $canonicalWorktree;
    public string $canonicalCommonDirectory;

    /** @var array<mixed> */
    private array $facts;

    /**
     * Constructs CheckoutEvidence
     *
     * The trusted observer supplies exact root revision, mount/access and object/owner/config shape facts.
     * Linked paths exclude the selected worktree. Unavailable paths are registered locators not opened.
     *
     * @phpstan-param list<string> $linkedPaths
     * @phpstan-param list<string> $unavailablePaths
     * @phpstan-param list<array{name: string, kind: 'url'|'pushurl', locator: string}> $remotes
     */
    public function __construct(
        public string $rootLocator,
        string $rootPath,
        string $worktreePath,
        string $commonDirectory,
        public string $adminDirectory,
        string $rootObservation,
        string $objectObservation,
        public bool $hasMarker,
        array $linkedPaths,
        array $unavailablePaths,
        array $remotes,
        public ?string $headKind = null,
        public ?string $nativeWriteObservation = null
    ) {
        if (
            !preg_match('/\Aroot:[a-z][a-z0-9-]{0,31}\z/', $rootLocator) || !self::canonicalPath($rootPath)
            || $rootObservation === '' || strlen($rootObservation) > 4096
            || $objectObservation === '' || strlen($objectObservation) > 16384
            || count($linkedPaths) + count($unavailablePaths) > 32 || count($remotes) > 32
            || ($nativeWriteObservation !== null && ($nativeWriteObservation === ''
                || strlen($nativeWriteObservation) > 4096))
        ) {
            throw new ProjectInputRejected();
        }
        foreach ([$worktreePath, $commonDirectory, $adminDirectory, ...$linkedPaths] as $path) {
            if (!self::canonicalPath($path) || ($path !== $rootPath && !str_starts_with($path, $rootPath.'/'))) {
                throw new ProjectInputRejected();
            }
        }
        foreach ($unavailablePaths as $path) {
            if (!self::canonicalPath($path)) {
                throw new ProjectInputRejected();
            }
        }
        $worktrees = [$worktreePath, ...$linkedPaths, ...$unavailablePaths];
        if (count(array_unique($worktrees)) !== count($worktrees)) {
            throw new ProjectInputRejected();
        }

        $sources = [];
        $remoteFacts = [];
        foreach ($remotes as $remote) {
            if (!preg_match('/\A[A-Za-z0-9._\/-]{1,128}\z/', $remote['name'])) {
                throw new ProjectInputRejected();
            }
            // Reject unsupported or potentially credential-bearing locators before any retention.
            $descriptor = SourceDescriptor::fromInput(['type' => 'git_network_v1', 'locator' => $remote['locator']]);
            $sources[$descriptor->key()] = $descriptor;
            $remoteFacts[] = [$remote['name'], $remote['kind'], $remote['locator']];
        }
        ksort($sources, SORT_STRING);
        usort($remoteFacts, static fn(array $a, array $b): int => strcmp(implode("\0", $a), implode("\0", $b)));
        sort($linkedPaths, SORT_STRING);
        sort($unavailablePaths, SORT_STRING);
        $this->sources = array_values($sources);
        $this->facts = [
            $rootLocator, $rootPath, $worktreePath, $commonDirectory, $adminDirectory,
            $rootObservation, $objectObservation, $hasMarker, $linkedPaths, $unavailablePaths, $remoteFacts,
            array_keys($sources), $nativeWriteObservation
        ];
        $this->canonicalWorktree = $worktreePath;
        $this->canonicalCommonDirectory = $commonDirectory;
        $this->worktree = substr($worktreePath, strlen($rootPath) + 1);
        $this->commonDirectory = substr($commonDirectory, strlen($rootPath) + 1);
        $this->availableLinkedWorktrees = count($linkedPaths);
        $this->unavailableLinkedWorktrees = count($unavailablePaths);
    }

    /**
     * Returns private equality-defining bytes; never use as serialized transport or audit data
     */
    public function canonical(): string
    {
        return serialize($this->facts);
    }

    /**
     * Returns the original non-marker facts after the exact marker readback is checked separately
     */
    public function firstLinkPredecessor(): string
    {
        $facts = $this->facts;
        $facts[self::MARKER_FACT] = false;

        return serialize($facts);
    }

    /**
     * Checks lexical shape as a second invariant, not a substitute for filesystem canonicalization
     */
    private static function canonicalPath(string $path): bool
    {
        return strlen($path) <= 4096 && str_starts_with($path, '/')
            && preg_match('/[\p{C}\\\\]/u', $path) === 0
            && array_intersect(explode('/', substr($path, 1)), ['', '.', '..']) === [];
    }
}
