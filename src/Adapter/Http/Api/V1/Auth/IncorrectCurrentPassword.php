<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Auth;

use Fight\Common\Application\Error\Exception\RuleViolation;

/**
 * Class IncorrectCurrentPassword
 *
 * Selects fixed field feedback for an admitted password change
 */
final class IncorrectCurrentPassword extends RuleViolation
{
}
