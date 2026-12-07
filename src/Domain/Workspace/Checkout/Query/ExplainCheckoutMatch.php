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
        public WorkspaceId $workspaceId,
        public ProjectId $projectId,
        public HostId $hostId,
        public string $rootLocator,
        public string $relativePath,
        public UserId $actorId,
        public ?WorktreeId $worktreeId = null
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
}
