<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;

/**
 * Class Checkout
 *
 * Owns one linked Git common directory on the enrolled Host
 */
final readonly class Checkout
{
    public const int INITIAL_REVISION = 1;

    /**
     * Constructs Checkout
     *
     * Establishes the first linked location using the identity from the admitted intent
     */
    public function __construct(
        public CheckoutId $id,
        public WorkspaceId $workspaceId,
        public ProjectId $projectId,
        public HostId $hostId,
        public string $rootLocator,
        public string $commonDirectory
    ) {
    }
}
