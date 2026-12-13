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
    /** @var list<SourceDescriptor> */
    private array $sources;
    private string $worktree;
    private string $commonDirectory;
    private int $availableLinkedWorktrees;
    private int $unavailableLinkedWorktrees;
    private string $canonicalCommonDirectory;
    private string $approvalIdentity;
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
        private string $rootLocator,
        string $rootPath,
        string $worktreePath,
        string $commonDirectory,
        private string $adminDirectory,
        string $rootObservation,
        string $objectObservation,
        private bool $hasMarker,
        array $linkedPaths,
        array $unavailablePaths,
        array $remotes,
        private ?string $headKind = null,
        private ?CheckoutContinuity $continuity = null,
        private ?string $branch = null
    ) {
        if (
            !preg_match('/\Aroot:[a-z][a-z0-9-]{0,31}\z/', $rootLocator) || !self::canonicalPath($rootPath)
            || $rootObservation === '' || strlen($rootObservation) > 4096
            || $objectObservation === '' || strlen($objectObservation) > 16384
            || count($linkedPaths) + count($unavailablePaths) > 32 || count($remotes) > 32
            || ($branch !== null && ($headKind !== 'branch' || !preg_match('~\A[A-Za-z0-9._/-]{1,255}\z~', $branch)))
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
        usort($remoteFacts, static fn(array $leftRemote, array $rightRemote): int => strcmp(
            implode("\0", $leftRemote),
            implode("\0", $rightRemote)
        ));
        sort($linkedPaths, SORT_STRING);
        sort($unavailablePaths, SORT_STRING);
        $this->sources = array_values($sources);
        $this->facts = [
            $rootLocator, $rootPath, $worktreePath, $commonDirectory, $adminDirectory,
            $rootObservation, $objectObservation, $hasMarker, $linkedPaths, $unavailablePaths, $remoteFacts,
            array_keys($sources), $headKind, $continuity, $branch === null ? null : hash('sha256', $branch)
        ];
        $this->approvalIdentity = hash('sha256', serialize([$rootLocator, $rootPath, $rootObservation]));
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
     * Returns the sources
     *
     * @return list<SourceDescriptor>
     */
    public function getSources(): array
    {
        return $this->sources;
    }

    /**
     * Returns the worktree
     */
    public function getWorktree(): string
    {
        return $this->worktree;
    }

    /**
     * Returns the common directory
     */
    public function getCommonDirectory(): string
    {
        return $this->commonDirectory;
    }

    /**
     * Returns the available linked worktrees
     */
    public function getAvailableLinkedWorktrees(): int
    {
        return $this->availableLinkedWorktrees;
    }

    /**
     * Returns the unavailable linked worktrees
     */
    public function getUnavailableLinkedWorktrees(): int
    {
        return $this->unavailableLinkedWorktrees;
    }

    /**
     * Returns the canonical common directory
     */
    public function getCanonicalCommonDirectory(): string
    {
        return $this->canonicalCommonDirectory;
    }

    /**
     * Returns the approval identity
     */
    public function getApprovalIdentity(): string
    {
        return $this->approvalIdentity;
    }

    /**
     * Returns the root locator
     */
    public function getRootLocator(): string
    {
        return $this->rootLocator;
    }

    /**
     * Returns the admin directory
     */
    public function getAdminDirectory(): string
    {
        return $this->adminDirectory;
    }

    /**
     * Returns the has marker
     */
    public function hasMarker(): bool
    {
        return $this->hasMarker;
    }

    /**
     * Returns the head kind
     */
    public function getHeadKind(): ?string
    {
        return $this->headKind;
    }

    /**
     * Returns the continuity
     */
    public function getContinuity(): ?CheckoutContinuity
    {
        return $this->continuity;
    }

    /**
     * Returns the branch
     */
    public function getBranch(): ?string
    {
        return $this->branch;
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
