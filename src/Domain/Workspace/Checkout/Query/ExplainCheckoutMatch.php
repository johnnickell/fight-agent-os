<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout\Query;

use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\WorktreeId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class ExplainCheckoutMatch
 */
final readonly class ExplainCheckoutMatch implements Query
{
    /**
     * Constructs ExplainCheckoutMatch
     */
    public function __construct(
        private WorkspaceId $workspaceId,
        private ProjectId $projectId,
        private HostId $hostId,
        private string $rootLocator,
        private string $relativePath,
        private UserId $actorId,
        private ?WorktreeId $worktreeId = null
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
            $data['root_locator'],
            $data['relative_path'],
            UserId::fromString($data['actor_id']),
            isset($data['worktree_id']) ? WorktreeId::fromString($data['worktree_id']) : null
        );
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'workspace_id'  => $this->workspaceId->toString(),
            'project_id'    => $this->projectId->toString(),
            'host_id'       => $this->hostId->toString(),
            'root_locator'  => $this->rootLocator,
            'relative_path' => $this->relativePath,
            'actor_id'      => $this->actorId->toString(),
            'worktree_id'   => $this->worktreeId?->toString()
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
     * Returns the actor id
     */
    public function getActorId(): UserId
    {
        return $this->actorId;
    }

    /**
     * Returns the worktree id
     */
    public function getWorktreeId(): ?WorktreeId
    {
        return $this->worktreeId;
    }
}
