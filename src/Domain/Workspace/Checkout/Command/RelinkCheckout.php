<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout\Command;

use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\WorktreeId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Command\Command;

/**
 * Class RelinkCheckout
 *
 * Reconfirms a retained physical link for the exact observed candidate
 */
final readonly class RelinkCheckout implements Command
{
    /**
     * Constructs RelinkCheckout
     */
    public function __construct(
        private WorkspaceId $workspaceId,
        private ProjectId $projectId,
        private HostId $hostId,
        private WorktreeId $worktreeId,
        private UserId $actorId,
        private string $rootLocator,
        private string $relativePath,
        private string $confirmation,
        private int $expectedRevision,
        private CheckoutId $replacementCheckoutId,
        private WorktreeId $replacementWorktreeId
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(
            WorkspaceId::fromString($data['workspace_id']),
            ProjectId::fromString($data['project_id']),
            HostId::fromString($data['host_id']),
            WorktreeId::fromString($data['worktree_id']),
            UserId::fromString($data['actor_id']),
            $data['root_locator'],
            $data['relative_path'],
            $data['confirmation'],
            $data['expected_revision'],
            CheckoutId::fromString($data['replacement_checkout_id']),
            WorktreeId::fromString($data['replacement_worktree_id'])
        );
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'workspace_id'            => $this->workspaceId->toString(),
            'project_id'              => $this->projectId->toString(),
            'host_id'                 => $this->hostId->toString(),
            'worktree_id'             => $this->worktreeId->toString(),
            'actor_id'                => $this->actorId->toString(),
            'root_locator'            => $this->rootLocator,
            'relative_path'           => $this->relativePath,
            'confirmation'            => $this->confirmation,
            'expected_revision'       => $this->expectedRevision,
            'replacement_checkout_id' => $this->replacementCheckoutId->toString(),
            'replacement_worktree_id' => $this->replacementWorktreeId->toString()
        ];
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
     * Returns the worktree id
     */
    public function getWorktreeId(): WorktreeId
    {
        return $this->worktreeId;
    }

    /**
     * Returns the actor id
     */
    public function getActorId(): UserId
    {
        return $this->actorId;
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
     * Returns the confirmation
     */
    public function getConfirmation(): string
    {
        return $this->confirmation;
    }

    /**
     * Returns the expected revision
     */
    public function getExpectedRevision(): int
    {
        return $this->expectedRevision;
    }

    /**
     * Returns the replacement checkout id
     */
    public function getReplacementCheckoutId(): CheckoutId
    {
        return $this->replacementCheckoutId;
    }

    /**
     * Returns the replacement worktree id
     */
    public function getReplacementWorktreeId(): WorktreeId
    {
        return $this->replacementWorktreeId;
    }
}
