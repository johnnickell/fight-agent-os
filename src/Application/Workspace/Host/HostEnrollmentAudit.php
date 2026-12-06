<?php

declare(strict_types=1);

namespace App\Application\Workspace\Host;

use App\Domain\Workspace\Host\Host;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Interface HostEnrollmentAudit
 */
interface HostEnrollmentAudit
{
    /**
     * Records explicit enrollment and operator attribution in the owning transaction
     */
    public function record(Host $host, UserId $operatorId): void;
}
