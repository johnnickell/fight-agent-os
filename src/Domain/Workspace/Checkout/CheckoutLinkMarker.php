<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use InvalidArgumentException;

/**
 * Class CheckoutLinkMarker
 *
 * Encodes an intended on-disk marker from its known subjects, never from an observed marker
 */
final readonly class CheckoutLinkMarker
{
    public const string CONFIG_KEY = 'fightagentos.checkoutlink';

    private string $value;

    /**
     * Constructs CheckoutLinkMarker
     */
    public function __construct(
        WorkspaceId $workspaceId,
        ProjectId $projectId,
        HostId $hostId,
        CheckoutId $checkoutId,
        int $generation,
        CheckoutLinkOperationId $operationId
    ) {
        if ($generation < 1) {
            throw new InvalidArgumentException('Invalid checkout link generation.');
        }
        foreach ([$workspaceId, $projectId, $hostId, $checkoutId, $operationId] as $id) {
            if ($id->toString() === '00000000-0000-0000-0000-000000000000') {
                throw new InvalidArgumentException('Invalid checkout link identity.');
            }
        }
        $this->value = json_encode([
            'version'         => 1,
            'workspace_id'    => $workspaceId->toString(),
            'repository_id'   => $projectId->toString(),
            'host_id'         => $hostId->toString(),
            'checkout_id'     => $checkoutId->toString(),
            'link_generation' => $generation,
            'operation_id'    => $operationId->toString()
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * Returns the exact compact version 1 bytes for the common Git configuration
     */
    public function value(): string
    {
        return $this->value;
    }

    /**
     * Classifies complete raw observations without parsing or adopting untrusted values
     *
     * @param string[] $commonValues   Owned-key values from the common config, without includes
     * @param string[] $worktreeValues Owned-key values collected from worktree-local config, without includes
     */
    public function observeFirstLink(array $commonValues, array $worktreeValues): FirstLinkMarkerState
    {
        if ($worktreeValues !== []) {
            return FirstLinkMarkerState::CONFLICT;
        }
        if ($commonValues === []) {
            return FirstLinkMarkerState::ABSENT;
        }

        return $commonValues === [$this->value] ? FirstLinkMarkerState::INTENDED : FirstLinkMarkerState::CONFLICT;
    }
}
