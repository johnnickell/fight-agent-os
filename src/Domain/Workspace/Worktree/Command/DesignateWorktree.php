<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Worktree\Command;

use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\WorktreeId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Command\Command;

/**
 * Class DesignateWorktree
 *
 * Chooses an available linked Worktree at an expected Project checkout revision
 */
final readonly class DesignateWorktree implements Command
{
    /**
     * Constructs DesignateWorktree
     */
    public function __construct(
        private WorkspaceId $workspaceId,
        private ProjectId $projectId,
        private WorktreeId $worktreeId,
        private UserId $actorId,
        private int $expectedRevision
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
            WorktreeId::fromString($data['worktree_id']),
            UserId::fromString($data['actor_id']),
            $data['expected_revision']
        );
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'workspace_id'      => $this->workspaceId->toString(),
            'project_id'        => $this->projectId->toString(),
            'worktree_id'       => $this->worktreeId->toString(),
            'actor_id'          => $this->actorId->toString(),
            'expected_revision' => $this->expectedRevision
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
     * Returns the expected revision
     */
    public function getExpectedRevision(): int
    {
        return $this->expectedRevision;
    }
}
