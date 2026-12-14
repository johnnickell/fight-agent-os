<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Http\Action\Api\V1\Authority\GetRoleAction;
use App\Adapter\Persistence\AccessControl\Role\PostgresRoleRepository;
use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Adapter\Persistence\Locking\AuthorizationReferenceFences;
use App\Adapter\Persistence\RefreshSessionRecords;
use App\Adapter\Security\AccessToken\AccessJwt;
use App\Adapter\Security\AccessToken\AuthenticateAccessToken;
use App\Domain\Authorization\InstallationManagedPolicy;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Cache\QueryCacheProfile;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Result;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthoritativePrincipalResolver;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidence;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\Command\ReconcileManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetCredential;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrant;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantRepository;
use Fight\AccessControl\Domain\AccessControl\Permission\Permission;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionRepository;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\GetPermissionById;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\ListPermissions;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\AccessControl\Domain\AccessControl\Role\Event\CustomRolePermissionGranted;
use Fight\AccessControl\Domain\AccessControl\Role\Event\CustomRoleRenamed;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\ListRoles;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\Command\DeleteUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\DisableUser;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\Support\AccessTokens;
use Tests\Support\AuthorityQueries;
use Tests\Support\CatalogQueryProbe;
use Tests\Support\SecretObservability;
use Tooling\OpenApi\Document;

/**
 * Exercises the real guarded catalogs, configured query pipeline and PostgreSQL authority
 */
final class AuthorityCatalogApiTest extends TestCase
{
    use SecretObservability;

    private Connection $connection;
    private Container $container;
    /** @var App<Container> */
    private App $app;
    private User $actor;
    private RefreshSession $session;
    private string $token;
    /** @var array<string, string|false> */
    private array $environment = [];
    private CatalogQueryProbe $probe;
    /** @var (Closure(array<array-key, mixed>): void)|null */
    private ?Closure $afterRead = null;

    /**
     * Boots actual routes against the guarded task test database
     */
    protected function setUp(): void
    {
        foreach (['DATABASE_URL', 'APP_ACCESS_TOKEN_CONFIG'] as $name) {
            $this->environment[$name] = getenv($name);
        }
        $url = (string) getenv('TEST_DATABASE_URL');
        $guard = new DatabaseTargetGuard(explode(',', (string) getenv('TEST_DATABASE_ALLOWED_HOST')));
        $expected = $guard->assertConfigured((string) getenv('APP_ENV'), $url);
        $this->connection = DriverManager::getConnection(new DsnParser([
            'postgres' => 'pdo_pgsql', 'postgresql' => 'pdo_pgsql'
        ])->parse($url));
        $guard->assertConnected($this->connection, $expected);
        $this->connection->executeStatement('TRUNCATE users, roles, permissions, audit_evidence CASCADE');
        $accessTokenFixture = new AccessTokens();
        $accessTokenFixture->clock->time = new DateTimeImmutable('2026-10-20T12:00:00Z');
        $now = $accessTokenFixture->clock->now()->modify('-1 minute');
        putenv('DATABASE_URL='.$url);
        putenv('APP_ACCESS_TOKEN_CONFIG='.json_encode($accessTokenFixture->configuration, JSON_THROW_ON_ERROR));
        $container = require dirname(__DIR__, 3).'/config/services.php';
        self::assertInstanceOf(Container::class, $container);
        $this->container = $container;
        $reader = new class ($this->connection->getParams(), $this->connection->getDriver()) extends Connection {
            /** @var (Closure(array<array-key, mixed>): void)|null */
            public ?Closure $afterQuery = null;

            /**
             * @inheritDoc
             */
            public function executeQuery(
                string $sql,
                array $params = [],
                array $types = [],
                ?QueryCacheProfile $qcp = null
            ): Result {
                $result = parent::executeQuery($sql, $params, $types, $qcp);
                ($this->afterQuery)?->__invoke($params);

                return $result;
            }
        };
        $reader->afterQuery = function (array $parameters): void {
            ($this->afterRead)?->__invoke($parameters);
        };
        $container->set(Connection::class, static fn(): Connection => $reader);
        $this->observeJourneyDiagnostics($container);
        $container->set(Clock::class, static fn(): Clock => $accessTokenFixture->clock);
        $container->set(AccessJwt::class, static fn(): AccessJwt => $accessTokenFixture->jwt);
        $container->set(AuthenticateAccessToken::class, static fn(Container $container) => new AuthenticateAccessToken(
            $accessTokenFixture->jwt,
            AuthorityQueries::withClock($container, $accessTokenFixture->clock)
        ));
        $container->set(AuthoritativePrincipalResolver::class, static fn(Container $container) =>
            new AuthoritativePrincipalResolver(
                $container->get(UserRepository::class),
                $container->get(RefreshSessionRepository::class),
                $container->get(RoleRepository::class),
                $container->get(PermissionRepository::class),
                $accessTokenFixture->clock
            ));
        AppFactory::setContainer($container);
        AppFactory::setResponseFactory(new ResponseFactory());
        /** @var App<Container> $app */
        $app = AppFactory::create();
        $container->set(App::class, static fn(): App => $app);
        require dirname(__DIR__, 3).'/config/routes.php';
        require dirname(__DIR__, 3).'/config/middleware.php';
        $this->app = $app;
        $container->get(CommandBus::class)->execute(new ReconcileManagedPolicy(
            $container->get(ManagedPolicy::class)
        ));
        $this->actor = User::invite(UserId::generate(), EmailAddress::fromString('catalog@example.test'), $now);
        $this->actor->activate(
            PasswordHash::fromString((string) password_hash('fixture-password', PASSWORD_BCRYPT, ['cost' => 4])),
            $now
        );
        $this->actor->assignRole(RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID), $now);
        $container->get(Connection::class)->transactional(
            fn() => $container->get(UserRepository::class)->add($this->actor)
        );
        $this->session = RefreshSession::start(
            RefreshSessionId::generate(),
            $this->actor->getId(),
            RefreshCredential::fromString(bin2hex(random_bytes(32))),
            $now,
            $now->modify('+1 day'),
            $now->modify('+2 days'),
            $this->actor->getAuthenticationVersion(),
            false
        );
        $this->connection->transactional(fn() => RefreshSessionRecords::insert($this->connection, $this->session));
        $claims = $accessTokenFixture->claims();
        $claims['sub'] = $this->actor->getId()->toString();
        $claims['sid'] = $this->session->getId()->toString();
        $claims['auth_version'] = $this->actor->getAuthenticationVersion();
        $this->token = $accessTokenFixture->signed(json_encode($claims, JSON_THROW_ON_ERROR));
        $this->probe = new CatalogQueryProbe([
            GetPermissionById::class, ListPermissions::class, GetRoleById::class, ListRoles::class
        ]);
        $container->get('messaging.query.bus')->addFilter($this->probe);
    }

    /**
     * Restores environment without touching another runtime or database
     */
    protected function tearDown(): void
    {
        foreach ($this->environment as $name => $value) {
            putenv($value === false ? $name : $name.'='.$value);
        }
        $this->connection->close();
    }

    /**
     * Allows each exact permission and denies the other catalog before dispatch
     */
    #[DataProvider('catalogs')]
    public function testPermissionMatrix(string $catalog, string $required): void
    {
        $id = $this->connection->fetchOne('SELECT id FROM '.$catalog.' ORDER BY id LIMIT 1');
        foreach (['/api/v1/'.$catalog, '/api/v1/'.$catalog.'/'.$id] as $path) {
            $this->assertResponse($this->request($path, false), 401);
            $this->assertQueries(0);
        }
        $this->connection->executeStatement(
            'DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE name = ?)',
            [$required]
        );
        foreach (['/api/v1/'.$catalog, '/api/v1/'.$catalog.'/'.$id, '/api/v1/'.$catalog.'/invalid'] as $path) {
            $this->assertResponse($this->request($path), 403);
            $this->assertQueries(0);
        }
        $other = $catalog === 'roles' ? 'permissions' : 'roles';
        $this->assertResponse($this->request('/api/v1/'.$other), 200);
        $this->assertQueries(1);
    }

    /**
     * Supplies distinct read authority names
     *
     * @return iterable<array{string, string}>
     */
    public static function catalogs(): iterable
    {
        yield ['roles', 'READ_ROLES'];
        yield ['permissions', 'READ_PERMISSIONS'];
    }

    /**
     * Sorts the authorized role catalog before slicing pages without changing creation order
     */
    public function testRoleNameOrderingAcrossPages(): void
    {
        $now = new DateTimeImmutable('2026-01-01T00:00:00Z');
        $repository = $this->container->get(RoleRepository::class);
        $this->container->get(Connection::class)->transactional(function () use ($repository, $now): void {
            $repository->add(Role::define(RoleId::generate(), RoleName::fromString('ROLE_ZULU'), [], $now));
            $repository->add(Role::define(
                RoleId::generate(),
                RoleName::fromString('ROLE_ALPHA'),
                [],
                $now->modify('+1 day')
            ));
        });
        $created = $this->connection->fetchFirstColumn('SELECT name FROM roles ORDER BY created_at, id');
        $alphabetical = $created;
        sort($alphabetical, SORT_STRING);
        self::assertNotSame($created, $alphabetical);

        $newestFirst = $this->connection->fetchFirstColumn('SELECT name FROM roles ORDER BY created_at DESC, id');
        $cases = [
            ['Name', 'asc', $alphabetical],
            ['Name', 'desc', array_reverse($alphabetical)],
            ['Created', 'asc', $created],
            ['Created', 'desc', $newestFirst]
        ];
        foreach ($cases as [$sort, $order, $names]) {
            foreach ($names as $index => $name) {
                $path = '/api/v1/roles?sort='.$sort.'&order='.$order.'&per_page=1&page='.($index + 1);
                $data = $this->assertResponse($this->request($path), 200)['data'];
                self::assertSame(count($names), $data['total_records']);
                self::assertSame(count($names), $data['total_pages']);
                self::assertSame([$name], array_column($data['records'], 'name'));
            }
        }
    }

    /**
     * Returns explicit managed/custom Views and deterministic disjoint tied-timestamp pages
     */
    public function testSafeViewsAndPagination(): void
    {
        $now = new DateTimeImmutable('2026-01-01T00:00:00Z');
        $permission = Permission::define(PermissionId::generate(), PermissionName::fromString('CUSTOM_READ'), $now);
        $role = Role::define(RoleId::generate(), RoleName::fromString('ROLE_CUSTOM'), [$permission->getId()], $now);
        $this->container->get(Connection::class)->transactional(function () use ($role, $permission): void {
            $this->container->get(PermissionRepository::class)->add($permission);
            $this->container->get(RoleRepository::class)->add($role);
        });
        foreach (['roles', 'permissions'] as $catalog) {
            $expected = $this->connection->fetchFirstColumn('SELECT id FROM '.$catalog.' ORDER BY created_at, id');
            $ids = [];
            foreach (range(1, count($expected)) as $page) {
                $path = '/api/v1/'.$catalog.'?page='.$page.'&per_page=1';
                $response = $this->request($path);
                $data = $this->assertResponse($response, 200)['data'];
                self::assertSame($page, $data['page']);
                self::assertSame(1, $data['per_page']);
                self::assertCount(1, $data['records']);
                self::assertSame($data, $this->assertResponse($this->request($path), 200)['data']);
                $record = $data['records'][0];
                $key = $catalog === 'roles' ? 'role_id' : 'permission_id';
                $ids[] = $record[$key];
                $single = $this->assertResponse($this->request('/api/v1/'.$catalog.'/'.$record[$key]), 200)['data'];
                self::assertSame($record, $single);
                $fields = ['role_id', 'name', 'managed', 'revision'];
                if ($catalog === 'permissions') {
                    $fields = ['permission_id', 'name', 'tier', 'managed'];
                }
                self::assertSame($fields, array_keys($record));
            }
            self::assertSame($expected, $ids);
            $expectedDescending = $this->connection->fetchFirstColumn('SELECT id FROM '.$catalog.' ORDER BY id DESC');
            $idKey = $catalog === 'roles' ? 'role_id' : 'permission_id';
            foreach ($expectedDescending as $offset => $id) {
                $query = '?page='.($offset + 1).'&per_page=1&sort=ID&order=desc';
                $sorted = $this->assertResponse($this->request('/api/v1/'.$catalog.$query), 200)['data'];
                self::assertSame(count($expectedDescending), $sorted['total_records']);
                self::assertSame([$id], array_column($sorted['records'], $idKey));
            }
            $response = $this->request('/api/v1/'.$catalog.'?page=1000&per_page=100');
            $empty = $this->assertResponse($response, 200)['data'];
            self::assertSame([], $empty['records']);
        }
        $custom = $this->assertResponse($this->request('/api/v1/roles/'.$role->getId()->toString()), 200)['data'];
        self::assertSame([
            'role_id'  => $role->getId()->toString(),
            'name'     => 'ROLE_CUSTOM',
            'managed'  => false,
            'revision' => $role->getRevision()->toString()
        ], $custom);
        $response = $this->request('/api/v1/permissions/'.$permission->getId()->toString());
        $custom = $this->assertResponse($response, 200)['data'];
        self::assertSame('ADMIN_SAFE', $custom['tier']);
        self::assertFalse($custom['managed']);
    }

    /**
     * Shows only the assignments of authorized managed and custom roles
     */
    public function testRoleMembershipRequiresBothCatalogPermissions(): void
    {
        $now = new DateTimeImmutable('2026-01-01T00:00:00Z');
        $permission = Permission::define(PermissionId::generate(), PermissionName::fromString('CUSTOM_READ'), $now);
        $role = Role::define(RoleId::generate(), RoleName::fromString('ROLE_CUSTOM'), [$permission->getId()], $now);
        $this->container->get(Connection::class)->transactional(function () use ($role, $permission): void {
            $this->container->get(PermissionRepository::class)->add($permission);
            $this->container->get(RoleRepository::class)->add($role);
        });
        $path = '/api/v1/roles/'.$role->getId()->toString().'/permissions';
        $this->assertResponse($this->request($path, false), 401);
        $this->assertQueries(0);
        $operation = '/api/v1/roles/{roleId}/permissions';
        $data = $this->assertResponse($this->request($path), 200, $operation)['data'];
        self::assertSame($role->getId()->toString(), $data['role_id']);
        self::assertSame($role->getRevision()->toString(), $data['revision']);
        self::assertSame([[
            'permission_id' => $permission->getId()->toString(),
            'name'          => 'CUSTOM_READ',
            'tier'          => 'ADMIN_SAFE',
            'managed'       => false
        ]], $data['permissions']);

        $managedId = InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID;
        $managed = $this->assertResponse(
            $this->request('/api/v1/roles/'.$managedId.'/permissions'),
            200,
            $operation
        )['data'];
        $expected = $this->connection->fetchFirstColumn(
            'SELECT permission_id FROM role_permissions WHERE role_id = ? ORDER BY permission_id',
            [$managedId]
        );
        $actual = array_column($managed['permissions'], 'permission_id');
        sort($actual, SORT_STRING);
        self::assertNotEmpty($expected);
        self::assertSame($expected, $actual);
    }

    /**
     * Keeps the role revision and empty membership together when a grant commits during the read
     */
    public function testRoleMembershipUsesOneSnapshot(): void
    {
        $now = new DateTimeImmutable('2026-01-01T00:00:00Z');
        $permission = Permission::define(PermissionId::generate(), PermissionName::fromString('CUSTOM_READ'), $now);
        $role = Role::define(RoleId::generate(), RoleName::fromString('ROLE_CUSTOM'), [], $now);
        $roleRepository = new PostgresRoleRepository(
            $this->connection,
            new AuthorizationReferenceFences($this->connection)
        );
        $this->container->get(Connection::class)->transactional(function () use ($role, $permission): void {
            $this->container->get(PermissionRepository::class)->add($permission);
            $this->container->get(RoleRepository::class)->add($role);
        });
        $id = $role->getId()->toString();
        $granted = $role->grantPermissionToCustom($permission->getId(), $now->modify('+1 second'));
        $this->afterRead = function (array $parameters) use ($id, $roleRepository, $role, $granted): void {
            if (!in_array($id, $parameters, true)) {
                return;
            }
            // The reader has a PostgreSQL result; commit on a separate connection before it continues.
            $this->afterRead = null;
            self::assertTrue($this->connection->transactional(fn() => $roleRepository->replace($role, $granted)));
        };

        $response = $this->request('/api/v1/roles/'.$id.'/permissions');
        $data = $this->assertResponse($response, 200, '/api/v1/roles/{roleId}/permissions')['data'];
        self::assertNull($this->afterRead, 'The grant must commit during the read.');
        self::assertSame($role->getRevision()->toString(), $data['revision']);
        self::assertSame([], $data['permissions']);
    }

    /**
     * Denies membership before query dispatch without either exact read permission
     */
    #[TestWith(['READ_ROLES'])]
    #[TestWith(['READ_PERMISSIONS'])]
    public function testDeniesRoleMembershipBeforeDispatch(string $permission): void
    {
        $this->connection->executeStatement(
            'DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE name = ?)',
            [$permission]
        );
        $path = '/api/v1/roles/'.InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID.'/permissions';
        $this->assertResponse($this->request($path), 403);
        $this->assertQueries(0);
    }

    /**
     * Sorts the whole permission catalog by name before taking each page
     */
    public function testPermissionNameOrderingAcrossPages(): void
    {
        $names = $this->connection->fetchFirstColumn('SELECT name FROM permissions');
        sort($names, SORT_STRING);
        self::assertGreaterThan(10, count($names));
        foreach (['asc' => $names, 'desc' => array_reverse($names)] as $order => $expected) {
            $actual = [];
            foreach (array_chunk($expected, 10) as $index => $chunk) {
                $path = '/api/v1/permissions?per_page=10&sort=Name&order='.$order.'&page='.($index + 1);
                $page = $this->assertResponse($this->request($path), 200)['data'];
                self::assertSame(count($expected), $page['total_records']);
                self::assertCount(count($chunk), $page['records']);
                array_push($actual, ...array_column($page['records'], 'name'));
            }
            self::assertSame($expected, $actual);
        }
    }

    /**
     * Rejects invalid sources, IDs, bounds and ordering before package queries
     */
    #[DataProvider('invalidInput')]
    public function testInput(string $suffix): void
    {
        foreach (['roles', 'permissions'] as $catalog) {
            $this->assertResponse($this->request('/api/v1/'.$catalog.$suffix), 400);
            $this->assertQueries(0);
        }
    }

    /**
     * Supplies real query parser and path failures
     *
     * @return iterable<array{string}>
     */
    public static function invalidInput(): iterable
    {
        $suffixes = [
            '/invalid', '?page=0', '?page=1001', '?per_page=0', '?per_page=101', '?page=-1', '?page=1.5',
            '?page=1&page=2', '?per_page[]=1', '?order=name', '?page=', '?page=%GG',
            '?sort=Unknown', '?search=role', '?filters=e30'
        ];
        foreach ($suffixes as $suffix) {
            yield [$suffix];
        }
    }

    /**
     * Keeps absence safe and refuses undeclared catalog mutation methods
     */
    public function testNotFoundAndNoMutations(): void
    {
        $targets = ['roles' => RoleId::generate()->toString(), 'permissions' => PermissionId::generate()->toString()];
        foreach ($targets as $catalog => $id) {
            $this->assertResponse($this->request('/api/v1/'.$catalog.'/'.$id), 404);
            foreach (['POST', 'PATCH', 'PUT', 'DELETE'] as $method) {
                foreach (['/api/v1/'.$catalog, '/api/v1/'.$catalog.'/'.$id] as $path) {
                    $declared = $catalog === 'roles' && (($method === 'POST' && $path === '/api/v1/roles')
                        || (in_array($method, ['PATCH', 'DELETE'], true) && $path !== '/api/v1/roles'));
                    self::assertSame($declared ? 400 : 405, $this->request($path, true, $method)->getStatusCode());
                }
            }
        }
        $this->assertQueries(2);
    }

    /**
     * Refuses changed protected policy on the next HTTP request without dispatching the catalog query
     */
    public function testChangedProtectedTier(): void
    {
        $this->assertResponse($this->request('/api/v1/roles'), 200);
        $this->connection->executeStatement("UPDATE permissions SET tier = 'ADMIN_SAFE' WHERE name = 'READ_ROLES'");
        $this->container->set(GetRoleAction::class, static function (): never {
            self::fail('A denied Action must not be constructed.');
        });
        $this->assertResponse($this->request('/api/v1/roles'), 403);
        $this->assertResponse($this->request('/api/v1/roles/not-an-id'), 403);
        $this->assertQueries(1);
    }

    /**
     * Removes stale assignment authority between successive real requests
     */
    public function testRevokedAuthority(): void
    {
        $this->assertResponse($this->request('/api/v1/permissions'), 200);
        $this->connection->executeStatement(
            'DELETE FROM user_role_assignments WHERE user_id = ?',
            [$this->actor->getId()->toString()]
        );
        $this->assertResponse($this->request('/api/v1/permissions'), 403);
        $this->assertQueries(1);
    }

    /**
     * Creates from a name only and returns just the generated identity actually persisted
     */
    public function testNameOnlyCreation(): void
    {
        $created = $this->mutation('POST', '/api/v1/roles', ['name' => 'ROLE_GENERATED'], 201)['data'];
        $id = RoleId::fromString($created['role_id']);
        $stored = $this->container->get(RoleRepository::class)->getById($id);
        self::assertNotNull($stored);
        self::assertSame('ROLE_GENERATED', $stored->getName()->toString());
        self::assertFalse($stored->isManaged());
        self::assertSame(['role_id' => $id->toString()], $created);
        $this->assertQueries(0);
        self::assertSame($id->toString(), $this->connection->fetchOne(
            "SELECT subject_id FROM audit_evidence WHERE action = 'role.created'"
        ));
        $other = $this->mutation('POST', '/api/v1/roles', ['name' => 'ROLE_ANOTHER'], 201)['data'];
        self::assertFalse($id->equals(RoleId::fromString($other['role_id'])));
        self::assertSame(2, $this->roleAuditCount());
    }

    /**
     * Rejects even a valid supplied creation identity without persistence or audit
     */
    public function testRejectsCallerCreationId(): void
    {
        $id = RoleId::generate()->toString();
        $this->mutation('POST', '/api/v1/roles', ['name' => 'ROLE_INJECTED', 'role_id' => $id], 400);
        self::assertFalse($this->connection->fetchOne('SELECT id FROM roles WHERE id = ?', [$id]));
        self::assertSame(0, (int) $this->connection->fetchOne(
            "SELECT count(*) FROM roles WHERE name = 'ROLE_INJECTED'"
        ));
        self::assertSame(0, $this->roleAuditCount());
    }

    /**
     * Carries exact displayed revisions through create, no-op rename, stale conflict and confirmed removal
     */
    public function testCustomRoleJourney(): void
    {
        $legacyId = RoleId::generate()->toString();
        $this->connection->insert('audit_evidence', [
            'actor_id'     => $this->actor->getId()->toString(),
            'action'       => 'role.custom_removed',
            'subject_type' => 'role',
            'subject_id'   => $legacyId,
            'context'      => '{}'
        ]);
        $legacyRow = $this->connection->fetchAssociative(
            'SELECT * FROM audit_evidence WHERE subject_id = ?',
            [$legacyId]
        );
        self::assertIsArray($legacyRow);
        $created = $this->mutation('POST', '/api/v1/roles', ['name' => 'ROLE_CUSTOM'], 201);
        $id = $created['data']['role_id'];
        $before = $this->assertResponse($this->request('/api/v1/roles/'.$id), 200)['data'];
        $revision = $before['revision'];
        $same = $this->mutation(
            'PATCH',
            '/api/v1/roles/'.$id,
            ['name' => 'ROLE_CUSTOM', 'expected_revision' => $revision],
            200
        );
        self::assertSame($before, $same['data']);
        self::assertSame(2, $this->roleAuditCount());
        $renamed = $this->mutation(
            'PATCH',
            '/api/v1/roles/'.$id,
            ['name' => 'ROLE_RENAMED', 'expected_revision' => $revision],
            200
        );
        self::assertNotSame($revision, $renamed['data']['revision']);
        $this->mutation(
            'DELETE',
            '/api/v1/roles/'.$id,
            ['expected_revision' => $renamed['data']['revision'], 'confirm' => false],
            400
        );
        $this->mutation(
            'DELETE',
            '/api/v1/roles/'.$id,
            ['expected_revision' => $renamed['data']['revision'], 'confirm' => true],
            200
        );
        self::assertFalse($this->connection->fetchOne('SELECT id FROM roles WHERE id = ?', [$id]));
        self::assertSame($legacyRow, $this->connection->fetchAssociative(
            'SELECT * FROM audit_evidence WHERE subject_id = ?',
            [$legacyId]
        ));
        $audits = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT actor_id, action, subject_id, context FROM audit_evidence
WHERE subject_type = 'role' AND subject_id = ? ORDER BY id
SQL, [$id]);
        self::assertSame(
            ['role.created', 'role.renamed', 'role.removed'],
            array_column($audits, 'action')
        );
        foreach ($audits as $audit) {
            self::assertSame($this->actor->getId()->toString(), $audit['actor_id']);
            self::assertSame($id, $audit['subject_id']);
            self::assertIsString($audit['context']);
            $payload = json_decode($audit['context'], true, flags: JSON_THROW_ON_ERROR);
            self::assertIsArray($payload);
            $evidence = AuditEvidence::fromArray($payload);
            self::assertEquals($payload, $evidence->toArray());
            self::assertSame($audit['action'], $evidence->action()->value);
            self::assertSame($id, $evidence->getSubject()->getId()->toString());
            self::assertInstanceOf(UserId::class, $evidence->actorId());
            self::assertSame($this->actor->getId()->toString(), $evidence->actorId()->toString());
        }
    }

    /**
     * Rejects stale intent atomically without recording success or substituting current authority
     */
    #[DataProvider('staleOperations')]
    public function testStaleRoleIntent(string $method): void
    {
        $created = $this->mutation('POST', '/api/v1/roles', ['name' => 'ROLE_CUSTOM'], 201);
        $id = $created['data']['role_id'];
        $revision = $this->assertResponse($this->request('/api/v1/roles/'.$id), 200)['data']['revision'];
        $current = $this->mutation(
            'PATCH',
            '/api/v1/roles/'.$id,
            ['name' => 'ROLE_RENAMED', 'expected_revision' => $revision],
            200
        );
        $body = $method === 'DELETE' ? ['confirm' => true] : ['name' => 'ROLE_RENAMED'];
        $body['expected_revision'] = $revision;
        $this->mutation($method, '/api/v1/roles/'.$id, $body, 409);
        self::assertSame($current['data']['revision'], $this->connection->fetchOne(
            'SELECT revision FROM roles WHERE id = ?',
            [$id]
        ));
        self::assertSame(2, $this->roleAuditCount());
    }

    /**
     * Supplies both stale token mutations
     *
     * @return iterable<array{string}>
     */
    public static function staleOperations(): iterable
    {
        yield ['PATCH'];
        yield ['DELETE'];
    }

    /**
     * Accepts only each exact operation permission, independently of catalog visibility
     */
    #[DataProvider('roleOperations')]
    public function testMutationPermissions(string $method, string $required): void
    {
        $created = $this->mutation('POST', '/api/v1/roles', ['name' => 'ROLE_CUSTOM'], 201);
        $id = $created['data']['role_id'];
        $revision = $this->assertResponse($this->request('/api/v1/roles/'.$id), 200)['data']['revision'];
        $this->connection->executeStatement(
            'DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE name <> ?)',
            [$required]
        );
        $path = $method === 'POST' ? '/api/v1/roles' : '/api/v1/roles/'.$id;
        $body = match ($method) {
            'POST' => ['name' => 'ROLE_OTHER'],
            'PATCH' => ['name' => 'ROLE_RENAMED', 'expected_revision' => $revision],
            default => ['confirm' => true, 'expected_revision' => $revision]
        };
        $this->mutation($method, $path, $body, $method === 'POST' ? 201 : 200);
        $this->connection->executeStatement('DELETE FROM role_permissions');
        $this->mutation($method, $path, $body, 403);
    }

    /**
     * Supplies the operation permission matrix
     *
     * @return iterable<array{string, string}>
     */
    public static function roleOperations(): iterable
    {
        yield ['POST', 'CREATE_ROLES'];
        yield ['PATCH', 'UPDATE_ROLES'];
        yield ['DELETE', 'DELETE_ROLES'];
    }

    /**
     * Rejects spoofed actors, injected grants, duplicate names, managed targets and retained assignments
     */
    public function testMutationSecurity(): void
    {
        $injected = ['actor_id' => $this->actor->getId()->toString(), 'permission_ids' => [], 'managed' => false];
        foreach ($injected as $field => $value) {
            $this->mutation(
                'POST',
                '/api/v1/roles',
                ['name' => 'ROLE_CUSTOM', $field => $value],
                400
            );
        }
        self::assertSame(0, $this->roleAuditCount());
        self::assertSame(0, (int) $this->connection->fetchOne("SELECT count(*) FROM roles WHERE name = 'ROLE_CUSTOM'"));
        $created = $this->mutation('POST', '/api/v1/roles', ['name' => 'ROLE_CUSTOM'], 201);
        $id = $created['data']['role_id'];
        $this->mutation('POST', '/api/v1/roles', ['name' => 'ROLE_CUSTOM'], 409);
        $this->mutation('PATCH', '/api/v1/roles/'.$id, ['name' => 'ROLE_OTHER'], 400);
        $this->mutation('PATCH', '/api/v1/roles/'.$id, ['name' => 'ROLE_OTHER', 'expected_revision' => 'invalid'], 400);
        $managed = $this->container->get(RoleRepository::class)->getById(
            RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID)
        );
        $this->mutation(
            'PATCH',
            '/api/v1/roles/'.$managed->getId()->toString(),
            ['name' => 'ROLE_OTHER', 'expected_revision' => $managed->getRevision()->toString()],
            409
        );
        $this->mutation(
            'DELETE',
            '/api/v1/roles/'.$managed->getId()->toString(),
            ['confirm' => true, 'expected_revision' => $managed->getRevision()->toString()],
            409
        );
        $user = User::invite(
            UserId::generate(),
            EmailAddress::fromString('reference@example.test'),
            new DateTimeImmutable('2026-10-20T12:00:00Z')
        );
        $user->assignRole(RoleId::fromString($id), $user->getCreatedAt());
        $this->container->get(Connection::class)->transactional(
            fn() => $this->container->get(UserRepository::class)->add($user)
        );
        $revision = $this->assertResponse($this->request('/api/v1/roles/'.$id), 200)['data']['revision'];
        $this->mutation(
            'DELETE',
            '/api/v1/roles/'.$id,
            ['confirm' => true, 'expected_revision' => $revision],
            409
        );
        self::assertSame($id, $this->connection->fetchOne('SELECT id FROM roles WHERE id = ?', [$id]));
    }

    /**
     * Rolls back Role persistence when required consumer audit fails
     */
    #[TestWith(['POST'])]
    #[TestWith(['PATCH'])]
    #[TestWith(['DELETE'])]
    public function testRoleAuditRollback(string $method): void
    {
        $created = $this->mutation('POST', '/api/v1/roles', ['name' => 'ROLE_ORIGINAL'], 201)['data'];
        $id = $created['role_id'];
        $revision = $this->assertResponse($this->request('/api/v1/roles/'.$id), 200)['data']['revision'];
        $before = $this->connection->fetchAssociative('SELECT * FROM roles WHERE id = ?', [$id]);
        $logHandler = $this->captureExpectedFailure();
        $path = $method === 'POST' ? '/api/v1/roles' : '/api/v1/roles/'.$id;
        $body = match ($method) {
            'POST' => ['name' => 'ROLE_ROLLBACK'],
            'PATCH' => ['name' => 'ROLE_ROLLBACK', 'expected_revision' => $revision],
            default => ['confirm' => true, 'expected_revision' => $revision]
        };
        $this->connection->executeStatement(<<<'SQL'
ALTER TABLE audit_evidence ADD CONSTRAINT role_audit_test_abort CHECK (subject_type <> 'role') NOT VALID
SQL);
        try {
            self::assertSame(['status' => 'error', 'message' => 'Internal server error.'], $this->mutation(
                $method,
                $path,
                $body,
                500
            ));
        } finally {
            $this->connection->executeStatement('ALTER TABLE audit_evidence DROP CONSTRAINT role_audit_test_abort');
        }
        self::assertCount(1, $logHandler->getRecords());
        self::assertStringNotContainsString('role_audit_test_abort', $logHandler->getRecords()[0]->formatted);
        self::assertSame($before, $this->connection->fetchAssociative('SELECT * FROM roles WHERE id = ?', [$id]));
        self::assertSame(0, (int) $this->connection->fetchOne(
            "SELECT count(*) FROM roles WHERE name = 'ROLE_ROLLBACK'"
        ));
        self::assertSame(1, $this->roleAuditCount());
    }

    /**
     * Cancels reset authority and material with lifecycle mutation and required audit on the real shared graph
     */
    #[DataProvider('lifecycleOperations')]
    public function testRecoveryLifecycle(string $command, bool $auditFails): void
    {
        $now = new DateTimeImmutable('2026-10-20T12:00:00Z');
        $target = User::invite(UserId::generate(), EmailAddress::fromString('recovery@example.test'), $now);
        $target->activate(
            PasswordHash::fromString((string) password_hash('fixture', PASSWORD_BCRYPT, ['cost' => 4])),
            $now
        );
        $grants = $this->container->get(
            PasswordResetGrantRepository::class
        );
        $grant = PasswordResetGrant::issue(
            $target->getId(),
            PasswordResetCredential::fromString(
                bin2hex(random_bytes(32))
            ),
            $now,
            $now->modify('+1 hour'),
            $target->getEmail(),
            'fixture-encrypted-material',
            $target->getRecoveryAuthority()
        );
        $this->container->get(Connection::class)->transactional(function () use ($target, $grant, $grants): void {
            $this->container->get(UserRepository::class)->add($target);
            self::assertTrue($grants->add($grant));
        });
        if ($auditFails) {
            $auditEvidenceRepository = $this->createStub(AuditEvidenceRepository::class);
            $auditEvidenceRepository->method(
                'add'
            )->willThrowException(new RuntimeException('private audit diagnostics'));
            $this->container->set(
                AuditEvidenceRepository::class,
                static fn() => $auditEvidenceRepository
            );
        }
        $message = match ($command) {
            'disable' => new DisableUser($this->actor->getId(), $target->getId()),
            default => new DeleteUser($this->actor->getId(), $target->getId())
        };
        try {
            $this->container->get(CommandBus::class)->execute($message);
            self::assertFalse($auditFails);
        } catch (RuntimeException) {
            self::assertTrue($auditFails);
        }
        $stored = $this->container->get(UserRepository::class)->getById($target->getId());
        $reset = $grants->getById($grant->getId());
        self::assertSame(
            $target->getAuthenticationVersion() + ($auditFails ? 0 : 1),
            $stored->getAuthenticationVersion()
        );
        self::assertSame($auditFails, $reset->isIssued());
        self::assertSame($auditFails, $reset->getDelivery()->hasRecoverableMaterial());
        self::assertSame($auditFails ? 0 : 1, (int) $this->connection->fetchOne(
            'SELECT count(*) FROM audit_evidence WHERE subject_id = ?',
            [$target->getId()->toString()]
        ));
    }

    /**
     * Supplies both lifecycle writers and atomic-audit failure schedules
     *
     * @return iterable<array{string, bool}>
     */
    public static function lifecycleOperations(): iterable
    {
        foreach (['disable', 'delete'] as $command) {
            yield [$command, false];
            yield [$command, true];
        }
    }

    /**
     * Retains committed Role and audit when success and failure publication both fail
     */
    public function testRolePublicationFailure(): void
    {
        $logHandler = $this->captureExpectedFailure();
        $eventDispatcher = $this->createStub(EventDispatcher::class);
        $eventDispatcher->method('trigger')->willThrowException(new RuntimeException('private publisher diagnostic'));
        $this->container->set(
            EventDispatcher::class,
            static fn() => $eventDispatcher
        );
        $result = $this->mutation('POST', '/api/v1/roles', ['name' => 'ROLE_COMMITTED'], 500);
        self::assertSame(['status' => 'error', 'message' => 'Internal server error.'], $result);
        $this->assertSanitizedFailure($logHandler);
        $id = $this->connection->fetchOne("SELECT id FROM roles WHERE name = 'ROLE_COMMITTED'");
        self::assertIsString($id);
        self::assertSame($id, $this->connection->fetchOne(
            "SELECT subject_id FROM audit_evidence WHERE action = 'role.created'"
        ));
        self::assertSame(1, $this->roleAuditCount());
    }

    /**
     * Captures only deliberately injected HTTP failures without changing ordinary error visibility
     */
    private function captureExpectedFailure(): TestHandler
    {
        $logHandler = new TestHandler(Level::Error);
        $logHandler->setFormatter(new JsonFormatter());
        $this->container->get('http.failure.logger')->setHandlers([$logHandler]);

        return $logHandler;
    }

    /**
     * Requires one correlated safe record while excluding private failure, credential and identity material
     */
    private function assertSanitizedFailure(TestHandler $logHandler): void
    {
        self::assertCount(1, $logHandler->getRecords());
        $record = $logHandler->getRecords()[0];
        self::assertSame(Level::Error, $record->level);
        self::assertSame('http-failure', $record->channel);
        self::assertSame('HTTP request failed.', $record->message);
        self::assertSame([
            'http_status'    => 500,
            'exception_type' => RuntimeException::class
        ], $record->context);
        self::assertSame([], $record->extra);
        self::assertIsString($record->formatted);
        $secrets = ['private', $this->token, $this->actor->getId()->toString(), $this->session->getId()->toString()];
        foreach ($secrets as $secret) {
            self::assertStringNotContainsString($secret, $record->formatted);
        }
    }

    /**
     * Sends real mutation bytes and validates the actual operation response contract
     *
     * @phpstan-param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function mutation(string $method, string $path, array $body, int $status): array
    {
        $request = new ServerRequestFactory()->createServerRequest($method, 'https://agent-os.test'.$path)
            ->withHeader('Authorization', 'Bearer '.$this->token)->withHeader('Content-Type', 'application/json');
        $request->getBody()->write(json_encode($body, JSON_THROW_ON_ERROR));
        $response = $this->app->handle($request);
        $this->assertSecretObservability($response, $this->connection, $this->journeyLogs, [$this->token]);
        self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $operationPath = str_contains($path, '/permissions/') ? '/api/v1/roles/{roleId}/permissions/{permissionId}' : (
            $method === 'POST' ? '/api/v1/roles' : '/api/v1/roles/{roleId}'
        );
        (new ValidatorBuilder())->fromJson(Document::generate())->getResponseValidator()->validate(
            new OperationAddress($operationPath, strtolower($method)),
            $response
        );

        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Verifies supported membership changes and required audit rollback through real HTTP
     */
    public function testDelegationJourneyAndAuditRollback(): void
    {
        $now = $this->container->get(Clock::class)->now();
        $role = Role::define(RoleId::generate(), RoleName::fromString('ROLE_DELEGATED'), [], $now);
        $permission = Permission::define(PermissionId::generate(), PermissionName::fromString('DELEGATED_READ'), $now);
        $roleRepository = $this->container->get(RoleRepository::class);
        $this->container->get(
            Connection::class
        )->transactional(function () use ($role, $permission, $roleRepository): void {
            $roleRepository->add($role);
            $this->container->get(PermissionRepository::class)->add($permission);
        });
        $path = '/api/v1/roles/'.$role->getId()->toString().'/permissions/'.$permission->getId()->toString();
        $before = $this->roleAuditCount();
        $initial = $role->getRevision();
        $intent = ['confirm' => true, 'expected_revision' => $initial->toString()];
        foreach (['PUT', 'DELETE'] as $method) {
            $this->mutation($method, $path, ['confirm' => true], 400);
            $this->mutation($method, $path, ['confirm' => true, 'expected_revision' => 'invalid'], 400);
            $this->mutation($method, $path, ['confirm' => false, 'expected_revision' => $initial->toString()], 400);
        }
        $granted = $initial->next();
        self::assertSame(['revision' => $granted->toString()], $this->mutation('PUT', $path, $intent, 200)['data']);
        foreach (['PUT', 'DELETE'] as $method) {
            $this->mutation($method, $path, $intent, 409);
            self::assertTrue($roleRepository->getById($role->getId())->hasPermission($permission->getId()));
            self::assertEquals($granted, $roleRepository->getById($role->getId())->getRevision());
            self::assertSame($before + 1, $this->roleAuditCount());
        }
        $intent['expected_revision'] = $granted->toString();
        self::assertSame(['revision' => $granted->toString()], $this->mutation('PUT', $path, $intent, 200)['data']);
        self::assertSame($before + 1, $this->roleAuditCount());
        $this->connection->executeStatement(
            "ALTER TABLE audit_evidence ADD CONSTRAINT delegation_audit_abort CHECK (subject_type <> 'role') NOT VALID"
        );
        try {
            $this->mutation('DELETE', $path, $intent, 500);
            self::assertTrue($roleRepository->getById($role->getId())->hasPermission($permission->getId()));
            self::assertSame($before + 1, $this->roleAuditCount());
        } finally {
            $this->connection->executeStatement('ALTER TABLE audit_evidence DROP CONSTRAINT delegation_audit_abort');
        }
        $revoked = $granted->next()->toString();
        self::assertSame(['revision' => $revoked], $this->mutation('DELETE', $path, $intent, 200)['data']);
        $this->mutation('DELETE', $path, $intent, 409);
        $intent['expected_revision'] = $revoked;
        self::assertSame(['revision' => $revoked], $this->mutation('DELETE', $path, $intent, 200)['data']);
        self::assertFalse($roleRepository->getById($role->getId())->hasPermission($permission->getId()));
        self::assertSame($before + 2, $this->roleAuditCount());
        $managedId = RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID);
        $this->mutation(
            'PUT',
            '/api/v1/roles/'.$managedId->toString().'/permissions/'.$permission->getId()->toString(),
            ['confirm' => true, 'expected_revision' => $roleRepository->getById($managedId)->getRevision()->toString()],
            409
        );
    }

    /**
     * Returns this rename's name and revision when a later rename commits before the response
     */
    public function testRenameResponseDoesNotAdoptCompetingWrite(): void
    {
        $now = $this->container->get(Clock::class)->now();
        $role = Role::define(RoleId::generate(), RoleName::fromString('ROLE_ORIGINAL'), [], $now);
        $roleId = $role->getId();
        $writer = new PostgresRoleRepository($this->connection, new AuthorizationReferenceFences($this->connection));
        $this->connection->transactional(fn() => $writer->add($role));
        $committed = $role->getRevision()->next();
        $events = $this->createMock(EventDispatcher::class);
        $events->expects(self::once())->method('trigger')->willReturnCallback(
            function (CustomRoleRenamed $event) use (
                $committed,
                $writer,
                $roleId,
                $now
            ): void {
                self::assertTrue($roleId->equals($event->getRoleId()));
                $first = $writer->getById($roleId);
                self::assertSame('ROLE_FIRST', $first->getName()->toString());
                self::assertEquals($committed, $first->getRevision());
                $this->connection->transactional(fn() => self::assertTrue($writer->replace(
                    $first,
                    $first->renameCustom(RoleName::fromString('ROLE_LATER'), $now)
                )));
            }
        );
        $this->container->set(EventDispatcher::class, static fn() => $events);
        $result = $this->mutation('PATCH', '/api/v1/roles/'.$roleId->toString(), [
            'name'              => 'ROLE_FIRST',
            'expected_revision' => $role->getRevision()->toString()
        ], 200);
        $later = $writer->getById($roleId);
        self::assertSame('ROLE_LATER', $later->getName()->toString());
        self::assertEquals($committed->next(), $later->getRevision());
        self::assertSame(1, $this->roleAuditCount());
        self::assertSame(
            ['ROLE_FIRST', $committed->toString()],
            [$result['data']['name'], $result['data']['revision']]
        );
    }

    /**
     * Returns the request's revision even if a second connection commits before it responds
     */
    public function testDelegationResponseDoesNotAdoptCompetingRevision(): void
    {
        $now = $this->container->get(Clock::class)->now();
        $role = Role::define(RoleId::generate(), RoleName::fromString('ROLE_RESPONSE'), [], $now);
        $permission = Permission::define(PermissionId::generate(), PermissionName::fromString('OUTCOME_READ'), $now);
        $roleId = $role->getId();
        $permissionId = $permission->getId();
        $roleRepository = new PostgresRoleRepository(
            $this->connection,
            new AuthorizationReferenceFences($this->connection)
        );
        $this->connection->transactional(function () use ($roleRepository, $role, $permission): void {
            $roleRepository->add($role);
            $this->container->get(PermissionRepository::class)->add($permission);
        });
        $committed = $role->getRevision()->next();
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $eventDispatcher->expects(self::once())->method('trigger')->willReturnCallback(
            function (CustomRolePermissionGranted $event) use (
                $committed,
                $roleRepository,
                $roleId,
                $now
            ): void {
                self::assertTrue($roleId->equals($event->getRoleId()));
                $first = $roleRepository->getById($roleId);
                self::assertEquals($committed, $first->getRevision());
                $this->connection->transactional(fn() => self::assertTrue($roleRepository->replace(
                    $first,
                    $first->renameCustom(RoleName::fromString('ROLE_COMPETING'), $now)
                )));
            }
        );
        $this->container->set(
            EventDispatcher::class,
            static fn() => $eventDispatcher
        );
        $path = '/api/v1/roles/'.$roleId->toString().'/permissions/'.$permissionId->toString();
        $result = $this->mutation('PUT', $path, [
            'confirm'           => true,
            'expected_revision' => $role->getRevision()->toString()
        ], 200);
        self::assertSame(['revision' => $committed->toString()], $result['data']);
        self::assertEquals($committed->next(), $roleRepository->getById($roleId)->getRevision());
        $this->mutation('DELETE', $path, ['confirm' => true, 'expected_revision' => $result['data']['revision']], 409);
        self::assertTrue($roleRepository->getById($roleId)->hasPermission($permissionId));
        self::assertSame(1, $this->roleAuditCount());
    }

    /**
     * Rejects global and missing permission grants without membership or audit changes
     */
    public function testDelegationRejectsIneligibleReferences(): void
    {
        $now = $this->container->get(Clock::class)->now();
        $role = Role::define(RoleId::generate(), RoleName::fromString('ROLE_RESTRICTED'), [], $now);
        $this->container->get(Connection::class)->transactional(
            fn() => $this->container->get(RoleRepository::class)->add($role)
        );
        $global = $this->connection->fetchOne(
            'SELECT id FROM permissions WHERE name = ?',
            ['MANAGE_ROLE_PERMISSIONS']
        );
        $before = $this->roleAuditCount();
        foreach ([[$global, 409], [PermissionId::generate()->toString(), 404]] as [$permissionId, $status]) {
            $path = '/api/v1/roles/'.$role->getId()->toString().'/permissions/'.$permissionId;
            $this->mutation('PUT', $path, [
                'confirm'           => true,
                'expected_revision' => $role->getRevision()->toString()
            ], $status);
            self::assertSame(0, (int) $this->connection->fetchOne(
                'SELECT count(*) FROM role_permissions WHERE role_id = ?',
                [$role->getId()->toString()]
            ));
            self::assertSame($before, $this->roleAuditCount());
        }
    }

    /**
     * Rechecks actor authority on the next delegation request with the same access token
     */
    public function testDelegationObservesNextRequestAuthorityLoss(): void
    {
        $now = $this->container->get(Clock::class)->now();
        $role = Role::define(RoleId::generate(), RoleName::fromString('ROLE_NEXT_REQUEST'), [], $now);
        $permission = Permission::define(PermissionId::generate(), PermissionName::fromString('NEXT_READ'), $now);
        $roleRepository = $this->container->get(RoleRepository::class);
        $connection = $this->container->get(Connection::class);
        $connection->transactional(function () use ($role, $permission, $roleRepository): void {
            $roleRepository->add($role);
            $this->container->get(PermissionRepository::class)->add($permission);
        });
        $path = '/api/v1/roles/'.$role->getId()->toString().'/permissions/'.$permission->getId()->toString();
        $revision = $role->getRevision();
        $this->mutation('PUT', $path, ['confirm' => true, 'expected_revision' => $revision->toString()], 200);
        self::assertTrue($roleRepository->getById($role->getId())->hasPermission($permission->getId()));
        $before = $this->roleAuditCount();
        $userRepository = $this->container->get(UserRepository::class);
        $expected = $userRepository->getById($this->actor->getId());
        self::assertInstanceOf(User::class, $expected);
        $revoked = clone $expected;
        $revoked->removeRole(RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID), $now);
        self::assertTrue(
            $connection->transactional(fn() => $userRepository->replaceRoleAssignments($expected, $revoked))
        );
        foreach (['DELETE', 'PUT'] as $method) {
            $this->mutation($method, $path, [
                'confirm'           => true,
                'expected_revision' => $revision->next()->toString()
            ], 403);
            self::assertTrue($roleRepository->getById($role->getId())->hasPermission($permission->getId()));
            self::assertSame($before, $this->roleAuditCount());
        }
    }

    /**
     * Counts persisted required Role audit
     */
    private function roleAuditCount(): int
    {
        return (int) $this->connection->fetchOne("SELECT count(*) FROM audit_evidence WHERE subject_type = 'role'");
    }

    /**
     * Checks the observable configured bus dispatch count after real request handling
     */
    private function assertQueries(int $expected): void
    {
        self::assertSame($expected, $this->probe->count());
    }

    /**
     * Sends real request source bytes through authentication and post-routing validation
     */
    private function request(string $path, bool $authenticated = true, string $method = 'GET'): ResponseInterface
    {
        $request = new ServerRequestFactory()->createServerRequest($method, 'https://agent-os.test'.$path, [
            'REQUEST_URI' => $path
        ]);
        if ($authenticated) {
            $request = $request->withHeader('Authorization', 'Bearer '.$this->token);
        }

        $response = $this->app->handle($request);
        $this->assertSecretObservability($response, $this->connection, $this->journeyLogs, [$this->token]);

        return $response;
    }

    /**
     * Validates real response schemas, privacy headers and exact redacted output
     *
     * @return array<string, mixed>
     */
    private function assertResponse(ResponseInterface $response, int $status, ?string $operation = null): array
    {
        self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $response->getHeaderLine('X-Correlation-ID'));
        self::assertFalse($response->hasHeader('Set-Cookie'));
        self::assertFalse($response->hasHeader('Access-Control-Allow-Origin'));
        $body = (string) $response->getBody();
        $privateValues = [
            'permission_ids', 'created_at', 'updated_at', 'password', $this->token, $this->session->getId()->toString()
        ];
        foreach ($privateValues as $private) {
            self::assertStringNotContainsString($private, $body);
        }
        // Validates shared failures and the actual safe result shapes against the owned contract.
        static $openApiJson = null;
        $openApiJson ??= Document::generate();
        $decoded = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        $path = $status === 404 ? '/api/v1/roles/{roleId}' : '/api/v1/roles';
        if ($status === 200) {
            $data = $decoded['data'];
            $single = !isset($data['records']);
            $record = $single ? $data : ($data['records'][0] ?? null);
            $catalog = isset($record['role_id']) ? 'roles' : 'permissions';
            $path = '/api/v1/'.$catalog.($single ? ($catalog === 'roles' ? '/{roleId}' : '/{permissionId}') : '');
        }
        (new ValidatorBuilder())->fromJson($openApiJson)->getResponseValidator()->validate(
            new OperationAddress($operation ?? $path, 'get'),
            $response
        );

        return $decoded;
    }
}
