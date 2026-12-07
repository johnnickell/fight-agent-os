<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;

/**
 * Class Checkout
 *
 * Records one confirmed Git common directory on an installation Host
 */
final readonly class Checkout
{
    /**
     * Constructs Checkout
     *
     * Receives the durable identity and its confirmed locator evidence
     */
    public function __construct(
        public CheckoutId $id,
        public WorkspaceId $workspaceId,
        public ProjectId $projectId,
        public HostId $hostId,
        public string $commonPath,
        public string $commonIdentity,
        public bool $superseded = false,
        public ?string $commonDirectoryIdentity = null
    ) {
    }

    /**
     * Updates common-directory evidence without replacing the Checkout identity
     */
    public function reconfirm(CheckoutContinuity $observation): self
    {
        return new self(
            $this->id,
            $this->workspaceId,
            $this->projectId,
            $this->hostId,
            $observation->commonPath,
            $observation->commonIdentity,
            commonDirectoryIdentity: $observation->commonDirectoryIdentity
        );
    }

    /**
     * Checks that this Checkout can be shared with a newly confirmed Worktree of the same Project and object
     */
    public function requireMatches(ProjectId $projectId, CheckoutContinuity $observation): void
    {
        if (
            !$this->projectId->equals($projectId) || $this->commonPath !== $observation->commonPath
            || $this->commonIdentity !== $observation->commonIdentity
        ) {
            throw new ProjectConflict('checkout_claim');
        }
    }
}
