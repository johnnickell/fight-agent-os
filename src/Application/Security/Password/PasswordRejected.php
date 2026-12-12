<?php

declare(strict_types=1);

namespace App\Application\Security\Password;

use App\Domain\Security\Password\PasswordRejection;
use Fight\Common\Application\Error\Exception\RuleViolation;

/**
 * Class PasswordRejected
 *
 * Reports a safe rejection without candidate or lookup material
 */
final class PasswordRejected extends RuleViolation
{
    /**
     * Constructs PasswordRejected
     */
    public function __construct(private readonly PasswordRejection $reason)
    {
        parent::__construct('Password rejected: '.$reason->value);
    }

    /**
     * Returns the safe rejection reason
     */
    public function reason(): PasswordRejection
    {
        return $this->reason;
    }
}
