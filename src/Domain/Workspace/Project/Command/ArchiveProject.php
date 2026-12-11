<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Project\Command;

use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Command\Command;

/**
 * Class ArchiveProject
 *
 * Archive a Project with explicit expected state
 */
final readonly class ArchiveProject implements Command
{
    /**
     * Constructs ArchiveProject
     *
     * Carries the admitted human and expected state
     */
    public function __construct(
        private WorkspaceId $workspaceId,
        private ProjectId $projectId,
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
            'actor_id'          => $this->actorId->toString(),
            'expected_revision' => $this->expectedRevision
        ];
    }

    /**
     * Returns the workspace ID
     */
    public function getWorkspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    /**
     * Returns the project ID
     */
    public function getProjectId(): ProjectId
    {
        return $this->projectId;
    }

    /**
     * Returns the actor ID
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
