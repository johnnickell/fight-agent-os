<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Project\Command;

use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\SourceChangeReason;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Command\Command;

/**
 * Class ChangeProjectSource
 *
 * Change Project source evidence with explicit expected state
 */
final readonly class ChangeProjectSource implements Command
{
    /**
     * Constructs ChangeProjectSource
     *
     * Carries the admitted human and expected state
     */
    public function __construct(
        private WorkspaceId $workspaceId,
        private ProjectId $projectId,
        private UserId $actorId,
        private int $expectedRevision,
        private int $expectedLifecycleRevision,
        private ProjectSources $sources,
        private SourceChangeReason $reason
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
            $data['expected_lifecycle_revision'],
            ProjectSources::fromArray($data['sources']),
            SourceChangeReason::from($data['reason'])
        );
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'workspace_id'                => $this->workspaceId->toString(),
            'project_id'                  => $this->projectId->toString(),
            'actor_id'                    => $this->actorId->toString(),
            'expected_revision'           => $this->expectedRevision,
            'expected_lifecycle_revision' => $this->expectedLifecycleRevision,
            'sources'                     => $this->sources->toArray(),
            'reason'                      => $this->reason->value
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

    /**
     * Returns the expected lifecycle revision
     */
    public function getExpectedLifecycleRevision(): int
    {
        return $this->expectedLifecycleRevision;
    }

    /**
     * Returns the sources
     */
    public function getSources(): ProjectSources
    {
        return $this->sources;
    }

    /**
     * Returns the reason
     */
    public function getReason(): SourceChangeReason
    {
        return $this->reason;
    }
}
