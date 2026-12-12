<?php

declare(strict_types=1);

namespace App\Application\Authorization\Role\QueryHandler;

use App\Domain\Authorization\Role\Query\GetRoleByName;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;

/**
 * Class GetRoleByNameHandler
 *
 * Resolves current catalog metadata for an exact role name
 */
final readonly class GetRoleByNameHandler implements QueryHandler
{
    /**
     * Constructs GetRoleByNameHandler
     */
    public function __construct(private RoleRepository $roleRepository)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return GetRoleByName::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): ?RoleView
    {
        /** @var GetRoleByName $query */
        $query = $queryMessage->payload();
        $role = $this->roleRepository->getByName($query->name());

        return $role === null ? null : RoleView::fromRole($role);
    }
}
