<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Authorization\Permission\QueryHandler\GetPermissionByNameHandler;
use App\Application\Authorization\Role\QueryHandler\GetRoleByNameHandler;
use App\Application\Security\Session\QueryHandler\CheckAccessSessionHandler;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\QueryHandler\GetUserByIdHandler;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionRepository;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Adapter\Messaging\Query\QueryPipeline;
use Fight\Common\Adapter\Messaging\Query\Routing\InMemoryQueryRouter;
use Fight\Common\Adapter\Messaging\Query\RoutingQueryBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Application\Service\Container;

/**
 * Class AuthorityQueries
 *
 * Routes authority fixture reads through the package query pipeline
 */
final class AuthorityQueries
{
    /**
     * Registers the supplied handlers for a standalone fixture
     */
    public static function through(QueryHandler ...$handlers): QueryBus
    {
        $router = new InMemoryQueryRouter();
        foreach ($handlers as $handler) {
            $router->registerHandler($handler::queryRegistration(), $handler);
        }

        return new QueryPipeline(new RoutingQueryBus($router));
    }

    /**
     * Builds installation admission queries against the supplied repository fixtures
     */
    public static function installation(
        UserRepository $users,
        RoleRepository $roles,
        PermissionRepository $permissions
    ): QueryBus {
        return self::through(
            new GetUserByIdHandler($users),
            new GetRoleByNameHandler($roles),
            new GetPermissionByNameHandler($permissions)
        );
    }

    /**
     * Configures the access-session handler with the same controlled clock as the test token decoder
     */
    public static function withClock(Container $container, Clock $clock): QueryBus
    {
        $container->set(CheckAccessSessionHandler::class, static fn(Container $container) =>
            new CheckAccessSessionHandler(
                $container->get(UserRepository::class),
                $container->get(RefreshSessionRepository::class),
                $clock
            ));

        return $container->get(QueryBus::class);
    }
}
