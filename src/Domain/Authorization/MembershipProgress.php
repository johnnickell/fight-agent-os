<?php

declare(strict_types=1);

namespace App\Domain\Authorization;

/**
 * Interface MembershipProgress
 *
 * Reads committed membership and evidence for the specific invocation
 */
interface MembershipProgress
{
    /**
     * Reads only the supplied corrective invocation and exact target
     */
    public function inspect(OperatorMembershipEvidence $evidence): MembershipState;
}
