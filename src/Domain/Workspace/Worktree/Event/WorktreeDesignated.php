<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Worktree\Event;

use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Worktree\WorktreeId;
use Fight\Common\Domain\Messaging\Event\Event;

/**
 * Class WorktreeDesignated
 *
 * Reports a committed Dashboard selection
 */
final readonly class WorktreeDesignated implements Event
{
    /**
     * Constructs WorktreeDesignated
     *
     * Receives the selected IDs
     */
    public function __construct(private ProjectId $projectId, private WorktreeId $worktreeId)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(ProjectId::fromString($data['project_id']), WorktreeId::fromString($data['worktree_id']));
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['project_id' => $this->projectId->toString(), 'worktree_id' => $this->worktreeId->toString()];
    }
}
