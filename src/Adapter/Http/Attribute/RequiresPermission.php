<?php

declare(strict_types=1);

namespace App\Adapter\Http\Attribute;

use Attribute;

/**
 * Class RequiresPermission
 *
 * Declares conjunctive current catalog permissions on an authenticated Action
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class RequiresPermission
{
    /**
     * Constructs RequiresPermission
     */
    public function __construct(private string $name, private bool $installation = false)
    {
    }

    /**
     * Returns the declared permission name
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Requires managed Super Admin installation admission for this permission
     */
    public function requiresInstallationAdmission(): bool
    {
        return $this->installation;
    }
}
