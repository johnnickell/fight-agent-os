<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Authorization\InstallationPermissionAdmission;
use App\Adapter\Http\Action\Api\V1\Me\ReadCurrentPrincipalAction;
use App\Adapter\Http\Api\Auth\BearerCredential;
use App\Adapter\Http\Middleware\Api\Auth\ApiActionSecurity;
use App\Adapter\Persistence\AccessControl\User\PostgresUserRepository;
use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Adapter\Persistence\Locking\AuthenticationAuthorityFences;
use App\Adapter\Persistence\Locking\AuthorizationReferenceFences;
use App\Adapter\Persistence\RefreshSessionRecords;
use App\Adapter\Persistence\Repository\PostgresRefreshSessionRepository;
use App\Adapter\Security\AccessToken\AuthenticateAccessToken;
use App\Application\Authorization\Permission\QueryHandler\GetPermissionByNameHandler;
use App\Application\Authorization\PermissionGuard;
use App\Application\Security\Session\QueryHandler\CheckAccessSessionHandler;
use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthenticationContext;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthoritativePrincipalResolver;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\RefreshCredentialGenerator;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\SessionRevocationService;
use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
use Fight\AccessControl\Application\AccessControl\User\Authentication\TokenIssuer;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Application\AccessControl\User\Security\AuthenticationTokenPolicy;
use Fight\AccessControl\Application\AccessControl\User\Service\LoginThrottle;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionRepository;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Adapter\Auth\Security\PhpPasswordHasher;
use Fight\Common\Adapter\Auth\Security\PhpPasswordValidator;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTransactionalUnitOfWork;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Slim\Interfaces\RouteInterface;
use Slim\Interfaces\RouteParserInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Routing\RouteContext;
use Slim\Routing\RoutingResults;
use Tests\Support\AccessTokens;
use Tests\Support\ApiErrors;
use Tests\Support\AuthorityQueries;

/**
 * Proves real package issuance and request authentication against guarded PostgreSQL
 */
final class AccessTokenAuthenticationTest extends TestCase
{
    private Connection $connection;
    private PostgresUserRepository $userRepository;
    private PostgresRefreshSessionRepository $refreshSessionRepository;
    private AccessTokens $fixture;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $url = (string) getenv('TEST_DATABASE_URL');
        $guard = new DatabaseTargetGuard(explode(',', (string) getenv('TEST_DATABASE_ALLOWED_HOST')));
        $expected = $guard->assertConfigured((string) getenv('APP_ENV'), $url);
        $this->connection = DriverManager::getConnection(new DsnParser([
            'postgres' => 'pdo_pgsql', 'postgresql' => 'pdo_pgsql'
        ])->parse($url));
        $guard->assertConnected($this->connection, $expected);
        $this->connection->executeStatement('TRUNCATE users, refresh_sessions CASCADE');
        $this->userRepository = new PostgresUserRepository(
            $this->connection,
            new AuthorizationReferenceFences($this->connection),
            new AuthenticationAuthorityFences($this->connection)
        );
        $this->refreshSessionRepository = new PostgresRefreshSessionRepository(
            $this->connection,
            new AuthenticationAuthorityFences($this->connection)
        );
        $this->fixture = new AccessTokens();
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->connection->close();
    }

    /**
     * Authenticates a package login token then observes immediate persisted revocation
     */
    #[DataProvider('issuanceTimes')]
    public function testPackageLoginAndRequestScopedRevocation(?string $time = null): void
    {
        if ($time !== null) {
            $this->fixture->clock->time = new DateTimeImmutable($time);
        }

        $now = $this->fixture->clock->now();
        $hasher = new PhpPasswordHasher(PASSWORD_ARGON2ID);
        $hash = PasswordHash::fromString($hasher->hash('private-fixture-password'));
        $user = User::invite(UserId::generate(), EmailAddress::fromString('package-login@example.test'), $now);
        $user->activate($hash, $now);
        $this->connection->transactional(fn() => $this->userRepository->add($user));
        $service = $this->authenticationService($hash);
        $tokens = $service->login('package-login@example.test', 'private-fixture-password');
        $token = $tokens->getAccessToken()->toString();
        $claims = $this->fixture->jwt->decode($token);
        self::assertSame($user->getId()->toString(), $claims['sub']);
        self::assertSame($tokens->getRefreshSessionId()->toString(), $claims['sid']);
        self::assertSame($user->getAuthenticationVersion(), $claims['auth_version']);
        self::assertSame('access', $claims['type']);
        self::assertSame($now->getTimestamp(), $claims['iat']);
        self::assertSame($claims['iat'], $claims['nbf']);
        self::assertSame(900, $claims['exp'] - $claims['iat']);
        self::assertSame($now->getTimestamp() + 900, $tokens->getAccessTokenExpiresAt()->getTimestamp());
        self::assertEquals($now->modify('+900 seconds'), $tokens->getAccessTokenExpiresAt());
        self::assertSame($now->format('u'), $tokens->getAccessTokenExpiresAt()->format('u'));
        self::assertTrue(new DateTimeImmutable('@'.$claims['exp']) <= $tokens->getAccessTokenExpiresAt());
        self::assertSame($claims['exp'], $tokens->getAccessTokenExpiresAt()->getTimestamp());
        self::assertSame($now, $this->fixture->clock->now());
        $session = $this->refreshSessionRepository->getById($tokens->getRefreshSessionId());
        self::assertNotNull($session);
        self::assertSame($claims['iat'], $session->getCreatedAt()->getTimestamp());
        self::assertEquals($now, $session->getCreatedAt());
        self::assertEquals($now->modify('+1 day'), $session->getIdleExpiresAt());
        self::assertEquals($now->modify('+2 days'), $session->getAbsoluteExpiresAt());
        $authentication = $this->authentication();
        $next = $this->createMock(RequestHandlerInterface::class);
        $next->expects(self::once())->method('handle')->willReturnCallback(static function (
            ServerRequestInterface $request
        ) use (
            $user,
            $session
): ResponseInterface {
            $context = $request->getAttribute(AuthenticationContext::class);
            self::assertInstanceOf(AuthenticationContext::class, $context);
            self::assertTrue($context->getUserId()->equals($user->getId()));
            self::assertTrue($context->getRefreshSessionId()->equals($session->getId()));

            return new ResponseFactory()->createResponse(204);
        });
        $request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/owned')
            ->withHeader('Authorization', 'Bearer '.$token);
        self::assertSame(204, $authentication->process($this->routed($request), $next)->getStatusCode());
        self::assertNull($request->getAttribute(AuthenticationContext::class));
        self::assertTrue($this->connection->transactional(
            fn() => $this->refreshSessionRepository->replace($session, $session->revoke())
        ));
        $this->assertUnauthorized($authentication, $request, $next);
    }

    /**
     * Exercises whole-second and representative raw system-clock precision
     *
     * @return iterable<string, array{string}>
     */
    public static function issuanceTimes(): iterable
    {
        yield 'whole-second' => ['2026-09-28T12:00:00.000000Z'];
        yield 'ordinary-subsecond' => ['2026-09-28T12:00:00.123456Z'];
        yield 'end-of-second' => ['2026-09-28T12:00:00.999999Z'];
        yield 'offset' => ['2026-09-28T14:00:00.999999+02:00'];
    }

    /**
     * Preserves exact fractional session deadlines across package refresh and Bearer resolution
     */
    #[DataProvider('sessionDeadlines')]
    public function testRefreshCannotResurrectExpiredFractionalSession(string $deadline, int $offset): void
    {
        $expiry = new DateTimeImmutable('2026-09-28T12:00:00.500000Z');
        $created = $expiry->modify('-1 hour');
        $now = $expiry->modify(sprintf('%+d microseconds', $offset));
        $this->fixture->clock->time = $now;
        $hash = PasswordHash::fromString((string) password_hash('fixture-password', PASSWORD_ARGON2ID));
        $user = User::invite(UserId::generate(), EmailAddress::fromString('refresh@example.test'), $created);
        $user->activate($hash, $created);
        $this->connection->transactional(fn() => $this->userRepository->add($user));
        $credential = RefreshCredential::fromString(bin2hex(random_bytes(32)));
        $session = RefreshSession::start(
            RefreshSessionId::generate(),
            $user->getId(),
            $credential,
            $created,
            $expiry,
            $deadline === 'absolute' ? $expiry : $expiry->modify('+2 days'),
            $user->getAuthenticationVersion(),
            false
        );
        $this->connection->transactional(fn() => RefreshSessionRecords::insert($this->connection, $session));
        $before = $this->connection->fetchAssociative('SELECT * FROM refresh_sessions WHERE id = ?', [
            $session->getId()->toString()
        ]);
        $denied = false;
        $context = null;
        try {
            $tokens = $this->sessionLifecycle()->refresh($credential->toString())->getTokenSet();
            try {
                $context = new AuthenticateAccessToken(
                    $this->fixture->jwt,
                    AuthorityQueries::through(new CheckAccessSessionHandler(
                        $this->userRepository,
                        $this->refreshSessionRepository,
                        $this->fixture->clock
                    ))
                )->authenticate($tokens->getAccessToken()->toString());
            } catch (AuthenticationRequired) {
                // Direct Bearer refusal must not hide a forbidden refresh rotation.
            }
        } catch (AuthenticationRequired) {
            $denied = true;
        }

        self::assertSame($offset >= 0, $denied, 'No grace at or after an exact persisted session deadline');
        $persisted = $this->refreshSessionRepository->getById($session->getId());
        self::assertNotNull($persisted);
        if ($offset >= 0) {
            self::assertNull($context);
            self::assertSame($before, $this->connection->fetchAssociative(
                'SELECT * FROM refresh_sessions WHERE id = ?',
                [$session->getId()->toString()]
            ));
        } else {
            self::assertInstanceOf(AuthenticationContext::class, $context);
            self::assertTrue($context->getRefreshSessionId()->equals($session->getId()));
            self::assertEquals($session->getAbsoluteExpiresAt(), $persisted->getAbsoluteExpiresAt());
            self::assertEquals($now, $persisted->getLastActivityAt());
            $idle = $now->modify('+1 day');
            self::assertEquals(
                $idle < $session->getAbsoluteExpiresAt() ? $idle : $session->getAbsoluteExpiresAt(),
                $persisted->getIdleExpiresAt()
            );
        }
    }

    /**
     * Supplies immediately before, exact and after both fractional hard deadlines
     *
     * @return iterable<string, array{string, int}>
     */
    public static function sessionDeadlines(): iterable
    {
        foreach (['idle', 'absolute'] as $deadline) {
            foreach ([-1, 0, 1, 400000] as $offset) {
                yield $deadline.' '.$offset => [$deadline, $offset];
            }
        }
    }

    /**
     * Contains token, claim and database markers at the real HTTP failure boundary
     */
    public function testHttpFailureRedaction(): void
    {
        $claims = $this->fixture->claims();
        $claims['private'] = 'PRIVATE_CLAIM_SQL_KEY_MARKER';
        $bad = $this->fixture->signed(json_encode($claims, JSON_THROW_ON_ERROR));
        $request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/owned')
            ->withHeader('Authorization', 'Bearer '.$bad);
        $next = $this->createMock(RequestHandlerInterface::class);
        $next->expects(self::never())->method('handle');
        $this->assertUnauthorized($this->authentication(), $request, $next);
        $this->assertUnauthorized($this->authentication(), $request->withHeader('Authorization', [
            'Bearer '.$bad, 'Bearer TOKEN_MARKER'
        ]), $next);
        $this->assertUnauthorized($this->authentication(), $request->withUri(
            $request->getUri()->withQuery('access_token=TOKEN_MARKER')
        ), $next);

        unset($claims['private']);
        $valid = $this->fixture->signed(json_encode($claims, JSON_THROW_ON_ERROR));
        $userRepository = $this->createStub(UserRepository::class);
        $userRepository->method(
            'getById'
        )->willThrowException(new RuntimeException('SQL TOKEN KEY STACK PRIVATE MARKER'));
        $authentication = $this->authentication($userRepository);
        $this->assertUnauthorized($authentication, $request->withHeader('Authorization', 'Bearer '.$valid), $next);
    }

    /**
     * Rejects signed stale authority using freshly persisted package state
     */
    #[DataProvider('stateCases')]
    public function testPersistedStateMatrix(string $case): void
    {
        $now = $this->fixture->clock->now();
        $user = User::invite(
            UserId::generate(),
            EmailAddress::fromString('state@example.test'),
            $now->modify('-1 hour')
        );
        if ($case !== 'pending') {
            $user->activate(
                PasswordHash::fromString((string) password_hash('fixture-password', PASSWORD_BCRYPT)),
                $now->modify('-1 hour')
            );
        }

        $version = max(1, $user->getAuthenticationVersion());
        if ($case === 'disabled') {
            $user->disable($now);
        } elseif ($case === 'deleted') {
            $user->delete($now);
        } elseif ($case === 'stale-user') {
            $user->changePassword(
                PasswordHash::fromString((string) password_hash('replacement', PASSWORD_BCRYPT)),
                $now
            );
        }

        $this->connection->transactional(fn() => $this->userRepository->add($user));
        $owner = $user->getId();
        if ($case === 'wrong-owner') {
            $other = User::invite(UserId::generate(), EmailAddress::fromString('other@example.test'), $now);
            $this->connection->transactional(fn() => $this->userRepository->add($other));
            $owner = $other->getId();
        }

        $session = RefreshSession::start(
            RefreshSessionId::generate(),
            $owner,
            RefreshCredential::fromString(bin2hex(random_bytes(32))),
            $case === 'predates' ? $now : $now->modify('-1 hour'),
            $case === 'idle' || $case === 'absolute' ? $now : $now->modify('+1 day'),
            $case === 'absolute' ? $now : $now->modify('+2 days'),
            $case === 'stale-session' ? $version + 1 : $version,
            false
        );
        if ($case === 'revoked') {
            $session = $session->revoke();
        }

        $this->connection->transactional(fn() => RefreshSessionRecords::insert($this->connection, $session));
        $claims = $this->fixture->claims();
        $claims['sub'] = $user->getId()->toString();
        $claims['sid'] = $session->getId()->toString();
        $claims['auth_version'] = $version;
        if ($case === 'missing-user') {
            $claims['sub'] = UserId::generate()->toString();
        } elseif ($case === 'missing-session') {
            $claims['sid'] = RefreshSessionId::generate()->toString();
        } elseif ($case === 'predates') {
            // Move issuance before a newly created session while preserving a valid JWT lifetime.
            $claims['iat'] -= 1;
            $claims['nbf'] -= 1;
            $claims['exp'] -= 1;
        }

        $request = new ServerRequestFactory()->createServerRequest('GET', '/api/v1/owned')
            ->withHeader('Authorization', 'Bearer '.$this->fixture->signed(json_encode($claims, JSON_THROW_ON_ERROR)));
        $next = $this->createMock(RequestHandlerInterface::class);
        $next->expects(self::never())->method('handle');
        $this->assertUnauthorized($this->authentication(), $request, $next);
    }

    /**
     * Enumerates authoritative PostgreSQL refusal conditions
     *
     * @return iterable<string, array{string}>
     */
    public static function stateCases(): iterable
    {
        $cases = [
            'pending', 'disabled', 'deleted', 'stale-user', 'stale-session', 'wrong-owner',
            'idle', 'absolute', 'revoked', 'missing-user', 'missing-session', 'predates'
        ];
        foreach ($cases as $case) {
            yield $case => [$case];
        }
    }

    /**
     * Composes real package authentication with owned token and persistence adapters
     */
    private function authenticationService(PasswordHash $hash): UserAuthentication
    {
        $throttle = $this->createStub(LoginThrottle::class);
        $throttle->method('allows')->willReturn(true);

        return new UserAuthentication(
            $this->userRepository,
            $this->createStub(ActivationGrantRepository::class),
            new DbalTransactionalUnitOfWork($this->connection),
            $this->fixture->clock,
            $throttle,
            $this->refreshCredentialGenerator(),
            new PhpPasswordHasher(PASSWORD_ARGON2ID),
            new PhpPasswordValidator(PASSWORD_ARGON2ID),
            new TokenIssuer($this->fixture->jwt, $this->tokenPolicy()),
            $hash,
            $this->createStub(EventDispatcher::class),
            $this->createStub(AuditEvidenceRepository::class)
        );
    }

    /**
     * Composes package rotation with the same guarded repositories and clock
     */
    private function sessionLifecycle(): SessionLifecycle
    {
        return new SessionLifecycle(
            $this->userRepository,
            $this->refreshSessionRepository,
            new SessionRevocationService($this->refreshSessionRepository),
            new DbalTransactionalUnitOfWork($this->connection),
            $this->fixture->clock,
            $this->refreshCredentialGenerator(),
            new TokenIssuer($this->fixture->jwt, $this->tokenPolicy()),
            $this->tokenPolicy(),
            $this->createStub(EventDispatcher::class),
            $this->createStub(AuditEvidenceRepository::class)
        );
    }

    /**
     * Supplies the production lifetime and rotation windows
     */
    private function tokenPolicy(): AuthenticationTokenPolicy
    {
        return new AuthenticationTokenPolicy(
            new DateInterval('PT15M'),
            new DateInterval('P1D'),
            new DateInterval('P2D'),
            new DateInterval('P30D'),
            new DateInterval('P1Y'),
            new DateInterval('PT5S')
        );
    }

    /**
     * Supplies fresh synthetic rotation material
     */
    private function refreshCredentialGenerator(): RefreshCredentialGenerator
    {
        $generator = $this->createStub(RefreshCredentialGenerator::class);
        $generator->method('generate')->willReturn(RefreshCredential::fromString(bin2hex(random_bytes(32))));

        return $generator;
    }

    /**
     * Creates the production admission middleware with the guarded test repositories
     */
    private function authentication(?UserRepository $userRepository = null): ApiActionSecurity
    {
        $userRepository ??= $this->userRepository;
        $permissionRepository = $this->createStub(PermissionRepository::class);

        $queryBus = AuthorityQueries::through(
            new CheckAccessSessionHandler($userRepository, $this->refreshSessionRepository, $this->fixture->clock),
            new GetPermissionByNameHandler($permissionRepository)
        );

        return new ApiActionSecurity(
            new BearerCredential(),
            new AuthenticateAccessToken($this->fixture->jwt, $queryBus),
            new AuthoritativePrincipalResolver(
                $userRepository,
                $this->refreshSessionRepository,
                $this->createStub(RoleRepository::class),
                $permissionRepository,
                $this->fixture->clock
            ),
            $queryBus,
            new PermissionGuard(),
            new InstallationPermissionAdmission($queryBus)
        );
    }

    /**
     * Supplies the matched authentication-only action to the middleware
     */
    private function routed(ServerRequestInterface $request): ServerRequestInterface
    {
        $route = $this->createStub(RouteInterface::class);
        $route->method('getCallable')->willReturn(ReadCurrentPrincipalAction::class.':handle');

        return $request->withAttribute(RouteContext::ROUTE, $route)
            ->withAttribute(RouteContext::ROUTE_PARSER, $this->createStub(RouteParserInterface::class))
            ->withAttribute(RouteContext::ROUTING_RESULTS, $this->createStub(RoutingResults::class));
    }

    /**
     * Proves correlated sanitized HTTP failures and absence of sensitive log events
     */
    private function assertUnauthorized(
        ApiActionSecurity $authentication,
        ServerRequestInterface $request,
        RequestHandlerInterface $next
    ): void {
        $logHandler = new TestHandler();
        $failure = ApiErrors::boundary(new Logger('auth-test', [$logHandler]));
        $pipeline = new class ($authentication, $next) implements RequestHandlerInterface {
            /**
             * Constructs RequestHandler
             */
            public function __construct(
                private readonly ApiActionSecurity $authentication,
                private readonly RequestHandlerInterface $next
            ) {
            }

            /**
             * @inheritDoc
             */
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->authentication->process($request, $this->next);
            }
        };
        $response = $failure->process($this->routed($request), $pipeline);
        self::assertSame(401, $response->getStatusCode());
        self::assertSame(
            ['status' => 'fail', 'data' => ['message' => 'Authentication required.']],
            json_decode((string) $response->getBody(), true, 8, JSON_THROW_ON_ERROR)
        );
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $response->getHeaderLine('X-Correlation-ID'));
        self::assertSame([], $logHandler->getRecords());
    }
}
