<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Project\Command;

use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Command\Command;

/**
 * Class RestoreProject
 *
 * Restore a Project with explicit expected state
 */
final readonly class RestoreProject implements Command
{
    /**
     * Constructs RestoreProject
     *
     * Carries the admitted human and expected state
     */
    public function __construct(
        public WorkspaceId $workspaceId,
        public ProjectId $projectId,
        public UserId $actorId,
        public int $expectedRevision,
        public int $expectedSourceRevision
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
            $data['expected_revision'],
            $data['expected_source_revision']
        );
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'workspace_id'             => $this->workspaceId->toString(),
            'project_id'               => $this->projectId->toString(),
            'actor_id'                 => $this->actorId->toString(),
            'expected_revision'        => $this->expectedRevision,
            'expected_source_revision' => $this->expectedSourceRevision
        ];
    }
}
