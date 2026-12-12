<?php

declare(strict_types=1);

namespace App\Application\Authorization\Permission\QueryHandler;

use App\Domain\Authorization\Permission\Query\GetPermissionByName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionRepository;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\PermissionView;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;

/**
 * Class GetPermissionByNameHandler
 *
 * Resolves current catalog metadata for an exact permission name
 */
final readonly class GetPermissionByNameHandler implements QueryHandler
{
    /**
     * Constructs GetPermissionByNameHandler
     */
    public function __construct(private PermissionRepository $permissionRepository)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return GetPermissionByName::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): ?PermissionView
    {
        /** @var GetPermissionByName $query */
        $query = $queryMessage->payload();
        $permission = $this->permissionRepository->getByName($query->name());

        return $permission === null ? null : PermissionView::fromPermission($permission);
    }
}
