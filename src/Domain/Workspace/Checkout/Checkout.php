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
        private CheckoutId $id,
        private WorkspaceId $workspaceId,
        private ProjectId $projectId,
        private HostId $hostId,
        private string $commonPath,
        private string $commonIdentity,
        private bool $superseded = false,
        private ?string $commonDirectoryIdentity = null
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
            $observation->getCommonPath(),
            $observation->getCommonIdentity(),
            commonDirectoryIdentity: $observation->getCommonDirectoryIdentity()
        );
    }

    /**
     * Checks that this Checkout can be shared with a newly confirmed Worktree of the same Project and object
     */
    public function requireMatches(ProjectId $projectId, CheckoutContinuity $observation): void
    {
        if (
            !$this->projectId->equals($projectId) || $this->commonPath !== $observation->getCommonPath()
            || $this->commonIdentity !== $observation->getCommonIdentity()
        ) {
            throw new ProjectConflict('checkout_claim');
        }
    }

    /**
     * Returns the id
     */
    public function getId(): CheckoutId
    {
        return $this->id;
    }

    /**
     * Returns the workspace id
     */
    public function getWorkspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    /**
     * Returns the project id
     */
    public function getProjectId(): ProjectId
    {
        return $this->projectId;
    }

    /**
     * Returns the host id
     */
    public function getHostId(): HostId
    {
        return $this->hostId;
    }

    /**
     * Returns the common path
     */
    public function getCommonPath(): string
    {
        return $this->commonPath;
    }

    /**
     * Returns the common identity
     */
    public function getCommonIdentity(): string
    {
        return $this->commonIdentity;
    }

    /**
     * Returns the superseded
     */
    public function isSuperseded(): bool
    {
        return $this->superseded;
    }

    /**
     * Returns the common directory identity
     */
    public function getCommonDirectoryIdentity(): ?string
    {
        return $this->commonDirectoryIdentity;
    }

    /**
     * Returns the ordered facts used in v1 relink confirmation signatures
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return [
            'id'                      => $this->id,
            'workspaceId'             => $this->workspaceId,
            'projectId'               => $this->projectId,
            'hostId'                  => $this->hostId,
            'commonPath'              => $this->commonPath,
            'commonIdentity'          => $this->commonIdentity,
            'superseded'              => $this->superseded,
            'commonDirectoryIdentity' => $this->commonDirectoryIdentity
        ];
    }
}
