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
        public WorkspaceId $workspaceId,
        public ProjectId $projectId,
        public WorktreeId $worktreeId,
        public UserId $actorId,
        public int $expectedRevision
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
}
