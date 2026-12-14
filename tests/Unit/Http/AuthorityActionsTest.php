<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Adapter\Http\Action\Api\V1\Authority\CreateRoleAction;
use App\Adapter\Http\Action\Api\V1\Authority\GetPermissionAction;
use App\Adapter\Http\Action\Api\V1\Authority\GetRoleAction;
use App\Adapter\Http\Action\Api\V1\Authority\GetRoleMembershipAction;
use App\Adapter\Http\Action\Api\V1\Authority\GrantRolePermissionAction;
use App\Adapter\Http\Action\Api\V1\Authority\ListPermissionsAction;
use App\Adapter\Http\Action\Api\V1\Authority\ListRolesAction;
use App\Adapter\Http\Action\Api\V1\Authority\RemoveRoleAction;
use App\Adapter\Http\Action\Api\V1\Authority\RenameRoleAction;
use App\Adapter\Http\Action\Api\V1\Authority\RevokeRolePermissionAction;
use App\Adapter\Http\Api\V1\Authority\RolePermissionOutcome;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Attribute\QueryString;
use App\Adapter\Http\Responder\Api\V1\Authority\CatalogResponder;
use App\Adapter\Http\Responder\Api\V1\Authority\RoleMutationResponder;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthenticationContext;
use Fight\AccessControl\Domain\AccessControl\Permission\Permission;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\GetPermissionById;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\ListPermissions;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\PermissionView;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Command\CreateCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\GrantPermissionToCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RemoveCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RenameCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RevokePermissionFromCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\ListRoles;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Validation\Exception\ValidationException;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Interfaces\RouteInterface;
use Slim\Interfaces\RouteParserInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Routing\RouteContext;
use Slim\Routing\RoutingResults;

/**
 * Protects authority HTTP translation after central authentication
 */
final class AuthorityActionsTest extends TestCase
{
    private User $actor;
    private RoleId $roleId;
    private RoleRevision $revision;
    private JSendResponseFactory $jsendResponseFactory;
    private DateTimeImmutable $at;

    /**
     * Supplies exact actor, target and revision for HTTP admission
     */
    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-11-20T12:00:00Z');
        $this->actor = User::invite(UserId::generate(), EmailAddress::fromString('admin@example.test'), $this->at);
        $this->roleId = RoleId::generate();
        $this->revision = RoleRevision::initial();
        $this->jsendResponseFactory = new JSendResponseFactory(new ResponseFactory(), new StreamFactory());
    }

    /**
     * Rejects a missing or stale Role before dispatch, even when the stale request submits the same name
     */
    #[DataProvider('flags')]
    public function testRenameRejectsMissingOrStaleRole(bool $missing): void
    {
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::never())->method('execute');
        $queryBus = $this->createMock(QueryBus::class);
        $fetch = $queryBus->expects(self::once())->method('fetch')->with(new GetRoleById($this->roleId));
        if ($missing) {
            $fetch->willThrowException(new ResourceNotFound());
            $this->expectException(ResourceNotFound::class);
        } else {
            $fetch->willReturn(new RoleView(
                $this->roleId,
                RoleName::fromString('ROLE_RENAMED'),
                false,
                [],
                $this->revision->next()
            ));
            $this->expectException(StateConflict::class);
        }
        $action = new RenameRoleAction($commandBus, $queryBus, new RoleMutationResponder($this->jsendResponseFactory));
        $action->handle($this->request($this->roleId->toString()));
    }

    /**
     * Dispatches the submitted token for a change or no-op and returns the exact safe result
     */
    #[DataProvider('flags')]
    public function testRenameReturnsRequestResult(bool $sameName): void
    {
        $name = RoleName::fromString('ROLE_RENAMED');
        $queryBus = $this->createMock(QueryBus::class);
        $queryBus->expects(self::once())->method('fetch')->with(new GetRoleById($this->roleId))->willReturn(
            new RoleView(
                $this->roleId,
                $sameName ? $name : RoleName::fromString('ROLE_ORIGINAL'),
                false,
                [PermissionId::generate()],
                $this->revision
            )
        );
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::once())->method('execute')->with(new RenameCustomRole(
            $this->actor->getId(),
            $this->roleId,
            $name,
            $this->revision
        ));
        $action = new RenameRoleAction($commandBus, $queryBus, new RoleMutationResponder($this->jsendResponseFactory));

        $response = $action->handle($this->request($this->roleId->toString()));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([
            'role_id'  => $this->roleId->toString(),
            'name'     => 'ROLE_RENAMED',
            'managed'  => false,
            'revision' => ($sameName ? $this->revision : $this->revision->next())->toString()
        ], $body['data']);
    }

    /**
     * Returns the same identity sent to the void creation command
     */
    public function testCreateReturnsDispatchedIdentity(): void
    {
        $commandBus = $this->createMock(CommandBus::class);
        $createdId = null;
        $commandBus->expects(self::once())->method('execute')->willReturnCallback(
            static function (CreateCustomRole $command) use (&$createdId): void {
                $createdId = $command->getRoleId()->toString();
            }
        );
        $action = new CreateRoleAction($commandBus, new RoleMutationResponder(
            $this->jsendResponseFactory
        ));

        $response = $action->handle($this->request(''));
        self::assertSame(201, $response->getStatusCode());
        $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['role_id' => $createdId], $body['data']);
    }

    /**
     * Dispatches removal only with confirmation and the requested revision
     */
    #[DataProvider('flags')]
    public function testRemoveRequiresConfirmedRevision(bool $confirmed): void
    {
        $commandBus = $this->createMock(CommandBus::class);
        if ($confirmed) {
            $commandBus->expects(self::once())->method('execute')->with(new RemoveCustomRole(
                $this->actor->getId(),
                $this->roleId,
                $this->revision
            ));
        } else {
            $commandBus->expects(self::never())->method('execute');
            $this->expectException(ValidationException::class);
        }
        $action = new RemoveRoleAction($commandBus, new RoleMutationResponder(
            $this->jsendResponseFactory
        ));

        $response = $action->handle($this->request($this->roleId->toString(), $confirmed));
        self::assertSame(200, $response->getStatusCode());
    }

    /**
     * Preserves explicit page intent for each catalog
     */
    #[DataProvider('flags')]
    public function testCatalogPage(bool $roles): void
    {
        $queryBus = $this->createMock(QueryBus::class);
        $permission = $this->permission('READ_PERMISSIONS');
        $role = Role::define($this->roleId, RoleName::fromString('ROLE_READER'), [$permission->getId()], $this->at);
        if ($roles) {
            $records = ArrayList::of(RoleView::class)->replace([RoleView::fromRole($role)]);
        } else {
            $records = ArrayList::of(PermissionView::class)->replace([PermissionView::fromPermission($permission)]);
        }
        $queryBus->expects(self::once())->method('fetch')->willReturnCallback(
            static function (ListRoles|ListPermissions $query) use ($roles, $records): ResultSet {
                self::assertInstanceOf($roles ? ListRoles::class : ListPermissions::class, $query);
                self::assertSame(3, $query->getPagination()->offset());
                self::assertSame(3, $query->getPagination()->limit());
                self::assertSame(['name' => Pagination::DESC], $query->getPagination()->orderings());

                return new ResultSet(2, 3, 4, $records);
            }
        );
        $responder = new CatalogResponder($this->jsendResponseFactory);
        $action = $roles ? new ListRolesAction($queryBus, $responder) : new ListPermissionsAction(
            $queryBus,
            $responder
        );

        $response = $action->handle($this->request('')->withAttribute(QueryString::class, [
            'page' => '2', 'per_page' => '3', 'sort' => 'Name', 'order' => 'desc'
        ]));
        $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(2, $body['data']['page']);
        self::assertSame(4, $body['data']['total_records']);
        self::assertCount(1, $body['data']['records']);
        $record = $body['data']['records'][0];
        if ($roles) {
            self::assertSame($this->roleId->toString(), $record['role_id']);
            self::assertSame('ROLE_READER', $record['name']);
            self::assertArrayNotHasKey('permissions', $record);
        } else {
            self::assertSame($permission->getId()->toString(), $record['permission_id']);
            self::assertSame('READ_PERMISSIONS', $record['name']);
        }
    }

    /**
     * Rejects malformed IDs before dispatch and projects a valid detail View safely
     */
    #[DataProvider('details')]
    public function testCatalogDetail(bool $roles, bool $valid): void
    {
        $queryBus = $this->createMock(QueryBus::class);
        $responder = new CatalogResponder($this->jsendResponseFactory);
        $permission = $this->permission('READ_PERMISSIONS');
        $id = $roles ? $this->roleId : $permission->getId();
        $action = $roles ? new GetRoleAction($queryBus, $responder) : new GetPermissionAction($queryBus, $responder);
        if ($valid) {
            $queryBus->expects(self::once())->method('fetch')->with(
                $roles ? new GetRoleById($this->roleId) : new GetPermissionById($permission->getId())
            )->willReturn($roles ? RoleView::fromRole(Role::define(
                $this->roleId,
                RoleName::fromString('ROLE_SELECTED'),
                [],
                $this->at
            )) : PermissionView::fromPermission($permission));
        } else {
            $queryBus->expects(self::never())->method('fetch');
            $this->expectException(ValidationException::class);
        }

        $response = $action->handle($this->request($valid ? $id->toString() : 'not-an-id'));
        $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($id->toString(), $body['data'][$roles ? 'role_id' : 'permission_id']);
    }

    /**
     * Projects only actual assigned permissions and rejects malformed targets before fetching
     */
    #[DataProvider('flags')]
    public function testRoleMembership(bool $valid): void
    {
        $assigned = $this->permission('READ_USERS');
        $role = Role::define($this->roleId, RoleName::fromString('ROLE_SELECTED'), [$assigned->getId()], $this->at);
        $queryBus = $this->createMock(QueryBus::class);
        if ($valid) {
            $requests = [];
            $queryBus->expects(self::exactly(2))->method('fetch')->willReturnCallback(
                static function (GetRoleById|GetPermissionById $query) use (
                    $role,
                    $assigned,
                    &$requests
                ): RoleView|PermissionView {
                    $requests[] = $query;

                    if ($query instanceof GetRoleById) {
                        return RoleView::fromRole($role);
                    }

                    return PermissionView::fromPermission($assigned);
                }
            );
        } else {
            $queryBus->expects(self::never())->method('fetch');
            $this->expectException(ValidationException::class);
        }
        $action = new GetRoleMembershipAction(
            $queryBus,
            new CatalogResponder($this->jsendResponseFactory)
        );
        $response = $action->handle($this->request($valid ? $this->roleId->toString() : 'not-an-id'));
        self::assertEquals(
            [new GetRoleById($this->roleId), new GetPermissionById($assigned->getId())],
            $requests ?? []
        );
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([
            'role_id'     => $this->roleId->toString(),
            'revision'    => $role->getRevision()->toString(),
            'permissions' => [[
                'permission_id' => $assigned->getId()->toString(),
                'name'          => 'READ_USERS',
                'tier'          => 'SUPER_ADMIN_ONLY',
                'managed'       => true
            ]]
        ], $body['data']);
    }

    /**
     * Dispatches only confirmed path membership with the authenticated actor
     */
    #[DataProvider('details')]
    public function testPermissionDelegation(bool $grant, bool $confirmed): void
    {
        $commandBus = $this->createMock(CommandBus::class);
        $commandClass = RevokePermissionFromCustomRole::class;
        if ($grant) {
            $commandClass = GrantPermissionToCustomRole::class;
        }
        $command = new $commandClass(
            $this->actor->getId(),
            $this->roleId,
            PermissionId::fromString($this->roleId->toString()),
            $this->revision
        );
        $queryBus = $this->createMock(QueryBus::class);
        if ($confirmed) {
            $queryBus->expects(self::once())->method('fetch')->with(new GetRoleById($this->roleId))->willReturn(
                new RoleView($this->roleId, RoleName::fromString('ROLE_CUSTOM'), false, [], $this->revision)
            );
            $commandBus->expects(self::once())->method('execute')->with($command);
        } else {
            $queryBus->expects(self::never())->method('fetch');
            $commandBus->expects(self::never())->method('execute');
            $this->expectException(ValidationException::class);
        }
        $class = RevokeRolePermissionAction::class;
        if ($grant) {
            $class = GrantRolePermissionAction::class;
        }
        $action = new $class(
            new RolePermissionOutcome($queryBus, $commandBus),
            new RoleMutationResponder($this->jsendResponseFactory)
        );
        $response = $action->handle($this->request($this->roleId->toString(), $confirmed));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $expected = $grant ? $this->revision->next() : $this->revision;
        self::assertSame(
            ['status' => 'success', 'data' => ['revision' => $expected->toString()]],
            json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    /**
     * Rejects unauthenticated, malformed or stale permission intents before dispatch
     */
    #[DataProvider('delegationFailures')]
    public function testDelegationFailure(bool $grant, string $failure): void
    {
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::never())->method('execute');
        $class = RevokeRolePermissionAction::class;
        if ($grant) {
            $class = GrantRolePermissionAction::class;
        }
        $queryBus = $this->createMock(QueryBus::class);
        if ($failure === 'stale') {
            $queryBus->expects(self::once())->method('fetch')->with(new GetRoleById($this->roleId))->willReturn(
                new RoleView($this->roleId, RoleName::fromString('ROLE_CUSTOM'), false, [], $this->revision->next())
            );
        } else {
            $queryBus->expects(self::never())->method('fetch');
        }
        $action = new $class(
            new RolePermissionOutcome($queryBus, $commandBus),
            new RoleMutationResponder($this->jsendResponseFactory)
        );
        $request = $this->request($this->roleId->toString());
        if ($failure === 'authentication') {
            $request = $request->withoutAttribute(AuthenticationContext::class);
            $this->expectException(AuthenticationRequired::class);
        } elseif ($failure === 'stale') {
            $this->expectException(StateConflict::class);
        } else {
            $route = $this->createStub(RouteInterface::class);
            $route->method('getArgument')->willReturnMap([
                ['roleId', null, $this->roleId->toString()], ['permissionId', null, 'invalid']
            ]);
            $request = $request->withAttribute(RouteContext::ROUTE, $route);
            $this->expectException(ValidationException::class);
        }
        $action->handle($request);
    }

    /**
     * Supplies independent entry failure conditions
     *
     * @return iterable<array{bool, string}>
     */
    public static function delegationFailures(): iterable
    {
        foreach ([true, false] as $grant) {
            foreach (['authentication', 'permission', 'stale'] as $failure) {
                yield [$grant, $failure];
            }
        }
    }

    /**
     * Supplies both options
     *
     * @return iterable<array{bool}>
     */
    public static function flags(): iterable
    {
        yield [true];
        yield [false];
    }

    /**
     * Supplies valid and invalid identifiers for both catalog resources
     *
     * @return iterable<array{bool, bool}>
     */
    public static function details(): iterable
    {
        foreach ([true, false] as $roles) {
            yield [$roles, true];
            yield [$roles, false];
        }
    }

    /**
     * Provides an authenticated request with the route inputs already parsed
     */
    private function request(string $id, bool $confirmed = true): ServerRequestInterface
    {
        $route = $this->createStub(RouteInterface::class);
        $route->method('getArgument')->willReturnMap([['roleId', null, $id], ['permissionId', null, $id]]);

        return (new ServerRequestFactory())->createServerRequest('GET', '/')->withAttribute(
            AuthenticationContext::class,
            new AuthenticationContext($this->actor->getId(), RefreshSessionId::generate(), 1)
        )->withAttribute(JsonBody::class, [
            'name' => 'ROLE_RENAMED', 'expected_revision' => $this->revision->toString(), 'confirm' => $confirmed
        ])->withAttribute(QueryString::class, [])->withAttribute(RouteContext::ROUTE, $route)
            ->withAttribute(RouteContext::ROUTE_PARSER, $this->createStub(RouteParserInterface::class))
            ->withAttribute(RouteContext::ROUTING_RESULTS, $this->createStub(RoutingResults::class));
    }

    /**
     * Defines a managed and protected Permission
     */
    private function permission(string $name): Permission
    {
        return Permission::defineManaged(
            PermissionId::generate(),
            PermissionName::fromString($name),
            PermissionTier::SUPER_ADMIN_ONLY,
            $this->at
        );
    }
}
