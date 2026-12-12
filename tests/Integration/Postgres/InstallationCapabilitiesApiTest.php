<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Installation\DatabaseCapabilityCheck;
use App\Adapter\Installation\PlanningInstallationProbe;
use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Adapter\Persistence\RefreshSessionRecords;
use App\Adapter\Security\AccessToken\AccessJwt;
use App\Adapter\Security\AccessToken\AuthenticateAccessToken;
use App\Application\Installation\ApprovedRootCapability;
use App\Application\Installation\Capability;
use App\Application\Installation\CapabilityReading;
use App\Application\Installation\CapabilityReason;
use App\Application\Installation\CapabilityVersion;
use App\Application\Installation\InstallationProbe;
use App\Domain\Authorization\InstallationManagedPolicy;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthoritativePrincipalResolver;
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
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Process\Process;
use Tests\Support\AccessTokens;
use Tests\Support\AuthorityQueries;
use Tests\Support\SecretObservability;
use Tooling\OpenApi\Document;

/**
 * Exercises the real HTTP boundary and current installation authority against the guarded database
 */
final class InstallationCapabilitiesApiTest extends TestCase
{
    use SecretObservability;

    private const string PATH = '/api/v1/installation/capabilities';
    private const string PRIVATE_MARKER = 'postgresql://invented-password@example.test/private-marker';
    private Connection $connection;
    /** @var array<string, string|false> */
    private array $environment = [];

    /**
     * Selects only the disposable test database
     */
    protected function setUp(): void
    {
        $url = (string) getenv('TEST_DATABASE_URL');
        $guard = new DatabaseTargetGuard(explode(',', (string) getenv('TEST_DATABASE_ALLOWED_HOST')));
        $expected = $guard->assertConfigured((string) getenv('APP_ENV'), $url);
        $this->connection = DriverManager::getConnection(new DsnParser(['postgresql' => 'pdo_pgsql'])->parse($url));
        $guard->assertConnected($this->connection, $expected);
        foreach (['DATABASE_URL', 'APP_ACCESS_TOKEN_CONFIG'] as $name) {
            $this->environment[$name] = getenv($name);
        }
        putenv('DATABASE_URL='.$url);
    }

    /**
     * Restores the test caller environment
     */
    protected function tearDown(): void
    {
        foreach ($this->environment as $name => $value) {
            putenv($value === false ? $name : $name.'='.$value);
        }
        $this->connection->close();
    }

    /**
     * Keeps both representations behind one permission and fails closed as authority changes
     */
    public function testHttpAdmissionAndSafeRepresentations(): void
    {
        $probe = new class implements InstallationProbe {
            public int $attempts = 0;
            public bool $fail = false;

            /**
             * @inheritDoc
             */
            public function observe(Capability $capability): CapabilityReading
            {
                $this->attempts++;
                if ($this->fail) {
                    throw new RuntimeException('postgresql://invented-password@example.test/private-marker');
                }

                return match ($capability) {
                    Capability::POSTGRESQL => new CapabilityReading(CapabilityReason::TIMEOUT),
                    Capability::HTTPS_INGRESS => new CapabilityReading(CapabilityReason::HOST_INGRESS_NOT_CHECKABLE),
                    Capability::APPROVED_ROOTS => new CapabilityReading(CapabilityReason::AVAILABLE, roots: [
                        new ApprovedRootCapability('root:demo', true, true, false, false, CapabilityReason::AVAILABLE)
                    ]),
                    Capability::APPLICATION => new CapabilityReading(
                        CapabilityReason::AVAILABLE,
                        CapabilityVersion::read('8.5.12')
                    ),
                    default => new CapabilityReading(CapabilityReason::NOT_CHECKABLE),
                };
            }
        };
        $this->connection->executeStatement('TRUNCATE users, roles, permissions, audit_evidence CASCADE');
        $accessTokenFixture = new AccessTokens();
        $accessTokenFixture->clock->time = new DateTimeImmutable('2026-10-26T12:00:00Z');
        putenv('APP_ACCESS_TOKEN_CONFIG='.json_encode($accessTokenFixture->configuration, JSON_THROW_ON_ERROR));
        $container = require dirname(__DIR__, 3).'/config/services.php';
        self::assertInstanceOf(Container::class, $container);
        $this->observeJourneyDiagnostics($container);
        $container->set(InstallationProbe::class, static fn(): InstallationProbe => $probe);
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
        $container->get(CommandBus::class)->execute(new ReconcileManagedPolicy($container->get(ManagedPolicy::class)));
        $token = $this->token($container, $accessTokenFixture);
        $unauthorized = $this->request($app, 'text/plain', null);
        self::assertSame(401, $unauthorized->getStatusCode());
        self::assertSame('application/json', $unauthorized->getHeaderLine('Content-Type'));
        self::assertSame(0, $probe->attempts);

        $response = $this->request($app, 'application/json', $token);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('Accept', $response->getHeaderLine('Vary'));
        self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $response->getHeaderLine('X-Correlation-ID'));
        (new ValidatorBuilder())->fromJson(Document::generate())->getResponseValidator()->validate(
            new OperationAddress(self::PATH, 'get'),
            $response
        );
        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('success', $data['status']);
        self::assertSame('timeout', $data['data']['capabilities'][1]['reason_code']);
        self::assertSame('unavailable', $data['data']['capabilities'][1]['observed_state']);
        $ingress = $data['data']['capabilities'][3];
        self::assertSame('https_ingress', $ingress['key']);
        self::assertSame('not_checkable', $ingress['observed_state']);
        self::assertSame('host_ingress_not_checkable', $ingress['reason_code']);
        self::assertStringContainsString('./bin/https check-ingress', $ingress['explanation']);
        $root = [
            'locator'       => 'root:demo',
            'configured'    => true,
            'mounted'       => true,
            'readable'      => true,
            'write_granted' => false,
            'writable'      => false,
            'reason_code'   => 'available'
        ];
        self::assertSame($root, $data['data']['capabilities'][4]['approved_roots'][0]);
        self::assertStringNotContainsString(self::PRIVATE_MARKER, (string) $response->getBody());
        self::assertSame(8, $probe->attempts);

        $text = $this->request($app, 'text/plain', $token);
        self::assertSame(200, $text->getStatusCode());
        self::assertSame('text/plain; charset=utf-8', $text->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $text->getHeaderLine('Cache-Control'));
        self::assertStringContainsString('root:demo: configured, mounted=yes', (string) $text->getBody());
        self::assertStringContainsString('postgresql: unavailable', (string) $text->getBody());
        self::assertStringContainsString('./bin/https check-ingress', (string) $text->getBody());
        self::assertStringNotContainsString(self::PRIVATE_MARKER, (string) $text->getBody());
        self::assertSame(16, $probe->attempts);

        $probe->fail = true;
        $failed = $this->request($app, 'text/plain', $token);
        self::assertSame(500, $failed->getStatusCode());
        self::assertSame('application/json', $failed->getHeaderLine('Content-Type'));
        self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $failed->getHeaderLine('X-Correlation-ID'));
        self::assertStringNotContainsString(self::PRIVATE_MARKER, (string) $failed->getBody());
        self::assertSame(17, $probe->attempts);

        $this->connection->executeStatement(
            'DELETE FROM role_permissions WHERE permission_id = (SELECT id FROM permissions WHERE name = ?)',
            ['READ_INSTALLATION_INFORMATION']
        );
        $forbidden = $this->request($app, 'text/plain', $token);
        self::assertSame(403, $forbidden->getStatusCode());
        self::assertStringNotContainsString('root:demo', (string) $forbidden->getBody());
        self::assertSame(17, $probe->attempts);
        $this->assertSecretObservability($failed, $this->connection, $this->journeyLogs, [self::PRIVATE_MARKER]);
    }

    /**
     * Runs both supported URL spellings through the bounded worker against the guarded database
     */
    public function testDatabaseUrlSpellingsReachTheWorker(): void
    {
        $url = (string) getenv('TEST_DATABASE_URL');
        $expectedVersion = new DatabaseCapabilityCheck()->version($this->connection);
        foreach (['postgres', 'postgresql'] as $scheme) {
            $fixtureUrl = preg_replace('/\A[^:]+:/', $scheme.':', $url);
            self::assertIsString($fixtureUrl);
            $probe = new PlanningInstallationProbe(
                dirname(__DIR__, 3).'/scripts/installation_capability_probe.php',
                static fn(array $command, float $timeout): Process =>
                    new Process($command, env: ['DATABASE_URL' => $fixtureUrl], timeout: $timeout)
            );
            $database = $probe->observe(Capability::POSTGRESQL);
            self::assertSame(CapabilityReason::AVAILABLE, $database->reason(), $scheme);
            self::assertSame($expectedVersion, $database->version()?->number(), $scheme);
            self::assertSame(CapabilityReason::AVAILABLE, $probe->observe(Capability::MIGRATIONS)->reason(), $scheme);
        }
    }

    /**
     * Compares the real schema status and detects missing or unrecognized history without writing it
     */
    public function testPostgresMigrationDiagnosis(): void
    {
        $check = new DatabaseCapabilityCheck();
        $files = glob(dirname(__DIR__, 3).'/database/migrations/Version*.php');
        self::assertNotNull(CapabilityVersion::read($check->version($this->connection)));
        self::assertSame(CapabilityReason::AVAILABLE, $check->migrations($this->connection, $files));
        $this->connection->beginTransaction();
        try {
            $this->connection->executeStatement('CREATE TEMP TABLE doctrine_migration_versions (version text)');
            self::assertSame(CapabilityReason::MIGRATION_REQUIRED, $check->migrations($this->connection, $files));
            $marker = ['version' => '/private/fixture-migration-marker'];
            $this->connection->insert('doctrine_migration_versions', $marker);
            self::assertSame(CapabilityReason::MIGRATION_MISMATCH, $check->migrations($this->connection, $files));
            self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM doctrine_migration_versions'));
        } finally {
            $this->connection->rollBack();
        }
    }

    /**
     * Issues a real test bearer against an authoritative actor and current session
     */
    private function token(Container $container, AccessTokens $accessTokenFixture): string
    {
        $now = $accessTokenFixture->clock->now()->modify('-1 minute');
        $actor = User::invite(UserId::generate(), EmailAddress::fromString('diagnostic@example.test'), $now);
        $passwordHash = password_hash('invented-password', PASSWORD_BCRYPT, ['cost' => 4]);
        $actor->activate(PasswordHash::fromString($passwordHash), $now);
        $actor->assignRole(RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID), $now);
        $container->get(Connection::class)->transactional(fn() => $container->get(UserRepository::class)->add($actor));
        $session = RefreshSession::start(
            RefreshSessionId::generate(),
            $actor->getId(),
            RefreshCredential::fromString(bin2hex(random_bytes(32))),
            $now,
            $now->modify('+1 day'),
            $now->modify('+2 days'),
            $actor->getAuthenticationVersion(),
            false
        );
        $this->connection->transactional(fn() => RefreshSessionRecords::insert($this->connection, $session));
        $claims = $accessTokenFixture->claims();
        $claims['sub'] = $actor->getId()->toString();
        $claims['sid'] = $session->getId()->toString();
        $claims['auth_version'] = $actor->getAuthenticationVersion();

        return $accessTokenFixture->signed(json_encode($claims, JSON_THROW_ON_ERROR));
    }

    /**
     * Makes a request to the actual API with no mock route or authorization bypass
     *
     * @phpstan-param App<Container> $app
     */
    private function request(App $app, string $accept, ?string $token): ResponseInterface
    {
        $request = new ServerRequestFactory()->createServerRequest('GET', self::PATH)
            ->withHeader('Accept', $accept);

        return $app->handle($token === null ? $request : $request->withHeader('Authorization', 'Bearer '.$token));
    }
}
