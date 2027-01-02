<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Http\Action\Api\V1\Invitations\IssueInvitationAction;
use App\Adapter\Http\Action\Api\V1\Invitations\ReadInvitationStatusAction;
use App\Adapter\Http\Api\Invitation\InvitationRateLimiter;
use App\Adapter\Http\Api\Invitation\InvitationRatePolicy;
use App\Adapter\Http\Responder\Api\V1\Invitations\IssueInvitationResponder;
use App\Adapter\Http\Responder\Api\V1\Invitations\ReadInvitationStatusResponder;
use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Adapter\Persistence\Invitation\PostgresInvitationRateLimiter;
use App\Adapter\Persistence\RefreshSessionRecords;
use App\Adapter\Security\AccessToken\AccessJwt;
use App\Adapter\Security\AccessToken\AuthenticateAccessToken;
use App\Application\Authorization\InstallationAssignmentPolicy;
use App\Application\Authorization\PermissionGuard;
use App\Application\Invitation\Failure\IncompleteInvitation;
use App\Domain\Authorization\InstallationManagedPolicy;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthoritativePrincipalResolver;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryInvocation;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\Command\ReconcileManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionRepository;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Tests\Support\AccessClock;
use Tests\Support\AccessTokens;
use Tests\Support\AuthorityQueries;
use Tests\Support\SecretObservability;
use Tooling\OpenApi\Document;

/**
 * Exercises actual invitation routes, current PostgreSQL authority, package delivery and redaction
 */
final class InvitationApiTest extends TestCase
{
    use SecretObservability;

    private Connection $connection;
    private Container $container;
    /** @var App<Container> */
    private App $app;
    private User $actor;
    private RefreshSession $session;
    private string $token;
    private AccessClock $clock;
    /** @var array<string, string|false> */
    private array $environment = [];
    private int $constructions = 0;
    private int $providerCalls = 0;
    /** @var list<array{bool, int}> */
    private array $providerObservations = [];
    private CredentialDeliveryOutcome $providerOutcome = CredentialDeliveryOutcome::RETRYABLE_FAILURE;
    private bool $providerThrows = false;
    private bool $revokeDuringDelivery = false;
    private bool $loseRollbackAcknowledgement = false;
    private TestHandler $logs;

    /**
     * Boots real routes on a separately guarded test database with an active package-created session
     */
    protected function setUp(): void
    {
        foreach (['DATABASE_URL', 'APP_ACCESS_TOKEN_CONFIG', 'APP_CREDENTIAL_DELIVERY_KEY'] as $name) {
            $this->environment[$name] = getenv($name);
        }
        $url = (string) getenv('TEST_DATABASE_URL');
        $guard = new DatabaseTargetGuard(explode(',', (string) getenv('TEST_DATABASE_ALLOWED_HOST')));
        $expected = $guard->assertConfigured((string) getenv('APP_ENV'), $url);
        $this->connection = DriverManager::getConnection(new DsnParser([
            'postgres' => 'pdo_pgsql', 'postgresql' => 'pdo_pgsql'
        ])->parse($url));
        $guard->assertConnected($this->connection, $expected);
        $this->connection->executeStatement(
            'TRUNCATE users, roles, permissions, audit_evidence, invitation_rate_limits CASCADE'
        );
        $accessTokenFixture = new AccessTokens();
        $this->clock = $accessTokenFixture->clock;
        $this->clock->time = new DateTimeImmutable('2026-10-20T12:00:00Z');
        $now = $accessTokenFixture->clock->now()->modify('-1 minute');
        putenv('DATABASE_URL='.$url);
        putenv('APP_ACCESS_TOKEN_CONFIG='.json_encode($accessTokenFixture->configuration, JSON_THROW_ON_ERROR));
        putenv('APP_CREDENTIAL_DELIVERY_KEY='.bin2hex(random_bytes(32)));
        $container = require dirname(__DIR__, 3).'/config/services.php';
        self::assertInstanceOf(Container::class, $container);
        $this->container = $container;
        $connection = $container->get(Connection::class);
        $writeConnection = new class (
            $connection->getParams(),
            $connection->getDriver(),
            $connection->getConfiguration()
        ) extends Connection {
            public ?Closure $afterRollback = null;

            /**
             * Simulates loss of the acknowledgement after the PostgreSQL rollback
             */
            public function rollBack(): void
            {
                parent::rollBack();
                ($this->afterRollback)?->__invoke();
            }
        };
        $writeConnection->afterRollback = function (): void {
            if ($this->loseRollbackAcknowledgement) {
                throw new RuntimeException('private-rollback-acknowledgement');
            }
        };
        $container->set(Connection::class, static fn(): Connection => $writeConnection);
        // Keep JWT, current authority, admission and delivery on one clock before services resolve.
        $container->set(Clock::class, fn(): Clock => $this->clock);
        $container->set(AccessJwt::class, static fn(): AccessJwt => $accessTokenFixture->jwt);
        $container->set(AuthenticateAccessToken::class, fn(Container $container): AuthenticateAccessToken =>
            new AuthenticateAccessToken(
                $accessTokenFixture->jwt,
                AuthorityQueries::withClock($container, $this->clock)
            ));
        $container->set(
            AuthoritativePrincipalResolver::class,
            fn(Container $container): AuthoritativePrincipalResolver =>
            new AuthoritativePrincipalResolver(
                $container->get(UserRepository::class),
                $container->get(RefreshSessionRepository::class),
                $container->get(RoleRepository::class),
                $container->get(PermissionRepository::class),
                $this->clock
            )
        );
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
        $this->actor = User::invite(UserId::generate(), EmailAddress::fromString('actor@example.test'), $now);
        $this->actor->activate(
            PasswordHash::fromString((string) password_hash('fixture-password', PASSWORD_BCRYPT)),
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
        $this->logs = new TestHandler();
        $container->get('http.failure.logger')->setHandlers([$this->logs]);
        $provider = $this->createStub(CredentialDeliveryProvider::class);
        $provider->method('deliver')->willReturnCallback(function (
            CredentialDeliveryInvocation $invocation
        ): CredentialDeliveryOutcome {
            ++$this->providerCalls;
            $this->journeySecrets[] = $invocation->getCredential();
            $this->providerObservations[] = [
                $this->container->get(Connection::class)->isTransactionActive(),
                (int) $this->connection->fetchOne(
                    'SELECT count(*) FROM user_role_assignments ur JOIN users u ON u.id = ur.user_id WHERE u.email = ?',
                    [$invocation->getEmail()->toString()]
                )
            ];
            if ($this->revokeDuringDelivery) {
                $this->connection->executeStatement('UPDATE refresh_sessions SET revoked = true WHERE id = ?', [
                    $this->session->getId()->toString()
                ]);
            }
            if ($this->providerThrows) {
                throw new RuntimeException('SQL password=private-provider-marker https://secret.test/credential');
            }

            return $this->providerOutcome;
        });
        $container->set(CredentialDeliveryProvider::class, static fn(): CredentialDeliveryProvider => $provider);
        $container->set(IssueInvitationAction::class, function () use ($container): IssueInvitationAction {
            ++$this->constructions;

            return new IssueInvitationAction(
                $container->get(PermissionGuard::class),
                $container->get(InvitationRateLimiter::class),
                $container->get(InstallationAssignmentPolicy::class),
                $container->get(CommandBus::class),
                $container->get(QueryBus::class),
                $container->get(IssueInvitationResponder::class)
            );
        });
        $container->set(ReadInvitationStatusAction::class, function () use ($container): ReadInvitationStatusAction {
            ++$this->constructions;

            return new ReadInvitationStatusAction(
                $container->get(QueryBus::class),
                $container->get(InvitationRateLimiter::class),
                $container->get(ReadInvitationStatusResponder::class)
            );
        });
    }

    /**
     * Removes only fixture fault injection and restores boot environment
     */
    protected function tearDown(): void
    {
        foreach (['user_role_assignments', 'audit_evidence'] as $table) {
            $this->connection->executeStatement(
                'ALTER TABLE '.$table.' DROP CONSTRAINT IF EXISTS invitation_api_abort'
            );
        }
        foreach ($this->environment as $name => $value) {
            putenv($value === false ? $name : $name.'='.$value);
        }
        $this->connection->close();
    }

    /**
     * Confirms exact managed origin and independently committed delivery without credential exposure
     */
    public function testEmailOnlyInvitationIsRecorded(): void
    {
        $response = $this->request(
            'POST',
            '/api/v1/invitations',
            '{"email":"atomic@example.test"}',
            'application/json'
        );

        $data = $this->assertResponse($response, 201)['data'];
        self::assertSame('recorded', $data['status']);
        $userId = $data['user_id'];
        self::assertSame('pending_activation', $this->connection->fetchOne('SELECT state FROM users WHERE id = ?', [
            $userId
        ]));
        self::assertSame([InstallationManagedPolicy::USER_ROLE_ID], $this->connection->fetchFirstColumn(
            'SELECT role_id FROM user_role_assignments WHERE user_id = ?',
            [$userId]
        ));
        self::assertSame([[false, 1]], $this->providerObservations);
        self::assertSame(1, (int) $this->connection->fetchOne(
            "SELECT count(*) FROM audit_evidence WHERE subject_id = ? AND action = 'user.invited'",
            [$userId]
        ));
        self::assertSame(0, (int) $this->connection->fetchOne(
            "SELECT count(*) FROM audit_evidence WHERE subject_id = ? AND action = 'user.invitation_role_confirmed'",
            [$userId]
        ));
        $status = $this->assertResponse($this->request('GET', '/api/v1/invitations/'.$userId), 200, false)['data'];
        self::assertSame($userId, $status['user_id']);
        self::assertSame('retry_pending', $status['status']);
    }

    /**
     * Confirms the two managed Roles and independently committed elevation evidence
     */
    public function testElevatedIssuance(): void
    {
        $response = $this->issue([
            'email'               => 'NEW.User@EXAMPLE.test',
            'mode'                => 'super_admin',
            'confirm_super_admin' => true
        ]);
        $data = $this->assertResponse($response, 201, elevated: true)['data'];
        self::assertSame('confirmed', $data['assignment']);
        self::assertSame('confirmed', $data['audit']);
        self::assertSame('retry_pending', $data['delivery']['status']);
        self::assertEqualsCanonicalizing([
            InstallationManagedPolicy::USER_ROLE_ID, InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID
        ], $this->connection->fetchFirstColumn(
            'SELECT role_id FROM user_role_assignments WHERE user_id = ?',
            [$data['user_id']]
        ));
        $user = $this->connection->fetchAssociative(
            'SELECT email, state, password_hash FROM users WHERE id = ?',
            [$data['user_id']]
        );
        self::assertSame([
            'email'         => 'new.user@example.test',
            'state'         => 'pending_activation',
            'password_hash' => null
        ], $user);
        $grant = $this->connection->fetchAssociative(
            'SELECT * FROM activation_grants WHERE user_id = ?',
            [$data['user_id']]
        );
        self::assertIsArray($grant);
        $created = new DateTimeImmutable((string) $this->connection->fetchOne(
            'SELECT created_at FROM users WHERE id = ?',
            [$data['user_id']]
        ));
        $duration = (new DateTimeImmutable($grant['expires_at']))->getTimestamp() - $created->getTimestamp();
        self::assertSame(7 * 86400, $duration);
        self::assertSame([[false, 1]], $this->providerObservations);
        $audit = $this->connection->fetchAllAssociative(
            'SELECT actor_id, subject_id, action, context FROM audit_evidence WHERE subject_id = ? ORDER BY action',
            [$data['user_id']]
        );
        self::assertContains('user.invited', array_column($audit, 'action'));
        self::assertContains('user.invitation_role_confirmed', array_column($audit, 'action'));
        foreach ($audit as $row) {
            self::assertSame($this->actor->getId()->toString(), $row['actor_id']);
        }
        $status = $this->request('GET', '/api/v1/invitations/'.$data['user_id']);
        self::assertSame($data['delivery'], $this->assertResponse($status, 200, false)['data']);
        $privateValues = [
            $grant['credential_digest'], $grant['delivery_ciphertext'],
            $this->token, $this->session->getId()->toString()
        ];
        foreach ($privateValues as $private) {
            self::assertStringNotContainsString(
                $private,
                (string) $response->getBody().(string) $status->getBody().json_encode($audit, JSON_THROW_ON_ERROR)
            );
        }
        self::assertSame([], $this->logs->getRecords());
    }

    /**
     * Rejects malformed, ambiguous, undeclared and spoofed JSON before Action construction or side effects
     */
    #[DataProvider('invalidBodies')]
    public function testInvalidBody(
        string $body,
        string $contentType = 'application/json',
        string $query = '',
        int $expected = 400
    ): void {
        $response = $this->request('POST', '/api/v1/invitations'.$query, $body, $contentType);
        $this->assertResponse($response, $expected);
        self::assertSame(0, $this->constructions);
        $this->assertNoOrigin();
        self::assertSame('0', (string) $this->connection->fetchOne('SELECT count(*) FROM invitation_rate_limits'));
        self::assertSame([], $this->logs->getRecords());
    }

    /**
     * Supplies the first real body-bearing route matrix without synthetic production routes
     *
     * @return iterable<string, array{0: string, 1?: string, 2?: string, 3?: int}>
     */
    public static function invalidBodies(): iterable
    {
        $bodies = [
            'empty'                => '',
            'malformed'            => '{',
            'list'                 => '[]',
            'scalar'               => 'true',
            'null'                 => 'null',
            'duplicate'            => '{"email":"a@example.test","email":"b@example.test","mode":"ordinary"}',
            'escaped-duplicate'    => '{"email":"a@example.test","mode":"ordinary","m\\u006fde":"super_admin"}',
            'unknown'              => '{"email":"a@example.test","mode":"ordinary","actor_id":"private-marker"}',
            'role'                 => '{"email":"a@example.test","mode":"ordinary","role":"ROLE_SUPER_ADMIN"}',
            'permissions'          => '{"email":"a@example.test","mode":"ordinary","permissions":"ASSIGN_SUPER_ADMIN"}',
            'role-id'              => '{"email":"a@example.test","mode":"ordinary","role_id":"private-marker"}',
            'elevated'             => '{"email":"a@example.test","mode":"ordinary","elevated":true}',
            'password'             => '{"email":"a@example.test","mode":"ordinary","password":"private-marker"}',
            'provider'             => '{"email":"a@example.test","mode":"ordinary","provider":"private-marker"}',
            'lifetime'             => '{"email":"a@example.test","mode":"ordinary","lifetime":1}',
            'redirect'             => '{"email":"a@example.test","mode":"ordinary","return_url":"private-marker"}',
            'missing-email'        => '{"mode":"ordinary"}',
            'wrong-email-type'     => '{"email":123,"mode":"ordinary"}',
            'bad-email'            => '{"email":"private-marker","mode":"ordinary"}',
            'unicode-email'        => '{"email":"üser@example.test","mode":"ordinary"}',
            'null-email'           => '{"email":null,"mode":"ordinary"}',
            'nested'               => '{"email":{"value":"a@example.test"},"mode":"ordinary"}',
            'legacy-mode'          => '{"email":"a@example.test","mode":"ordinary"}',
            'confirm-not-allowed'  => '{"email":"a@example.test","confirm_super_admin":true}',
            'bad-mode'             => '{"email":"a@example.test","mode":"ROLE_USER"}',
            'null-mode'            => '{"email":"a@example.test","mode":null}',
            'truthy'               => '{"email":"a@example.test","mode":"super_admin","confirm_super_admin":"true"}',
            'numeric-confirmation' => '{"email":"a@example.test","mode":"super_admin","confirm_super_admin":1}',
            'null-confirmation'    => '{"email":"a@example.test","mode":"super_admin","confirm_super_admin":null}',
            'oversized-email'      => json_encode(
                ['email' => str_repeat('a', 255).'@example.test', 'mode' => 'ordinary'],
                JSON_THROW_ON_ERROR
            )
        ];
        foreach ($bodies as $name => $body) {
            yield $name => [$body];
        }
        $valid = '{"email":"a@example.test"}';
        // The existing Bearer transport gate rejects bodies above 16 KiB before input validation.
        yield 'oversized-authentication-body' => [str_repeat(' ', 16385), 'application/json', '', 401];
        yield 'oversized-json-body' => [str_repeat(' ', 65537), 'application/json', '', 401];
        yield 'wrong-content-type' => [$valid, 'text/plain'];
        yield 'query-input' => [$valid, 'application/json', '?actor_id=private-marker'];
    }

    /**
     * Requires literal elevation confirmation and returns safe semantic input failure
     *
     * @param array<string, mixed> $body
     */
    #[DataProvider('confirmationBodies')]
    public function testConfirmation(array $body): void
    {
        $this->assertResponse($this->issue($body), 422, elevated: true);
        $this->assertNoOrigin();
    }

    /**
     * Supplies absent and false confirmation
     *
     * @return iterable<array{array<string, mixed>}>
     */
    public static function confirmationBodies(): iterable
    {
        yield [['email' => 'new@example.test', 'mode' => 'super_admin']];
        yield [['email' => 'new@example.test', 'mode' => 'super_admin', 'confirm_super_admin' => false]];
    }

    /**
     * Enforces real-route permission gates before construction and refuses stale sessions
     */
    #[DataProvider('authorityFailures')]
    public function testAuthority(string $case, bool $status, int $expected): void
    {
        if ($case === 'permission') {
            $name = $status ? 'READ_USERS' : 'INVITE_USERS';
            $this->connection->executeStatement(
                'DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE name = ?)',
                [$name]
            );
        } elseif ($case === 'revoked') {
            $this->connection->executeStatement(
                'UPDATE refresh_sessions SET revoked = true WHERE id = ?',
                [$this->session->getId()->toString()]
            );
        } elseif ($case === 'stale') {
            $this->connection->executeStatement(
                'UPDATE users SET authentication_version = authentication_version + 1 WHERE id = ?',
                [$this->actor->getId()->toString()]
            );
        }
        $response = $this->request(
            $status ? 'GET' : 'POST',
            $status ? '/api/v1/invitations/'.UserId::generate() : '/api/v1/invitations',
            $status ? null : '{"email":"new@example.test"}',
            $status ? null : 'application/json',
            $case !== 'anonymous'
        );
        $this->assertResponse($response, $expected, !$status);
        self::assertSame(0, $this->constructions);
        $this->assertNoOrigin();
    }

    /**
     * Supplies authenticated permission, missing authentication and stale authority cases for both routes
     *
     * @return iterable<array{string, bool, int}>
     */
    public static function authorityFailures(): iterable
    {
        foreach ([false, true] as $status) {
            foreach (['permission', 'anonymous', 'revoked', 'stale'] as $case) {
                yield [$case, $status, $case === 'permission' ? 403 : 401];
            }
        }
    }

    /**
     * Keeps issuance independent of permissions for reading and managing invitations
     */
    #[DataProvider('ordinaryPermissionCombinations')]
    public function testOrdinaryPermissionCombinations(bool $invite, bool $read, bool $manage): void
    {
        $permissions = ['INVITE_USERS' => $invite, 'READ_USERS' => $read, 'MANAGE_USER_INVITATIONS' => $manage];
        foreach ($permissions as $name => $keep) {
            if (!$keep) {
                $this->connection->executeStatement(
                    'DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE name = ?)',
                    [$name]
                );
            }
        }
        $response = $this->issue(['email' => 'ordinary@example.test', 'mode' => 'ordinary']);
        $status = $invite ? 201 : 403;
        $data = $this->assertResponse($response, $status)['data'];
        if ($status !== 201) {
            $this->assertNoOrigin();

            return;
        }
        self::assertSame([InstallationManagedPolicy::USER_ROLE_ID], $this->connection->fetchFirstColumn(
            'SELECT role_id FROM user_role_assignments WHERE user_id = ?',
            [$data['user_id']]
        ));
        $this->assertResponse($this->request('GET', '/api/v1/invitations/'.$data['user_id']), $read ? 200 : 403, false);
        self::assertSame(
            $read ? 200 : 403,
            $this->request('GET', '/api/v1/users/'.$data['user_id'])->getStatusCode()
        );
    }

    /**
     * Supplies the full independent issuance/read/management permission matrix
     *
     * @return iterable<array{bool, bool, bool}>
     */
    public static function ordinaryPermissionCombinations(): iterable
    {
        foreach ([false, true] as $invite) {
            foreach ([false, true] as $read) {
                foreach ([false, true] as $manage) {
                    yield [$invite, $read, $manage];
                }
            }
        }
    }

    /**
     * Admits only both exact elevated permissions despite the actor retaining its managed Role name
     */
    #[DataProvider('elevatedPermissions')]
    public function testElevatedPermissionCombinations(bool $invite, bool $assign): void
    {
        foreach (['INVITE_USERS' => $invite, 'ASSIGN_SUPER_ADMIN' => $assign] as $name => $present) {
            if (!$present) {
                $this->connection->executeStatement(
                    'DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE name = ?)',
                    [$name]
                );
            }
        }
        $response = $this->issue([
            'email' => 'elevated@example.test', 'mode' => 'super_admin', 'confirm_super_admin' => true
        ]);
        $this->assertResponse($response, $invite && $assign ? 201 : 403, elevated: true);
        if (!$invite || !$assign) {
            $this->assertNoOrigin();
            self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM invitation_rate_limits'));
        }
    }

    /**
     * Supplies the complete elevated permission matrix
     *
     * @return iterable<array{bool, bool}>
     */
    public static function elevatedPermissions(): iterable
    {
        foreach ([false, true] as $invite) {
            foreach ([false, true] as $assign) {
                yield [$invite, $assign];
            }
        }
    }

    /**
     * Rechecks elevated authority in Application before origin dispatch
     */
    public function testMissingElevationPermission(): void
    {
        $this->connection->executeStatement(
            'DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE name = ?)',
            ['ASSIGN_SUPER_ADMIN']
        );
        $this->assertResponse($this->issue([
            'email'               => 'new@example.test',
            'mode'                => 'super_admin',
            'confirm_super_admin' => true
        ]), 403, elevated: true);
        $this->assertNoOrigin();
        self::assertSame('0', (string) $this->connection->fetchOne('SELECT count(*) FROM invitation_rate_limits'));
    }

    /**
     * Preserves invitation after assignment rollback and preserves membership after separate audit rollback
     */
    #[DataProvider('partialFailures')]
    public function testPartialFailure(string $table, string $condition, string $assignment): void
    {
        $this->connection->executeStatement(
            'ALTER TABLE '.$table.' ADD CONSTRAINT invitation_api_abort CHECK ('.$condition.') NOT VALID'
        );
        $response = $this->issue([
            'email' => 'new@example.test', 'mode' => 'super_admin', 'confirm_super_admin' => true
        ]);
        $data = $this->assertResponse($response, 503, elevated: true)['data'];
        self::assertIsString($data['user_id']);
        self::assertSame($assignment, $data['assignment']);
        self::assertSame('unconfirmed', $data['audit']);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM activation_grants'));
        self::assertSame(0, (int) $this->connection->fetchOne(
            "SELECT count(*) FROM audit_evidence WHERE action = 'user.invitation_role_confirmed'"
        ));
        self::assertCount(1, $this->logs->getRecords());
        self::assertSame(
            ['http_status' => 503, 'exception_type' => IncompleteInvitation::class],
            $this->logs->getRecords()[0]->context
        );
    }

    /**
     * Reports no confirmed steps when a database failure closes the transaction boundary
     */
    public function testUncertainRollbackReturnsUnknownIssuance(): void
    {
        $this->connection->executeStatement(
            "ALTER TABLE audit_evidence ADD CONSTRAINT invitation_api_abort
                CHECK (action <> 'user.invited') NOT VALID"
        );
        $this->loseRollbackAcknowledgement = true;
        $response = $this->issue(['email' => 'new@example.test', 'mode' => 'ordinary']);
        $data = $this->assertResponse($response, 503)['data'];
        self::assertTrue($this->container->get(TransactionalUnitOfWork::class)->isClosed());
        self::assertIsString($data['user_id']);
        self::assertSame('unknown', $data['assignment']);
        self::assertSame('unconfirmed', $data['audit']);
        self::assertNull($data['delivery']);
        $this->assertNoOrigin();
        self::assertSame(0, (int) $this->connection->fetchOne(
            'SELECT count(*) FROM user_role_assignments WHERE user_id = ?',
            [$data['user_id']]
        ));
        self::assertSame(0, (int) $this->connection->fetchOne(
            "SELECT count(*) FROM audit_evidence WHERE action = 'user.invitation_role_confirmed'"
        ));
        self::assertStringNotContainsString('private-rollback-acknowledgement', (string) $response->getBody());
        self::assertCount(1, $this->logs->getRecords());
        self::assertSame(
            ['http_status' => 503, 'exception_type' => IncompleteInvitation::class],
            $this->logs->getRecords()[0]->context
        );
    }

    /**
     * Supplies independently failing assignment and mandatory confirmation audit transactions
     *
     * @return iterable<array{string, string, string}>
     */
    public static function partialFailures(): iterable
    {
        yield [
            'user_role_assignments',
            "role_id <> '".InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID."'",
            'unconfirmed'
        ];
        yield ['audit_evidence', "action <> 'user.invitation_role_confirmed'", 'confirmed'];
    }

    /**
     * Distinguishes provider failure and acceptance without claiming inbox receipt
     */
    #[DataProvider('deliveryOutcomes')]
    public function testDelivery(CredentialDeliveryOutcome $outcome, bool $throws, string $status): void
    {
        $this->providerOutcome = $outcome;
        $this->providerThrows = $throws;
        $data = $this->assertResponse($this->issue(['email' => 'new@example.test', 'mode' => 'ordinary']), 201)['data'];
        self::assertSame('recorded', $data['status']);
        $statusResponse = $this->request('GET', '/api/v1/invitations/'.$data['user_id']);
        self::assertSame($status, $this->assertResponse($statusResponse, 200, false)['data']['status']);
        self::assertSame(1, $this->providerCalls);
        self::assertSame([], $this->logs->getRecords());
    }

    /**
     * Supplies qualified provider attempt outcomes
     *
     * @return iterable<array{CredentialDeliveryOutcome, bool, string}>
     */
    public static function deliveryOutcomes(): iterable
    {
        yield [CredentialDeliveryOutcome::DELIVERED, false, 'delivered'];
        yield [CredentialDeliveryOutcome::PERMANENT_FAILURE, false, 'permanent_failure'];
        yield [CredentialDeliveryOutcome::RETRYABLE_FAILURE, true, 'retry_pending'];
    }

    /**
     * Allows an admitted request to finish and rejects the next request with the revoked session
     */
    public function testAdmittedIssuanceFinishesAfterRevocation(): void
    {
        $this->revokeDuringDelivery = true;
        $data = $this->assertResponse($this->issue(['email' => 'new@example.test', 'mode' => 'ordinary']), 201)['data'];
        self::assertSame('recorded', $data['status']);
        $this->assertResponse($this->issue(['email' => 'other@example.test', 'mode' => 'ordinary']), 401);
    }

    /**
     * Distinguishes canonical duplicates and an unreconciled installation
     */
    public function testConflictAndPolicy(): void
    {
        $this->assertResponse($this->issue(['email' => 'New@example.test', 'mode' => 'ordinary']), 201);
        $this->assertResponse($this->issue(['email' => 'NEW@EXAMPLE.test', 'mode' => 'ordinary']), 409);
        $this->connection->executeStatement(
            "UPDATE roles SET name = 'ROLE_DRIFTED' WHERE id = ?",
            [InstallationManagedPolicy::USER_ROLE_ID]
        );
        $this->assertResponse($this->issue(['email' => 'other@example.test', 'mode' => 'ordinary']), 503);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM activation_grants'));
    }

    /**
     * Proves same-window refusal and exact rollover without invitation effects from status or rejected input
     */
    public function testThrottleAndStatusInput(): void
    {
        $container = $this->container;
        $container->set(InvitationRateLimiter::class, static fn(): InvitationRateLimiter =>
            new PostgresInvitationRateLimiter(
                $container->get(Connection::class),
                $container->get(Clock::class),
                new InvitationRatePolicy(60, 1, 1)
            ));
        $data = $this->assertResponse($this->issue(['email' => 'new@example.test', 'mode' => 'ordinary']), 201)['data'];
        $effects = $this->invitationEffects();
        $this->assertThrottled($this->issue(['email' => 'other@example.test', 'mode' => 'ordinary']), 60);
        $path = '/api/v1/invitations/'.$data['user_id'];
        $this->assertResponse($this->request('GET', $path.'?user_id=private-marker'), 400, false);
        $this->assertResponse($this->request('GET', $path, '{}', 'application/json'), 400, false);
        $status = $this->assertResponse($this->request('GET', $path), 200, false)['data'];
        $this->assertThrottled($this->request('GET', $path), 60, false);
        self::assertSame($effects, $this->invitationEffects());

        $this->clock->time = $this->clock->now()->modify('+59 seconds');
        $this->assertThrottled($this->issue(['email' => 'other@example.test', 'mode' => 'ordinary']), 1);
        $this->assertThrottled($this->request('GET', $path), 1, false);
        self::assertSame($effects, $this->invitationEffects());

        // The same signed token and persisted session are still valid at this one-minute boundary.
        $this->clock->time = $this->clock->now()->modify('+1 second');
        $next = $this->assertResponse(
            $this->issue(['email' => 'other@example.test', 'mode' => 'ordinary']),
            201
        )['data'];
        self::assertSame(
            $status,
            $this->assertResponse($this->request('GET', $path), 200, false)['data']
        );
        self::assertSame($this->clock->now()->modify('+7 days')->getTimestamp(), (new DateTimeImmutable(
            (string) $this->connection->fetchOne('SELECT expires_at FROM activation_grants WHERE user_id = ?', [
                $next['user_id']
            ])
        ))->getTimestamp());
        self::assertSame(3, (int) $this->connection->fetchOne('SELECT count(*) FROM users'));
        self::assertSame(2, (int) $this->connection->fetchOne('SELECT count(*) FROM activation_grants'));
        self::assertSame(2, $this->providerCalls);
        $effects = $this->invitationEffects();
        $this->assertThrottled($this->issue(['email' => 'third@example.test', 'mode' => 'ordinary']), 60);
        $this->assertThrottled($this->request('GET', $path), 60, false);
        self::assertSame($effects, $this->invitationEffects());
    }

    /**
     * Keeps missing generations and malformed target identifiers safe and explicit
     */
    public function testMissingStatus(): void
    {
        $this->assertResponse($this->request('GET', '/api/v1/invitations/'.UserId::generate()), 404, false);
        $this->assertResponse($this->request('GET', '/api/v1/invitations/private-marker'), 400, false);
        $this->assertNoOrigin();
    }

    /**
     * Resolves concurrent canonical requests released at the package command boundary
     */
    public function testConcurrentCanonicalInvitations(): void
    {
        $children = [];
        $completed = false;
        try {
            foreach (['Race@example.test', 'RACE@EXAMPLE.test'] as $email) {
                $pipes = [];
                $process = proc_open([
                    PHP_BINARY, '-r', <<<'PHP'
                        use Tests\Support\InvitationRaceWorker;

                        require "vendor/autoload.php";
                        InvitationRaceWorker::run();
                        PHP
                ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, dirname(__DIR__, 3));
                self::assertIsResource($process);
                $children[] = [$process, $pipes];
                stream_set_timeout($pipes[1], 15);
                fwrite($pipes[0], json_encode([
                    'operation' => 'issue',
                    'token'     => $this->token,
                    'now'       => $this->clock->now()->format(DATE_ATOM),
                    'body'      => ['email' => $email]
                ], JSON_THROW_ON_ERROR)."\n");
                fflush($pipes[0]);
            }
            foreach ($children as [$process, $pipes]) {
                self::assertSame('ready', trim((string) fgets($pipes[1])));
            }
            foreach ($children as [$process, $pipes]) {
                fwrite($pipes[0], "go\n");
                fflush($pipes[0]);
            }
            $results = [];
            foreach ($children as [$process, $pipes]) {
                $result = json_decode((string) fgets($pipes[1]), true, flags: JSON_THROW_ON_ERROR);
                $response = new ResponseFactory()->createResponse($result['status'])
                    ->withBody(new StreamFactory()->createStream($result['body']));
                foreach ($result['headers'] as $name => $values) {
                    $response = $response->withHeader($name, $values);
                }
                $results[$response->getStatusCode()] = $response;
            }
            $completed = true;
            ksort($results);
            self::assertSame([201, 409], array_keys($results));
            $issued = $this->assertResponse($results[201], 201)['data'];
            $conflict = $this->assertResponse($results[409], 409);
            self::assertSame('fail', $conflict['status']);
            self::assertStringNotContainsString($issued['user_id'], (string) $results[409]->getBody());
            self::assertStringNotContainsString('race@example.test', strtolower((string) $results[409]->getBody()));
            self::assertSame($issued['user_id'], $this->connection->fetchOne(
                'SELECT id FROM users WHERE email = ?',
                ['race@example.test']
            ));
            self::assertSame([InstallationManagedPolicy::USER_ROLE_ID], $this->connection->fetchFirstColumn(
                'SELECT role_id FROM user_role_assignments WHERE user_id = ?',
                [$issued['user_id']]
            ));
            self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM activation_grants'));
            self::assertSame(1, (int) $this->connection->fetchOne(
                "SELECT count(*) FROM users WHERE email = 'race@example.test'"
            ));
            self::assertSame(0, (int) $this->connection->fetchOne(
                "SELECT count(*) FROM audit_evidence WHERE action = 'user.invitation_role_confirmed'"
            ));
            self::assertSame(1, (int) $this->connection->fetchOne(
                "SELECT count(*) FROM audit_evidence WHERE action = 'user.invited'"
            ));
        } finally {
            $exits = [];
            foreach ($children as [$process, $pipes]) {
                if (!$completed) {
                    proc_terminate($process);
                }
                foreach ($pipes as $pipe) {
                    fclose($pipe);
                }
                $exits[] = proc_close($process);
            }
        }
        self::assertSame([0, 0], $exits);
    }

    /**
     * Checks exact bounded retry metadata through the real HTTP response contract
     */
    private function assertThrottled(ResponseInterface $response, int $seconds, bool $issue = true): void
    {
        $this->assertResponse($response, 429, $issue);
        self::assertSame((string) $seconds, $response->getHeaderLine('Retry-After'));
        self::assertGreaterThanOrEqual(1, (int) $response->getHeaderLine('Retry-After'));
        self::assertLessThanOrEqual(60, (int) $response->getHeaderLine('Retry-After'));
    }

    /**
     * Captures persisted invitation, assignment, audit and provider effects for refusal comparisons
     *
     * @return array<string, mixed>
     */
    private function invitationEffects(): array
    {
        $effects = ['provider_calls' => $this->providerCalls];
        foreach (['users', 'activation_grants', 'user_role_assignments', 'audit_evidence'] as $table) {
            $effects[$table] = $this->connection->fetchAllAssociative('SELECT * FROM '.$table.' ORDER BY 1, 2');
        }

        return $effects;
    }

    /**
     * Sends one checked body request through actual routing
     *
     * @param array<string, mixed> $body
     */
    private function issue(array $body): ResponseInterface
    {
        $elevated = ($body['mode'] ?? null) === 'super_admin';
        unset($body['mode']);

        return $this->request(
            'POST',
            $elevated ? '/api/v1/invitations/super-admin' : '/api/v1/invitations',
            json_encode($body, JSON_THROW_ON_ERROR),
            'application/json'
        );
    }

    /**
     * Preserves raw source bytes and headers for input and authentication boundary checks
     */
    private function request(
        string $method,
        string $path,
        ?string $body = null,
        ?string $contentType = null,
        bool $authenticated = true
    ): ResponseInterface {
        $request = new ServerRequestFactory()->createServerRequest($method, 'https://agent-os.test'.$path);
        if ($authenticated) {
            $request = $request->withHeader('Authorization', 'Bearer '.$this->token);
        }
        if ($body !== null) {
            $request->getBody()->write($body);
        }
        if ($contentType !== null) {
            $request = $request->withHeader('Content-Type', $contentType);
        }

        $response = $this->app->handle($request);
        $this->assertSecretObservability($response, $this->connection, $this->logs, [$this->token]);

        return $response;
    }

    /**
     * Validates actual responses against the owning OpenAPI contract and scans public diagnostics
     *
     * @return array<string, mixed>
     */
    private function assertResponse(
        ResponseInterface $response,
        int $status,
        bool $issue = true,
        bool $elevated = false
    ): array {
        self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $response->getHeaderLine('X-Correlation-ID'));
        self::assertFalse($response->hasHeader('Access-Control-Allow-Origin'));
        self::assertFalse($response->hasHeader('Set-Cookie'));
        static $openApiJson = null;
        $openApiJson ??= Document::generate();
        (new ValidatorBuilder())->fromJson($openApiJson)->getResponseValidator()->validate(
            new OperationAddress(
                match (true) {
                    $elevated => '/api/v1/invitations/super-admin',
                    $issue => '/api/v1/invitations',
                    default => '/api/v1/invitations/{user_id}'
                },
                $issue ? 'post' : 'get'
            ),
            $response
        );
        $public = (string) $response->getBody();
        $public .= json_encode($response->getHeaders(), JSON_THROW_ON_ERROR);
        $public .= json_encode($this->logs->getRecords(), JSON_THROW_ON_ERROR);
        $privateValues = [
            'private-marker', 'private-provider-marker', 'SQL ', 'password=', 'https://secret.test', $this->token
        ];
        foreach ($privateValues as $private) {
            self::assertStringNotContainsString($private, $public);
        }

        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Proves refusals leave no target, credential generation or provider effect
     */
    private function assertNoOrigin(): void
    {
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM users'));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM activation_grants'));
        self::assertSame(0, $this->providerCalls);
    }
}
