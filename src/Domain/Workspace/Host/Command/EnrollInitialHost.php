<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Host\Command;

use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Command\Command;

/**
 * Class EnrollInitialHost
 *
 * Requests enrollment with an entry-generated identity and trusted operator attribution
 */
final readonly class EnrollInitialHost implements Command
{
    /**
     * Constructs EnrollInitialHost
     */
    public function __construct(private HostId $hostId, private WorkspaceId $workspaceId, private UserId $operatorId)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(
            HostId::fromString($data['host_id']),
            WorkspaceId::fromString($data['workspace_id']),
            UserId::fromString($data['operator_id'])
        );
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'host_id'      => $this->hostId->toString(),
            'workspace_id' => $this->workspaceId->toString(),
            'operator_id'  => $this->operatorId->toString()
        ];
    }

    /**
     * Returns the host id
     */
    public function getHostId(): HostId
    {
        return $this->hostId;
    }

    /**
     * Returns the workspace id
     */
    public function getWorkspaceId(): WorkspaceId
    {
        return $this->workspaceId;
    }

    /**
     * Returns the operator id
     */
    public function getOperatorId(): UserId
    {
        return $this->operatorId;
    }
}
