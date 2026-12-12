<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Adapter\Http\Action\Api\V1\Users\GetUserAction;
use App\Adapter\Http\Action\Api\V1\Users\ListUsersAction;
use App\Adapter\Http\Attribute\QueryString;
use App\Adapter\Http\Responder\Api\V1\Users\UserDetailResponder;
use App\Adapter\Http\Responder\Api\V1\Users\UserDirectoryResponder;
use App\Application\AccessControl\User\QueryHandler\ListDirectoryUsersHandler;
use App\Domain\AccessControl\User\Query\ListDirectoryUsers;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\ListUsers;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Validation\Exception\ValidationException;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Messaging\Query\Query;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\ResultSet;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use InvalidArgumentException;
use LogicException;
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
 * Protects bounded package reads and credential-free responses after central authorization
 */
final class UsersReadActionsTest extends TestCase
{
    private GetUserAction $detail;
    private ListUsersAction $directory;
    private ServerRequestInterface $request;
    private User $actor;
    private User $target;
    private Role $role;
    private mixed $result;
    private string $fault = '';
    /** @var list<Query> */
    private array $queries = [];

    /**
     * Supplies package Views independently of the HTTP gate exercised by route tests
     */
    protected function setUp(): void
    {
        $now = new DateTimeImmutable('2026-11-02T12:00:00Z');
        $this->role = Role::defineManaged(
            RoleId::generate(),
            RoleName::fromString('ROLE_SUPER_ADMIN'),
            [],
            $now
        );
        $this->actor = User::invite(UserId::generate(), EmailAddress::fromString('reader@example.test'), $now);
        $this->target = User::invite(UserId::generate(), EmailAddress::fromString('target@example.test'), $now);
        $this->result = UserView::fromUser($this->target);
        $queryBus = $this->createStub(QueryBus::class);
        $queryBus->method('fetch')->willReturnCallback(function (Query $query) use ($queryBus): mixed {
            if ($query instanceof ListDirectoryUsers) {
                return (new ListDirectoryUsersHandler($queryBus))->handle(QueryMessage::create($query));
            }
            $this->queries[] = $query;
            if ($query instanceof GetUserById) {
                self::assertTrue($query->getUserId()->equals($this->target->getId()));
            }
            if ($query instanceof GetRoleById) {
                self::assertTrue($query->getRoleId()->equals($this->role->getId()));

                return match ($this->fault) {
                    'missing-role' => null,
                    'missing-reference' => throw new ResourceNotFound(),
                    'wrong-role' => 'private-result-marker',
                    'aliased-role' => RoleView::fromRole(Role::define(
                        RoleId::generate(),
                        RoleName::fromString('ROLE_OTHER'),
                        [],
                        $this->target->getCreatedAt()
                    )),
                    default => RoleView::fromRole($this->role)
                };
            }

            return $this->result;
        });
        $jsendResponseFactory = new JSendResponseFactory(new ResponseFactory(), new StreamFactory());
        $this->detail = new GetUserAction($queryBus, new UserDetailResponder($jsendResponseFactory));
        $this->directory = new ListUsersAction($queryBus, new UserDirectoryResponder($jsendResponseFactory));
        $route = $this->createStub(RouteInterface::class);
        $route->method('getArgument')->willReturn($this->target->getId()->toString());
        $this->request = (new ServerRequestFactory())->createServerRequest('GET', '/api/v1/users')
            ->withAttribute(QueryString::class, [])
            ->withAttribute(RouteContext::ROUTE, $route)
            ->withAttribute(RouteContext::ROUTE_PARSER, $this->createStub(RouteParserInterface::class))
            ->withAttribute(RouteContext::ROUTING_RESULTS, $this->createStub(RoutingResults::class));
    }

    /**
     * Preserves no assignments and returns only the documented no-store identity fields
     */
    public function testDetail(): void
    {
        $response = $this->detail->handle($this->request);
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)['data'];
        self::assertSame(['user_id', 'email', 'state', 'roles', 'created_at', 'updated_at'], array_keys($data));
        self::assertSame('target@example.test', $data['email']);
        self::assertSame([], $data['roles']);
        self::assertCount(1, $this->queries);
    }

    /**
     * Maps an authorized disappeared target to not found
     */
    public function testMissingTarget(): void
    {
        $this->result = null;
        $this->expectException(ResourceNotFound::class);
        $this->detail->handle($this->request);
    }

    /**
     * Rejects malformed identifiers before querying and never echoes their raw values
     */
    #[DataProvider('malformedIdentifiers')]
    public function testMalformedIdentifier(string $input): void
    {
        $route = $this->createStub(RouteInterface::class);
        $route->method('getArgument')->willReturn($input);
        try {
            $this->detail->handle($this->request->withAttribute(RouteContext::ROUTE, $route));
            self::fail('Malformed user identifier reached the response.');
        } catch (ValidationException $error) {
            self::assertSame(['user_id' => ['Invalid value.']], $error->getErrors());
            self::assertSame([], $this->queries);
        }
    }

    /**
     * Supplies invalid-length and invalid-format identifiers
     *
     * @return iterable<array{string}>
     */
    public static function malformedIdentifiers(): iterable
    {
        yield ['private'];
        yield [str_repeat('x', 36)];
    }

    /**
     * Rejects wrong-target or malformed user results rather than disclosing them
     */
    #[DataProvider('invalidDetail')]
    public function testInvalidDetail(bool $wrongTarget): void
    {
        $this->result = $wrongTarget ? UserView::fromUser($this->actor) : 'private-query-marker';
        $this->expectException(LogicException::class);
        $this->detail->handle($this->request);
    }

    /**
     * Supplies invalid identity and result type
     *
     * @return iterable<array{bool}>
     */
    public static function invalidDetail(): iterable
    {
        yield [false];
        yield [true];
    }

    /**
     * Queries safe roles without serializing package permission memberships or revisions
     */
    #[DataProvider('reads')]
    public function testRoles(bool $detail): void
    {
        $this->target->assignRole($this->role->getId(), $this->target->getCreatedAt());
        $view = UserView::fromUser($this->target);
        $this->result = $detail ? $view : new ResultSet(1, 25, 1, ArrayList::of(UserView::class)->replace([$view]));
        $response = ($detail ? $this->detail : $this->directory)->handle($this->request);
        $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)['data'];
        self::assertSame([
            ['name' => 'ROLE_SUPER_ADMIN', 'managed' => true]
        ], ($detail ? $data : $data['records'][0])['roles']);
        self::assertCount(2, $this->queries);
    }

    /**
     * Supplies both transport reads
     *
     * @return iterable<array{bool}>
     */
    public static function reads(): iterable
    {
        yield [false];
        yield [true];
    }

    /**
     * Refuses incomplete, malformed or aliased role Views for either endpoint
     */
    #[DataProvider('roleFailures')]
    public function testRoleFailures(bool $detail, string $fault): void
    {
        $this->fault = $fault;
        $this->target->assignRole($this->role->getId(), $this->target->getCreatedAt());
        $view = UserView::fromUser($this->target);
        $this->result = $detail ? $view : new ResultSet(1, 25, 1, ArrayList::of(UserView::class)->replace([$view]));
        $this->expectException(LogicException::class);
        ($detail ? $this->detail : $this->directory)->handle($this->request);
    }

    /**
     * Supplies unsupported role query results
     *
     * @return iterable<array{bool, string}>
     */
    public static function roleFailures(): iterable
    {
        yield [false, 'missing-reference'];
        foreach (['missing-role', 'wrong-role', 'aliased-role'] as $fault) {
            yield [true, $fault];
        }
    }

    /**
     * Preserves bounded explicit pagination and a genuinely empty page
     */
    public function testDirectoryPagination(): void
    {
        $this->result = new ResultSet(2, 3, 0, ArrayList::of(UserView::class));
        $response = $this->directory->handle($this->request->withAttribute(QueryString::class, [
            'page' => '2', 'per_page' => '3'
        ]));
        $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)['data'];
        self::assertSame([
            'page' => 2, 'per_page' => 3, 'total_pages' => 1, 'total_records' => 0, 'records' => []
        ], $data);
        self::assertInstanceOf(ListUsers::class, $this->queries[0]);
        self::assertSame([], $this->queries[0]->getPagination()->orderings());
        self::assertSame(3, $this->queries[0]->getPagination()->offset());
        self::assertSame(3, $this->queries[0]->getPagination()->limit());
    }

    /**
     * Dispatches only mapped public orderings through the package query
     *
     * @param array<string, string> $input
     * @param array<string, string> $expected
     */
    #[DataProvider('orderedDirectoryPages')]
    public function testDirectoryOrdering(array $input, array $expected): void
    {
        $this->result = new ResultSet(1, 25, 0, ArrayList::of(UserView::class));
        $this->directory->handle($this->request->withAttribute(QueryString::class, $input));
        self::assertInstanceOf(ListUsers::class, $this->queries[0]);
        self::assertSame($expected, $this->queries[0]->getPagination()->orderings());
    }

    /**
     * Supplies explicit and partially defaulted ordering controls
     *
     * @return iterable<array{array<string, string>, array<string, string>}>
     */
    public static function orderedDirectoryPages(): iterable
    {
        yield [['sort' => 'ID', 'order' => 'desc'], ['id' => 'DESC']];
        yield [['sort' => 'Created'], ['created_at' => 'ASC']];
        yield [['order' => 'desc'], ['created_at' => 'DESC']];
    }

    /**
     * Preserves page intent across the owned query message representation
     */
    public function testDirectoryQueryRoundTrip(): void
    {
        $payload = ['page' => 1000, 'per_page' => 100];
        self::assertSame($payload, ListDirectoryUsers::fromArray($payload)->toArray());
        $ordered = $payload + ['orderings' => ['id' => 'desc']];
        self::assertSame($ordered, ListDirectoryUsers::fromArray($ordered)->toArray());
    }

    /**
     * Refuses work beyond the directory bounds even without an HTTP request
     */
    #[DataProvider('invalidDirectoryPages')]
    public function testDirectoryRejectsInvalidBounds(int $page, int $perPage): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ListDirectoryUsers($page, $perPage);
    }

    /**
     * Supplies values immediately outside each bound
     *
     * @return iterable<array{int, int}>
     */
    public static function invalidDirectoryPages(): iterable
    {
        yield [0, 1];
        yield [1001, 1];
        yield [1, 0];
        yield [1, 101];
    }

    /**
     * Does not return two directory entries for the same User identity
     */
    public function testDuplicateDirectoryIdentity(): void
    {
        $user = UserView::fromUser($this->target);
        $this->result = new ResultSet(1, 25, 2, ArrayList::of(UserView::class)->replace([$user, $user]));
        $this->expectException(LogicException::class);
        $this->directory->handle($this->request);
    }
}
