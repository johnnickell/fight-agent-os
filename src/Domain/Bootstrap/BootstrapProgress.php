<?php

declare(strict_types=1);

namespace App\Domain\Bootstrap;

use App\Domain\Authorization\TrustedOperator;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Internet\EmailAddress;

/**
 * Interface BootstrapProgress
 *
 * Inspects independent bootstrap commits without controlling admission or writing evidence
 */
interface BootstrapProgress
{
    /**
     * Reads safe committed facts for this invocation independently of a failed manager
     */
    public function inspect(UserId $userId, EmailAddress $email, TrustedOperator $operator): BootstrapState;
}
