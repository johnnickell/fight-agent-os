<?php

declare(strict_types=1);

namespace App\Application\AccessControl\User\View;

use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;

/**
 * Class DirectoryUser
 *
 * Pairs a safe User View with its resolved Roles
 */
final readonly class DirectoryUser
{
    /**
     * Constructs DirectoryUser
     *
     * @phpstan-param list<RoleView> $roles
     */
    public function __construct(private UserView $user, private array $roles)
    {
    }

    /**
     * Returns the package's safe User View
     */
    public function user(): UserView
    {
        return $this->user;
    }

    /**
     * Returns the resolved Roles
     *
     * @return list<RoleView>
     */
    public function roles(): array
    {
        return $this->roles;
    }
}
