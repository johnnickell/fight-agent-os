<?php

declare(strict_types=1);

use App\Application\Authorization\Permission\QueryHandler\GetPermissionByNameHandler;
use App\Application\Authorization\Role\QueryHandler\GetRoleByNameHandler;
use App\Application\Security\Session\QueryHandler\GetSessionOwnerHandler;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionRepository;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(GetPermissionByNameHandler::class, static fn(Container $container) =>
        new GetPermissionByNameHandler($container->get(PermissionRepository::class)));
    $container->set(GetRoleByNameHandler::class, static fn(Container $container) =>
        new GetRoleByNameHandler($container->get(RoleRepository::class)));
    $container->set(GetSessionOwnerHandler::class, static fn(Container $container) =>
        new GetSessionOwnerHandler($container->get(RefreshSessionRepository::class)));
    $container->get('messaging.query.router')->registerHandlers([
        GetPermissionByNameHandler::queryRegistration() => GetPermissionByNameHandler::class,
        GetRoleByNameHandler::queryRegistration()       => GetRoleByNameHandler::class,
        GetSessionOwnerHandler::queryRegistration()     => GetSessionOwnerHandler::class
    ]);
};
