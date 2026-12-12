<?php

declare(strict_types=1);

namespace App\Application\Workspace\Worktree\View;

use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Worktree\WorktreeId;

/**
 * Class ProjectWorktreeView
 *
 * Reports a retained Worktree and only its safe current observations
 */
final readonly class ProjectWorktreeView
{
    /**
     * Constructs ProjectWorktreeView
     */
    public function __construct(
        private CheckoutId $checkoutId,
        private WorktreeId $worktreeId,
        private HostId $hostId,
        private string $rootLocator,
        private string $relativePath,
        private bool $available,
        private bool $superseded,
        private bool $designated,
        private ?string $headKind,
        private ?string $branch
    ) {
    }

    /**
     * Returns the checkout id
     */
    public function getCheckoutId(): CheckoutId
    {
        return $this->checkoutId;
    }

    /**
     * Returns the worktree id
     */
    public function getWorktreeId(): WorktreeId
    {
        return $this->worktreeId;
    }

    /**
     * Returns the host id
     */
    public function getHostId(): HostId
    {
        return $this->hostId;
    }

    /**
     * Returns the root locator
     */
    public function getRootLocator(): string
    {
        return $this->rootLocator;
    }

    /**
     * Returns the relative path
     */
    public function getRelativePath(): string
    {
        return $this->relativePath;
    }

    /**
     * Returns the available
     */
    public function isAvailable(): bool
    {
        return $this->available;
    }

    /**
     * Returns the superseded
     */
    public function isSuperseded(): bool
    {
        return $this->superseded;
    }

    /**
     * Returns the designated
     */
    public function isDesignated(): bool
    {
        return $this->designated;
    }

    /**
     * Returns the head kind
     */
    public function getHeadKind(): ?string
    {
        return $this->headKind;
    }

    /**
     * Returns the branch
     */
    public function getBranch(): ?string
    {
        return $this->branch;
    }
}
