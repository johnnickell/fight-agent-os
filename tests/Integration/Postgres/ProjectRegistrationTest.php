<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Console\BootstrapWorkspaceCommand;
use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Adapter\Persistence\RefreshSessionRecords;
use App\Adapter\Persistence\Workspace\Project\PostgresProjectRepository;
use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Domain\Authorization\InstallationManagedPolicy;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderTicket\Event\WayfinderTicketCreated;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\Event\CheckoutLinked;
use App\Domain\Workspace\Checkout\Event\CheckoutRelinked;
use App\Domain\Workspace\Host\Command\EnrollInitialHost;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\Event\ProjectArchived;
use App\Domain\Workspace\Project\Event\ProjectRegistered;
use App\Domain\Workspace\Project\Event\ProjectRestored;
use App\Domain\Workspace\Project\Event\ProjectSourceChanged;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\Command\BootstrapWorkspace;
use App\Domain\Workspace\Workspace\Query\FindInitialWorkspace;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\Event\WorktreeDesignated;
use App\Domain\Workspace\Worktree\Event\WorktreeLinked;
use App\Domain\Workspace\Worktree\Worktree;
use App\Domain\Workspace\Worktree\WorktreeId;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\Command\ReconcileManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionRepository;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Utility\ClassName;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use LogicException;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\AccessTokens;
use Tests\Support\QualifiedCheckoutObservation;
use Tests\Support\SecretObservability;
use Tests\Support\WorkspaceTestClock;
use Tooling\OpenApi\Document;

/**
 * Exercises actual Project HTTP admission, configured CQRS, atomic claims/audit and current-state recovery
 */
final class ProjectRegistrationTest extends TestCase
{
    use SecretObservability;

    private Connection $connection;
    private Container $container;
    /** @var App<Container> */
    private App $app;
    private User $actor;
    private RefreshSession $session;
    private Role $operationRole;
    private WorkspaceId $workspace;
    private string $token;
    /** @var array<string, string|false> */
    private array $environment = [];
    /** @var list<array{bool, int}> */
    private array $events = [];
    private TestHandler $logs;
    private bool $dispatchThrows = false;
    private ?CheckoutObserver $checkoutObserver = null;
    private bool $checkoutReplyLost = false;
    private bool $relinkReplyLost = false;
    /** @var class-string|null */
    private ?string $projectReplyLost = null;
    /** @var list<class-string> */
    private array $checkoutEvents = [];
    private DateTimeImmutable $time;

    /**
     * Boots actual routes with independent explicit fixture grants
     */
    protected function setUp(): void
    {
        $url = (string) getenv('TEST_DATABASE_URL');
        $guard = new DatabaseTargetGuard(explode(',', (string) getenv('TEST_DATABASE_ALLOWED_HOST')));
        $expected = $guard->assertConfigured((string) getenv('APP_ENV'), $url);
        $this->connection = DriverManager::getConnection((new DsnParser([
            'postgres' => 'pdo_pgsql', 'postgresql' => 'pdo_pgsql'
        ]))->parse($url));
        $guard->assertConnected($this->connection, $expected);
        $this->connection->executeStatement(<<<'SQL'
TRUNCATE users, roles, permissions, workspaces, reference_generation_limits,
    event_store_events, wayfinder_payloads CASCADE
SQL);
        $this->connection->executeStatement('UPDATE event_store_global_position SET position = 0 WHERE singleton = 1');
        foreach (['DATABASE_URL', 'APP_ACCESS_TOKEN_CONFIG'] as $name) {
            $this->environment[$name] = getenv($name);
        }
        $accessTokenFixture = new AccessTokens();
        $accessTokenFixture->clock->time = new DateTimeImmutable('2026-11-08T05:00:00Z');
        $this->time = $accessTokenFixture->clock->now();
        $now = $this->time->modify('-1 minute');
        putenv('DATABASE_URL='.$url);
        putenv('APP_ACCESS_TOKEN_CONFIG='.json_encode($accessTokenFixture->configuration, JSON_THROW_ON_ERROR));
        $this->logs = new TestHandler();
        $this->freshApplication();
        $container = $this->container;
        $container->get(CommandBus::class)->execute(new ReconcileManagedPolicy(
            $container->get(ManagedPolicy::class)
        ));
        $permissionIds = [];
        foreach (['READ_PROJECTS', 'REGISTER_PROJECTS', 'GENERATE_REFERENCE_IDS'] as $name) {
            $permissionIds[] = $container->get(PermissionRepository::class)
                ->getByName(PermissionName::fromString($name))->getId();
        }
        $this->operationRole = Role::define(
            RoleId::generate(),
            RoleName::fromString('ROLE_PROJECT_FIXTURE'),
            $permissionIds,
            $now
        );
        $container->get(TransactionalUnitOfWork::class)->commitTransactional(
            fn() => $container->get(RoleRepository::class)->add($this->operationRole)
        );
        $this->actor = User::invite(UserId::generate(), EmailAddress::fromString('registrar@example.test'), $now);
        $this->actor->activate(
            PasswordHash::fromString((string) password_hash('fixture-password', PASSWORD_BCRYPT)),
            $now
        );
        $this->actor->assignRole(RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID), $now);
        $this->actor->assignRole($this->operationRole->getId(), $now);
        $container->get(TransactionalUnitOfWork::class)->commitTransactional(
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
        $this->workspace = WorkspaceId::generate();
        $container->get(CommandBus::class)->execute(new BootstrapWorkspace($this->workspace, $this->actor->getId()));
    }

    /**
     * Removes only owned fault injection and restores configuration
     */
    protected function tearDown(): void
    {
        $this->connection->executeStatement(
            'ALTER TABLE workspace_audit DROP CONSTRAINT IF EXISTS project_fixture_abort'
        );
        foreach ($this->environment as $name => $value) {
            putenv($value === false ? $name : $name.'='.$value);
        }
        $this->connection->close();
    }

    /**
     * Creates atomic state and audit then reconciles a lost response through fresh independent reads
     */
    public function testCreationAndFreshQueryRecovery(): void
    {
        $input = $this->input('alpha');
        $created = $this->assertResponse($this->request('POST', '', $input), 201, 'register')['data'];
        self::assertSame(['project_id'], array_keys($created));
        $id = $created['project_id'];
        $view = $this->assertResponse($this->request('GET', '/'.$id), 200, 'get')['data'];
        self::assertSame($this->workspace->toString(), $view['workspace_id']);
        self::assertSame($this->actor->getId()->toString(), $view['created_by']);
        self::assertSame('Project alpha', $view['display_name']);
        self::assertSame([[false, 1]], $this->events);
        $before = $this->counts();
        $conflict = $this->request('POST', '', $input);
        $this->assertResponse($conflict, 409, 'register');
        self::assertStringNotContainsString($id, (string) $conflict->getBody());
        $page = $this->assertResponse($this->request('GET'), 200, 'list')['data'];
        self::assertSame([$view], $page['items']);
        self::assertSame($before, $this->counts());
        self::assertCount(1, $this->events);
        self::assertSame([1, 1, 0, 2, 0], $before);
    }

    /**
     * Preserves committed state after post-commit failure without replaying the original response
     */
    public function testPostCommitDispatchUncertainty(): void
    {
        $this->dispatchThrows = true;
        $input = $this->input('lost-response');
        $this->assertResponse($this->request('POST', '', $input), 500, 'register');
        self::assertSame([1, 1, 0, 2, 0], $this->counts());
        $this->assertResponse($this->request('POST', '', $input), 409, 'register');
        $page = $this->assertResponse($this->request('GET'), 200, 'list')['data'];
        self::assertSame('lost-response', $page['items'][0]['slug']);
        $this->assertResponse($this->request('GET', '/'.$page['items'][0]['project_id']), 200, 'get');
        self::assertCount(1, $this->events);
    }

    /**
     * Keeps committed Project and audit discoverable after a lost commit acknowledgement
     */
    public function testLostCommitAcknowledgementRetainsStateWithoutPublishingSuccess(): void
    {
        $connection = $this->container->get(Connection::class);
        $uncertainConnection = new class (
            $connection->getParams(),
            $connection->getDriver(),
            $connection->getConfiguration()
        ) extends Connection {
            /**
             * Loses the acknowledgement only after PostgreSQL completes the real commit
             */
            public function commit(): void
            {
                parent::commit();
                throw new RuntimeException('private-commit-acknowledgement');
            }
        };
        try {
            $response = $this->request(
                'POST',
                '',
                $this->input('lost-acknowledgement'),
                connection: $uncertainConnection
            );
            $this->assertResponse($response, 500, 'register');
            self::assertStringNotContainsString('private-commit-acknowledgement', (string) $response->getBody());
            self::assertTrue($this->container->get(TransactionalUnitOfWork::class)->isClosed());
            self::assertFalse($uncertainConnection->isTransactionActive());
            self::assertSame([1, 1, 0, 2, 0], $this->counts());
            self::assertSame([], $this->events);
        } finally {
            $uncertainConnection->close();
        }
        $this->freshApplication();
        $page = $this->assertResponse($this->request('GET'), 200, 'list')['data'];
        self::assertSame('lost-acknowledgement', $page['items'][0]['slug']);
        $this->assertResponse($this->request('POST', '', $this->input('lost-acknowledgement')), 409, 'register');
        self::assertSame([1, 1, 0, 2, 0], $this->counts());
    }

    /**
     * Rolls back the complete Project and source set when required audit fails
     */
    public function testRequiredAuditRollback(): void
    {
        $before = $this->counts();
        $this->connection->executeStatement(<<<'SQL'
ALTER TABLE workspace_audit ADD CONSTRAINT project_fixture_abort CHECK (project_id IS NULL) NOT VALID
SQL);
        $input = $this->input('rollback');
        $input['primary_source'] = ['type' => 'git_network_v1', 'locator' => 'https://example.test/private-project'];
        $this->assertResponse($this->request('POST', '', $input), 500, 'register');
        self::assertSame($before, $this->counts());
        self::assertSame([], $this->events);
        self::assertStringNotContainsString(
            'project_fixture_abort',
            json_encode($this->logs->getRecords(), JSON_THROW_ON_ERROR)
        );
    }

    /**
     * Preserves canonical equivalence, generic distinctions, fork identities and bounded deterministic pages
     */
    public function testSourcesPreviewAndPagination(): void
    {
        $input = $this->input('alpha');
        $input['primary_source'] = ['type' => 'git_network_v1', 'locator' => 'https://GitHub.com/Team/Alpha.git'];
        $input['equivalent_sources'] = [['type' => 'git_network_v1', 'locator' => 'git@mirror.test:Team/Alpha']];
        $id = $this->assertResponse($this->request('POST', '', $input), 201, 'register')['data']['project_id'];
        $alpha = $this->assertResponse($this->request('GET', '/'.$id), 200, 'get')['data'];
        self::assertSame([
            'type' => 'github_repository_v1', 'authority' => 'github.com', 'owner' => 'team', 'repository' => 'alpha'
        ], $alpha['primary_source']);
        self::assertCount(1, $alpha['equivalent_sources']);
        $before = $this->counts();
        self::assertSame(['slug', 'source'], $this->assertResponse(
            $this->request('POST', '/conflict-preview', $input),
            200,
            'preview'
        )['data']['conflicts']);
        self::assertSame($before, $this->counts());
        foreach (['git@github.com:TEAM/ALPHA', 'git@mirror.test:Team/Alpha'] as $locator) {
            $contender = $this->input('contender');
            $contender['primary_source'] = ['type' => 'git_network_v1', 'locator' => $locator];
            $this->assertResponse($this->request('POST', '', $contender), 409, 'register');
        }
        foreach (
            [
            'fork'             => 'https://github.com/a-fork/alpha',
            'generic-case'     => 'https://mirror.test/team/Alpha',
            'generic-absolute' => 'ssh://git@mirror.test/Team/Alpha',
            'generic-suffix'   => 'git@mirror.test:Team/Alpha.git'
            ] as $slug => $locator
        ) {
            $other = $this->input($slug);
            $other['primary_source'] = ['type' => 'git_network_v1', 'locator' => $locator];
            $this->assertResponse($this->request('POST', '', $other), 201, 'register');
        }
        $expected = $this->connection->fetchFirstColumn('SELECT id FROM projects ORDER BY created_at, id');
        $before = $this->counts();
        $ids = [];
        foreach ([0, 2, 4] as $offset) {
            $page = $this->assertResponse($this->request('GET', '?limit=2&offset='.$offset), 200, 'list')['data'];
            array_push($ids, ...array_column($page['items'], 'project_id'));
            self::assertSame($offset < 4, $page['has_more']);
        }
        self::assertSame($expected, $ids);
        self::assertSame($before, $this->counts());
        $this->assertResponse($this->request('GET', '?limit=101'), 400, 'list');
        $this->assertResponse($this->request('GET', '/'.ProjectId::generate()->toString()), 404, 'get');
    }

    /**
     * Bounds Project and source queries without changing page contents, ordering or workspace scope
     */
    public function testProjectPagesUseBoundedQueries(): void
    {
        $source = static fn(string $name): array => [
            'type' => 'git_network_v1', 'locator' => 'https://github.com/team/'.$name
        ];
        $alpha = $this->assertResponse($this->request('POST', '', [
            ...$this->input('alpha'),
            'primary_source'     => $source('primary'),
            'equivalent_sources' => [$source('z-mirror'), $source('a-mirror')]
        ]), 201, 'register')['data']['project_id'];
        $beta = $this->assertResponse(
            $this->request('POST', '', $this->input('beta')),
            201,
            'register'
        )['data']['project_id'];
        $gamma = $this->assertResponse($this->request('POST', '', [
            ...$this->input('gamma'), 'primary_source' => $source('other-project')
        ]), 201, 'register')['data']['project_id'];
        $this->connection->update('projects', ['created_at' => $this->time->modify('-1 day')->format(DATE_ATOM)], [
            'id' => $alpha
        ]);
        $remaining = [$beta, $gamma];
        sort($remaining, SORT_STRING);
        $views = array_map(fn(string $id): array => $this->assertResponse(
            $this->request('GET', '/'.$id),
            200,
            'get'
        )['data'], [$alpha, ...$remaining]);
        self::assertSame(['a-mirror', 'z-mirror'], array_column($views[0]['equivalent_sources'], 'repository'));
        $sourceLess = $views[$remaining[0] === $beta ? 1 : 2];
        self::assertNull($sourceLess['primary_source']);
        self::assertSame([], $sourceLess['equivalent_sources']);

        $queryLogHandler = new TestHandler();
        $configuration = new Configuration();
        $configuration->setMiddlewares([new Middleware(new Logger('project-page-queries', [$queryLogHandler]))]);
        $connection = DriverManager::getConnection($this->connection->getParams(), $configuration);
        $connection->beginTransaction();
        try {
            // The real application permits only the initial Workspace. Create a second one just for this fixture.
            $connection->executeStatement('ALTER TABLE workspaces DROP CONSTRAINT ck_workspaces_initial_slot');
            $foreign = WorkspaceId::generate();
            $connection->insert('workspaces', [
                'id'                => $foreign->toString(),
                'installation_slot' => 'fixture',
                'created_at'        => $this->time->format(DATE_ATOM)
            ]);
            (new PostgresProjectRepository($connection))->add(Project::register(
                ProjectId::generate(),
                $foreign,
                new ProjectMetadata('Foreign Project', 'foreign-project'),
                new ProjectSources(SourceDescriptor::fromInput($source('foreign-source'))),
                $this->actor->getId(),
                $this->time->modify('-2 days')
            ));

            $counts = [];
            $cases = [
                'empty'               => [3, 2, [], false],
                'partial'             => [2, 2, [$views[2]], false],
                'full'                => [0, 3, $views, false],
                'full with next page' => [0, 2, [$views[0], $views[1]], true]
            ];
            foreach ($cases as $case => [$offset, $limit, $items, $hasMore]) {
                $queryLogHandler->clear();
                $response = $this->request('GET', '?limit='.$limit.'&offset='.$offset, connection: $connection);
                self::assertSame([
                    'items' => $items, 'has_more' => $hasMore, 'offset' => $offset, 'limit' => $limit
                ], $this->assertResponse($response, 200, 'list')['data'], $case);
                $counts[$case] = count(array_filter(
                    $queryLogHandler->getRecords(),
                    static fn($record): bool => preg_match(
                        '/\bFROM\s+(?:projects|project_sources)\b/i',
                        (string) ($record->context['sql'] ?? '')
                    ) === 1
                ));
            }
            self::assertLessThanOrEqual(2, max($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        } finally {
            $connection->rollBack();
            $connection->close();
        }
    }

    /**
     * Refuses untrusted identity/replay fields and unsafe source input without echo or mutation
     *
     * @param array<string, mixed> $extra
     */
    #[DataProvider('invalidInputs')]
    public function testRejectedInput(array $extra, int $status): void
    {
        $before = $this->counts();
        $response = $this->request('POST', '', array_replace($this->input('invalid'), $extra));
        $this->assertResponse($response, $status, 'register');
        self::assertSame($before, $this->counts());
        self::assertSame([], $this->events);
        self::assertStringNotContainsString(
            'secret-marker',
            (string) $response->getBody().json_encode($this->logs->getRecords(), JSON_THROW_ON_ERROR)
        );
    }

    /**
     * Supplies closed transport and Domain refusal cases
     *
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function invalidInputs(): iterable
    {
        foreach (
            [
            'project_id', 'workspace_id', 'actor_id', 'revision', 'created_at', 'lifecycle', 'directory',
            'idempotency_key'
            ] as $field
        ) {
            yield $field => [[$field => 'secret-marker'], 400];
        }
        yield 'reserved slug' => [['slug' => 'api'], 422];
        yield 'coerced slug' => [['slug' => 'Project'], 422];
        yield 'invalid name' => [['display_name' => ' bad '], 422];
        yield 'credential locator' => [['primary_source' => [
            'type' => 'git_network_v1', 'locator' => 'https://user:secret-marker@example.test/repo'
        ]], 422];
        yield 'local authority' => [['primary_source' => [
            'type' => 'git_local_v1', 'locator' => '/private/secret-marker'
        ]], 422];
        yield 'provider authority' => [
            ['primary_source' => [
                'type'        => 'github_repository_v1',
                'locator'     => 'https://github.com/team/repo',
                'provider_id' => 'secret-marker'
            ]],
            422
        ];
        yield 'scalar primary' => [['primary_source' => 'secret-marker'], 400];
        yield 'equivalents object' => [['equivalent_sources' => (object) ['private' => 'secret-marker']], 400];
        yield 'equivalents scalar' => [['equivalent_sources' => ['secret-marker']], 422];
        yield 'unanchored equivalent' => [['equivalent_sources' => [[
            'type' => 'git_network_v1', 'locator' => 'https://example.test/a'
        ]]], 422];
    }

    /**
     * Reports invalid persisted facts as sanitized internal faults on otherwise valid reads
     *
     * @param 'source'|'metadata'|'sources' $fault
     */
    #[DataProvider('persistedFaults')]
    public function testPersistedFaultIsNotSubmittedInput(string $fault, string $operation): void
    {
        $input = $this->input('stored-fault');
        $input['primary_source'] = ['type' => 'git_network_v1', 'locator' => 'https://github.com/team/secret-marker'];
        $id = $this->assertResponse($this->request('POST', '', $input), 201, 'register')['data']['project_id'];
        match ($fault) {
            'source' => $this->connection->update('project_sources', [
                'source_key' => json_encode([
                    'type'       => 'github_repository_v1',
                    'authority'  => 'github.com',
                    'owner'      => 'TEAM',
                    'repository' => 'secret-marker'
                ], JSON_THROW_ON_ERROR)
            ], ['project_id' => $id]),
            'metadata' => $this->connection->update('projects', [
                'display_name' => ' secret-marker '
            ], ['id' => $id]),
            'sources' => $this->connection->update('project_sources', [
                'source_role' => 'equivalent'
            ], ['project_id' => $id])
        };
        $before = $this->counts();
        $events = $this->events;
        $response = $this->request('GET', $operation === 'get' ? '/'.$id : '');
        $body = $this->assertResponse($response, 500, $operation);
        self::assertSame('error', $body['status']);
        self::assertSame($before, $this->counts());
        self::assertSame($events, $this->events);
        foreach (['secret-marker', 'TEAM', $id, 'ProjectInputRejected'] as $private) {
            self::assertStringNotContainsString($private, (string) $response->getBody());
        }
        self::assertStringNotContainsString(
            'secret-marker',
            json_encode($this->logs->getRecords(), JSON_THROW_ON_ERROR)
        );
    }

    /**
     * Supplies independently admitted reads over malformed stored source, metadata and equivalence facts
     *
     * @return iterable<string, array{string, string}>
     */
    public static function persistedFaults(): iterable
    {
        foreach (['source', 'metadata', 'sources'] as $fault) {
            foreach (['get', 'list'] as $operation) {
                yield $fault.' '.$operation => [$fault, $operation];
            }
        }
    }

    /**
     * Admits read and register independently and checks fresh permission after revocation
     */
    public function testIndependentAdmission(): void
    {
        $id = $this->assertResponse(
            $this->request('POST', '', $this->input('alpha')),
            201,
            'register'
        )['data']['project_id'];
        $this->revokeOperation('READ_PROJECTS');
        $this->assertResponse($this->request('GET'), 403, 'list');
        $this->assertResponse($this->request('GET', '/'.$id), 403, 'get');
        $this->assertResponse($this->request('POST', '/conflict-preview', $this->input('alpha')), 403, 'preview');
        $this->assertResponse($this->request('POST', '', $this->input('beta')), 201, 'register');
        $this->assertResponse($this->request('POST', '', $this->input('alpha')), 409, 'register');
        $this->revokeOperation('REGISTER_PROJECTS');
        $this->assertResponse($this->request('POST', '', $this->input('gamma')), 403, 'register');
    }

    /**
     * Checks authentication, independent authority and scoped evidence on the real checkout preview route
     */
    public function testCheckoutPreviewInspectsOnlyAdmittedLocationWithoutWrites(): void
    {
        $project = $this->assertResponse($this->request('POST', '', $this->input('alpha')), 201, 'register');
        $id = $project['data']['project_id'];
        $suffix = '/'.$id.'/checkout-preview';
        $host = HostId::generate();
        $this->container->get(CommandBus::class)->execute(new EnrollInitialHost(
            $host,
            $this->workspace,
            $this->actor->getId()
        ));
        $observer = $this->createMock(CheckoutObserver::class);
        $observer->expects(self::once())->method('observe')->with($host, 'root:sample', 'checkout')
            ->willReturn(new CheckoutEvidence(
                'root:sample',
                '/private-root',
                '/private-root/checkout',
                '/private-root/checkout/.git',
                '/private-root/checkout/.git',
                'private-mount-identity',
                'private-object-identity',
                false,
                ['/private-root/other'],
                ['/unapproved-root/private'],
                [['name' => 'origin', 'kind' => 'url', 'locator' => 'https://example.test/private-remote']],
                'branch'
            ));
        $this->checkoutObserver = $observer;
        $body = ['host_id' => $host->toString(), 'root_locator' => 'root:sample', 'relative_path' => 'checkout'];
        $before = $this->counts();
        $this->assertResponse($this->request('POST', $suffix, $body, null, false), 401, 'checkout');
        $this->assertResponse($this->request('POST', $suffix, $body, WorkspaceId::generate()), 403, 'checkout');
        $missing = $this->request('POST', '/'.ProjectId::generate().'/checkout-preview', $body);
        $this->assertResponse($missing, 404, 'checkout');
        $invalid = $this->request('POST', $suffix, [...$body, 'confirmation' => true]);
        $this->assertResponse($invalid, 400, 'checkout');
        $badId = $this->request('POST', $suffix, [...$body, 'host_id' => 'not-an-id']);
        $this->assertResponse($badId, 422, 'checkout');
        $badPath = $this->request('POST', $suffix, [...$body, 'relative_path' => '../private-root']);
        $unavailable = $this->assertResponse($badPath, 200, 'checkout');
        self::assertSame('invalid_location', $unavailable['data']['reason']);
        self::assertNull($unavailable['data']['worktree']);
        $response = $this->request('POST', $suffix, $body);
        $advisory = $this->assertResponse($response, 200, 'checkout');
        self::assertSame([
            'reason'                       => 'no_approved_source_match',
            'root'                         => 'root:sample',
            'worktree'                     => 'checkout',
            'common_directory'             => 'checkout/.git',
            'available_linked_worktrees'   => 1,
            'unavailable_linked_worktrees' => 1,
            'head_kind'                    => 'branch',
            'confirmation'                 => null
        ], $advisory['data']);
        $this->assertSecretObservability($response, $this->connection, $this->logs, [
            '/private-root', '/unapproved-root', 'private-remote', 'private-mount-identity', 'private-object-identity'
        ]);
        $this->revokeOperation('PREVIEW_PROJECT_CHECKOUTS', custom: false);
        $this->assertResponse($this->request('POST', $suffix, $body), 403, 'checkout');
        $this->assertResponse($this->request('GET', '/'.$id), 200, 'get');
        self::assertSame($before, $this->counts());
    }

    /**
     * Confirms exact proposals, shares a Checkout and withholds designation after a same-path replacement
     */
    public function testConfirmedCheckoutFlow(): void
    {
        [$project, $host, $observer] = $this->checkoutFixture();
        $first = $this->checkoutBody($project, $host, 'checkout');
        $sibling = $this->checkoutBody($project, $host, 'sibling');
        $collection = '/'.$project.'/checkouts';
        $designation = '/'.$project.'/designated-worktree';
        $this->assertResponse($this->request('GET', $collection, authenticated: false), 401, 'links');
        $this->assertResponse($this->request('POST', $collection, $first, WorkspaceId::generate()), 403, 'link');
        $this->assertResponse($this->request('POST', $collection, ['host_id' => $host->toString()]), 400, 'link');
        $this->assertResponse($this->request('POST', $collection, [...$first, 'confirm' => false]), 422, 'link');
        $changed = $this->request('POST', $collection, [...$first, 'relative_path' => 'sibling']);
        $this->assertResponse($changed, 409, 'link');
        $this->assertResponse($this->request('POST', $collection, $first), 200, 'link');
        $this->assertResponse($this->request('POST', $collection, $first), 409, 'link');
        $this->assertResponse($this->request('POST', $collection, $sibling), 409, 'link');
        $location = ['host_id' => $host->toString(), 'root_locator' => 'root:sample'];
        foreach (['checkout' => 'existing_link_matches', 'sibling' => 'shared_common_directory'] as $path => $reason) {
            $match = $this->assertResponse($this->request('POST', '/'.$project.'/checkout-match', [
                ...$location, 'relative_path' => $path
            ]), 200, 'match')['data'];
            self::assertSame('automatic', $match['outcome']);
            self::assertSame($reason, $match['reason']);
        }
        $fresh = $this->checkoutBody($project, $host, 'sibling');
        $this->assertResponse($this->request('POST', $collection, $fresh), 200, 'link');
        $response = $this->request('GET', $collection);
        self::assertStringNotContainsString('/private-', (string) $response->getBody());
        self::assertStringNotContainsString('sample.git', (string) $response->getBody());
        $linked = $this->assertResponse($response, 200, 'links')['data'];
        self::assertSame(3, $linked['revision']);
        self::assertCount(2, $linked['worktrees']);
        $worktrees = array_column($linked['worktrees'], null, 'relative_path');
        self::assertSame($worktrees['checkout']['checkout_id'], $worktrees['sibling']['checkout_id']);
        self::assertNotSame($worktrees['checkout']['worktree_id'], $worktrees['sibling']['worktree_id']);
        self::assertSame(['available', 'available'], array_column($linked['worktrees'], 'availability'));
        self::assertSame('main', $worktrees['checkout']['branch']);
        self::assertNull($worktrees['sibling']['branch']);
        self::assertSame('detached', $worktrees['sibling']['head_kind']);
        self::assertSame(['checkout_linked', 'worktree_linked', 'worktree_linked'], $this->history());
        $choose = ['worktree_id' => $worktrees['checkout']['worktree_id'], 'expected_revision' => 3];
        $this->assertResponse($this->request('PUT', $designation, $choose), 200, 'designate');
        $next = ['worktree_id' => $worktrees['sibling']['worktree_id'], 'expected_revision' => 3];
        $this->assertResponse($this->request('PUT', $designation, $next), 409, 'designate');
        $changed = $this->request('PUT', $designation, [...$next, 'expected_revision' => 4]);
        $this->assertResponse($changed, 200, 'designate');
        $observer->replacePrimary = true;
        $unavailable = $this->request('PUT', $designation, [...$choose, 'expected_revision' => 5]);
        $this->assertResponse($unavailable, 409, 'designate');
        $current = $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        self::assertSame(5, $current['revision']);
        $current = array_column($current['worktrees'], null, 'relative_path');
        self::assertSame('unavailable', $current['checkout']['availability']);
        self::assertNull($current['checkout']['head_kind']);
        self::assertNull($current['checkout']['branch']);
        self::assertFalse($current['checkout']['designated']);
        self::assertTrue($current['sibling']['designated']);
        self::assertCount(5, $this->history());
        $this->revokeOperation('READ_PROJECT_CHECKOUTS', custom: false);
        $this->assertResponse($this->request('GET', $collection), 403, 'links');
        $detail = $this->request('GET', '/'.$project);
        $this->assertResponse($detail, 200, 'get');
        self::assertSame(
            '</api/v1/workspaces/'.$this->workspace->toString().'/projects'.$collection.'>; rel="related"',
            $detail->getHeaderLine('Link')
        );
        $this->revokeOperation('LINK_PROJECT_CHECKOUTS', custom: false);
        $this->assertResponse($this->request('POST', $collection, $first), 403, 'link');
        $this->revokeOperation('DESIGNATE_PROJECT_WORKTREES', custom: false);
        $denied = $this->request('PUT', $designation, [...$next, 'expected_revision' => 5]);
        $this->assertResponse($denied, 403, 'designate');
    }

    /**
     * Retains Host claims across root approvals while allowing a distinct clone
     */
    public function testCheckoutClaimsSurviveRootApprovalChange(): void
    {
        [$project, $host, $observer] = $this->checkoutFixture();
        $collection = '/'.$project.'/checkouts';
        $first = $this->checkoutBody($project, $host, 'checkout');
        $this->assertResponse($this->request('POST', $collection, $first), 200, 'link');
        $before = $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        $observer->rootLocator = 'root:renamed';
        $preview = $this->assertResponse($this->request('POST', '/'.$project.'/checkout-preview', [
            'host_id' => $host->toString(), 'root_locator' => $observer->rootLocator, 'relative_path' => 'checkout'
        ]), 200, 'checkout')['data'];
        self::assertSame('physical_claim_conflict', $preview['reason']);
        self::assertNull($preview['confirmation']);
        $after = $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        self::assertSame($before['revision'], $after['revision']);
        self::assertCount(1, $after['worktrees']);
        self::assertSame($before['worktrees'][0]['worktree_id'], $after['worktrees'][0]['worktree_id']);
        self::assertSame($before['worktrees'][0]['checkout_id'], $after['worktrees'][0]['checkout_id']);
        self::assertSame('unavailable', $after['worktrees'][0]['availability']);
        self::assertSame(['checkout_linked', 'worktree_linked'], $this->history());

        $clone = $this->checkoutBody($project, $host, 'clone', $observer->rootLocator);
        $this->assertResponse($this->request('POST', $collection, $clone), 200, 'link');
        $current = $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        $worktrees = array_column($current['worktrees'], null, 'relative_path');
        self::assertSame('available', $worktrees['clone']['availability']);
        self::assertNotSame($worktrees['checkout']['checkout_id'], $worktrees['clone']['checkout_id']);
        self::assertSame(
            ['/private-host/checkout/.git', '/private-host/clone/.git'],
            $this->connection->fetchFirstColumn('SELECT common_path FROM checkouts ORDER BY common_path')
        );
    }

    /**
     * Refuses a fresh first link for the same linked Worktree observed at a moved path
     */
    public function testCheckoutRefusesObservedWorktreeMove(): void
    {
        [$project, $host, $observer] = $this->checkoutFixture();
        $collection = '/'.$project.'/checkouts';
        $designation = '/'.$project.'/designated-worktree';
        $first = $this->checkoutBody($project, $host, 'sibling');
        $this->assertResponse($this->request('POST', $collection, $first), 200, 'link');
        $linked = $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        $choose = ['worktree_id' => $linked['worktrees'][0]['worktree_id'], 'expected_revision' => $linked['revision']];
        $this->assertResponse($this->request('PUT', $designation, $choose), 200, 'designate');
        $observer->siblingPath = 'moved';
        $before = $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        self::assertSame('unavailable', $before['worktrees'][0]['availability']);
        self::assertTrue($before['worktrees'][0]['designated']);
        $history = $this->history();
        self::assertSame(['checkout_linked', 'worktree_linked', 'worktree_designated'], $history);

        $match = $this->assertObservedMoveRefusal($project, $host, 'existing_worktree_needs_reconciliation');
        self::assertSame($before['worktrees'][0]['worktree_id'], $match['worktree_id']);
        $evidence = $observer->observe($host, 'root:sample', 'moved');
        self::assertNotNull($evidence?->getContinuity());
        $candidate = $evidence->getContinuity();
        $checkout = $this->container->get(CheckoutRepository::class)->at($host, $candidate->getCommonPath());
        self::assertNotNull($checkout);
        $worktree = new Worktree(
            WorktreeId::generate(),
            $checkout,
            'root:sample',
            'moved',
            $candidate->getWorktreePath(),
            $candidate->getWorktreeIdentity(),
            $evidence->getApprovalIdentity()
        );
        $this->assertObservationWriteConflict(
            'worktree_claim',
            fn() => $this->container->get(WorktreeRepository::class)->add($worktree)
        );
        self::assertSame($before, $this->assertResponse($this->request('GET', $collection), 200, 'links')['data']);
        self::assertSame($history, $this->history());
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM checkouts'));
    }

    /**
     * Refuses the same common-directory observation at a moved path on the Host, regardless of Project
     */
    public function testCheckoutRefusesObservedCheckoutMove(): void
    {
        [$project, $host, $observer] = $this->checkoutFixture();
        $otherSource = 'https://example.test/other.git';
        $other = $this->assertResponse($this->request('POST', '', [...$this->input('beta'),
            'primary_source' => ['type' => 'git_network_v1', 'locator' => $otherSource]
        ]), 201, 'register')['data']['project_id'];
        $collection = '/'.$project.'/checkouts';
        $first = $this->checkoutBody($project, $host, 'checkout');
        $this->assertResponse($this->request('POST', $collection, $first), 200, 'link');
        $linked = $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        $choose = ['worktree_id' => $linked['worktrees'][0]['worktree_id'], 'expected_revision' => $linked['revision']];
        $this->assertResponse($this->request('PUT', '/'.$project.'/designated-worktree', $choose), 200, 'designate');
        $observer->primaryPath = 'moved';
        $before = $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        self::assertSame('unavailable', $before['worktrees'][0]['availability']);
        self::assertTrue($before['worktrees'][0]['designated']);
        $historySql = 'SELECT * FROM checkout_link_history ORDER BY revision_id';
        $history = $this->connection->fetchAllAssociative($historySql);
        $events = [CheckoutLinked::class, WorktreeLinked::class, WorktreeDesignated::class];
        self::assertSame($events, $this->checkoutEvents);

        $match = $this->assertObservedMoveRefusal($project, $host, 'existing_checkout_observed_at_new_location');
        self::assertSame($before['worktrees'][0]['checkout_id'], $match['checkout_id']);
        // Match the other Project's source without changing the same mount/common-directory observation.
        $observer->sourceLocator = $otherSource;
        $this->assertObservedMoveRefusal($other, $host, 'physical_claim_conflict');
        $candidate = $observer->observe($host, 'root:sample', 'moved')?->getContinuity();
        self::assertNotNull($candidate);
        $checkout = new Checkout(
            CheckoutId::generate(),
            $this->workspace,
            ProjectId::fromString($other),
            $host,
            $candidate->getCommonPath(),
            $candidate->getCommonIdentity()
        );
        $this->assertObservationWriteConflict(
            'checkout_claim',
            fn() => $this->container->get(CheckoutRepository::class)->add($checkout)
        );
        $otherCollection = '/'.$other.'/checkouts';
        self::assertSame(
            ['revision' => 1, 'worktrees' => [], 'recent_history' => []],
            $this->assertResponse($this->request('GET', $otherCollection), 200, 'links')['data']
        );
        self::assertSame($before, $this->assertResponse($this->request('GET', $collection), 200, 'links')['data']);
        self::assertSame($history, $this->connection->fetchAllAssociative($historySql));
        self::assertSame($events, $this->checkoutEvents);
        self::assertSame(
            [['id' => $before['worktrees'][0]['checkout_id'], 'common_path' => '/private-host/checkout/.git']],
            $this->connection->fetchAllAssociative('SELECT id, common_path FROM checkouts')
        );
    }

    /**
     * Checks that first-link preview withholds consent and match gives only the admissible next action
     *
     * @return array<string, mixed>
     */
    private function assertObservedMoveRefusal(string $project, HostId $host, string $reason): array
    {
        $input = ['host_id' => $host->toString(), 'root_locator' => 'root:sample', 'relative_path' => 'moved'];
        $match = $this->assertResponse($this->request('POST', '/'.$project.'/checkout-match', $input), 200, 'match');
        self::assertSame($reason, $match['data']['reason']);
        self::assertNull($match['data']['confirmation']);
        if ($reason === 'physical_claim_conflict') {
            self::assertSame('refused', $match['data']['outcome']);
            self::assertSame('inspect_registration', $match['data']['next_action']);
            self::assertNull($match['data']['checkout_id']);
            self::assertNull($match['data']['worktree_id']);
        } else {
            self::assertSame('confirmation_required', $match['data']['outcome']);
            self::assertSame('select_worktree_to_reconcile', $match['data']['next_action']);
        }
        $preview = $this->assertResponse(
            $this->request('POST', '/'.$project.'/checkout-preview', $input),
            200,
            'checkout'
        )['data'];
        self::assertSame('physical_claim_conflict', $preview['reason']);
        self::assertNull($preview['confirmation']);

        return $match['data'];
    }

    /**
     * Checks that persistence still refuses a duplicate observation at a different path
     */
    private function assertObservationWriteConflict(string $reason, callable $insert): void
    {
        try {
            $this->container->get(TransactionalUnitOfWork::class)->commitTransactional($insert);
            self::fail('The write must refuse a retained observation, even at a different path.');
        } catch (ProjectConflict $conflict) {
            self::assertSame($reason, $conflict->getReason());
        }
    }

    /**
     * Competing links and competing designations observe the same revision but each produce one winner
     */
    public function testCompetingCheckoutChanges(): void
    {
        [$project, $host] = $this->checkoutFixture();
        $first = $this->checkoutBody($project, $host, 'checkout');
        $sibling = $this->checkoutBody($project, $host, 'sibling');
        $links = $this->compete([
            [...$this->workerInput($first), 'mode' => 'link', 'project' => $project],
            [...$this->workerInput($sibling), 'mode' => 'link', 'project' => $project]
        ]);
        $statuses = array_column($links, 'status');
        sort($statuses);
        self::assertSame([200, 409], $statuses);
        self::assertSame(['checkout_linked', 'worktree_linked'], $this->history());
        $collection = '/'.$project.'/checkouts';
        $current = $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        self::assertSame(2, $current['revision']);
        self::assertCount(1, $current['worktrees']);
        $remaining = $current['worktrees'][0]['relative_path'] === 'sibling' ? 'checkout' : 'sibling';
        $fresh = $this->checkoutBody($project, $host, $remaining);
        $this->assertResponse($this->request('POST', $collection, $fresh), 200, 'link');
        $current = $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        $results = $this->compete(array_values(array_map(fn(array $worktree): array => [
            ...$this->workerInput([
                'worktree_id'       => $worktree['worktree_id'],
                'expected_revision' => $current['revision']
            ]),
            'mode' => 'designate', 'project' => $project
        ], $current['worktrees'])));
        $statuses = array_column($results, 'status');
        sort($statuses);
        self::assertSame([200, 409], $statuses);
        $current = $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        self::assertSame(4, $current['revision']);
        self::assertCount(1, array_filter(array_column($current['worktrees'], 'designated')));
        self::assertSame(
            ['checkout_linked', 'worktree_linked', 'worktree_linked', 'worktree_designated'],
            $this->history()
        );
    }

    /**
     * Rolls back link, revision and history together and recovers a committed reply through a fresh read
     */
    public function testCheckoutRollbackAndUncertainReply(): void
    {
        [$project, $host] = $this->checkoutFixture();
        $body = $this->checkoutBody($project, $host, 'checkout');
        $collection = '/'.$project.'/checkouts';
        $this->connection->executeStatement(
            "ALTER TABLE checkout_link_history ADD CONSTRAINT fixture_audit_failure CHECK (action <> 'worktree_linked')"
        );
        try {
            $this->assertResponse($this->request('POST', $collection, $body), 500, 'link');
            self::assertSame(
                ['revision' => 1, 'worktrees' => [], 'recent_history' => []],
                $this->assertResponse($this->request('GET', $collection), 200, 'links')['data']
            );
            self::assertSame([], $this->history());
            self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM checkouts'));
        } finally {
            $this->connection->executeStatement(
                'ALTER TABLE checkout_link_history DROP CONSTRAINT fixture_audit_failure'
            );
        }
        $this->checkoutReplyLost = true;
        $this->assertResponse($this->request('POST', $collection, $body), 500, 'link');
        self::assertSame(['checkout_linked', 'worktree_linked'], $this->history());
        $read = $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        self::assertSame(2, $read['revision']);
        self::assertCount(1, $read['worktrees']);
        $this->assertResponse($this->request('POST', $collection, $body), 409, 'link');
    }

    /**
     * Registers a Project and Host with injected continuity, not live supplier qualification
     *
     * @return array{string, HostId, QualifiedCheckoutObservation}
     */
    private function checkoutFixture(): array
    {
        $project = $this->assertResponse($this->request('POST', '', [...$this->input('alpha'),
            'primary_source' => ['type' => 'git_network_v1', 'locator' => 'https://example.test/sample.git']
        ]), 201, 'register')['data']['project_id'];
        $host = HostId::generate();
        $this->container->get(CommandBus::class)->execute(new EnrollInitialHost(
            $host,
            $this->workspace,
            $this->actor->getId()
        ));
        $this->checkoutObserver = $observer = new QualifiedCheckoutObservation();

        return [$project, $host, $observer];
    }

    /**
     * Holds two observed source claims without revealing the other registration or granting automatic authority
     */
    public function testObservedSourcesClaimedByTwoProjectsAreAmbiguous(): void
    {
        [$id, $host, $observer] = $this->checkoutFixture();
        $observer->secondSource = 'https://github.com/other/target.git';
        $other = $this->assertResponse($this->request('POST', '', [
            ...$this->input('other-target'),
            'primary_source' => ['type' => 'git_network_v1', 'locator' => $observer->secondSource]
        ]), 201, 'register')['data']['project_id'];
        $before = $this->counts();
        $response = $this->request('POST', '/'.$id.'/checkout-match', [
            'host_id' => $host->toString(), 'root_locator' => 'root:sample', 'relative_path' => 'checkout'
        ]);
        $match = $this->assertResponse($response, 200, 'match')['data'];
        self::assertSame('multiple_active_source_matches', $match['reason']);
        self::assertSame('confirmation_required', $match['outcome']);
        self::assertNull($match['confirmation']);
        self::assertStringNotContainsString($other, (string) $response->getBody());
        self::assertSame($before, $this->counts());
    }

    /**
     * Explains a move, rejects mismatched consent and keeps the exact identities and designation after confirmation
     */
    public function testMoveRequiresExactRelinkConsent(): void
    {
        [$id, $host, $observer] = $this->checkoutFixture();
        $suffix = '/'.$id;
        $body = $this->checkoutBody($id, $host, 'checkout');
        $this->assertResponse($this->request('POST', $suffix.'/checkouts', $body), 200, 'link');
        $links = $this->assertResponse($this->request('GET', $suffix.'/checkouts'), 200, 'links')['data'];
        $linked = $links['worktrees'][0];
        $this->assertResponse($this->request('PUT', $suffix.'/designated-worktree', [
            'worktree_id' => $linked['worktree_id'], 'expected_revision' => 2
        ]), 200, 'designate');
        $location = array_diff_key($body, ['confirmation' => true, 'confirm' => true]);
        $explain = fn(array $candidate): array => $this->assertResponse(
            $this->request('POST', $suffix.'/checkout-match', $candidate),
            200,
            'match'
        )['data'];
        self::assertSame('existing_link_matches', $explain($location)['reason']);
        self::assertSame('shared_common_directory', $explain([...$location, 'relative_path' => 'sibling'])['reason']);
        self::assertSame('separate_checkout_candidate', $explain([...$location, 'relative_path' => 'clone'])['reason']);
        $observer->primaryPath = 'moved';
        $location['relative_path'] = 'moved';
        $location['worktree_id'] = $linked['worktree_id'];
        $move = $explain($location);
        self::assertSame('moved_link', $move['reason']);
        self::assertSame('checkout', $move['previous_path']);
        self::assertSame('moved', $move['candidate_path']);
        self::assertSame('confirmation_required', $move['outcome']);
        self::assertSame([[
            'worktree_id'        => $linked['worktree_id'],
            'root_locator'       => 'root:sample',
            'relative_path'      => 'moved',
            'availability_after' => 'available',
            'designated'         => true
        ]], $move['relink_impact']);
        self::assertStringNotContainsString('private-', json_encode($move, JSON_THROW_ON_ERROR));
        $confirm = [
            ...$location,
            'confirmation'      => $move['confirmation'],
            'expected_revision' => $move['revision'],
            'confirm'           => true
        ];
        $this->assertResponse($this->request('POST', $suffix.'/checkout-relinks', [
            ...$confirm, 'relative_path' => 'clone'
        ]), 409, 'relink');
        $worker = array_replace($this->workerInput($confirm), [
            'mode' => 'relink', 'project' => $id, 'primary_path' => 'moved'
        ]);
        $statuses = array_column($this->compete([$worker, $worker]), 'status');
        sort($statuses);
        self::assertSame([200, 409], $statuses);
        $this->assertResponse($this->request('POST', $suffix.'/checkout-relinks', $confirm), 409, 'relink');
        $current = $this->assertResponse($this->request('GET', $suffix.'/checkouts'), 200, 'links')['data'];
        $current = $current['worktrees'][0];
        self::assertSame($linked['worktree_id'], $current['worktree_id']);
        self::assertSame($linked['checkout_id'], $current['checkout_id']);
        self::assertSame('available', $current['availability']);
        self::assertTrue($current['designated']);
        self::assertSame('moved', $current['relative_path']);
        self::assertSame(['checkout_linked', 'worktree_linked', 'worktree_designated',
            'checkout_relinked', 'worktree_relinked'], $this->history());
    }

    /**
     * Refuses new links and moves when another Checkout retains the working directory claim
     */
    public function testMoveRefusesRetainedWorktreeLocation(): void
    {
        [$id, $host, $observer] = $this->checkoutFixture();
        $suffix = '/'.$id;
        $collection = $suffix.'/checkouts';
        $body = $this->checkoutBody($id, $host, 'checkout');
        $this->assertResponse($this->request('POST', $collection, $body), 200, 'link');
        $read = fn(): array => $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        $selected = $read()['worktrees'][0];

        $observer->primaryPath = 'other';
        $observer->siblingPath = 'moved';
        $observer->replaceCommon = true;
        $body = $this->checkoutBody($id, $host, 'moved');
        $this->assertResponse($this->request('POST', $collection, $body), 200, 'link');
        $observer->primaryPath = 'moved';
        $observer->siblingPath = 'sibling';
        $observer->replaceCommon = false;

        $before = $read();
        $history = $this->history();
        $events = $this->checkoutEvents;
        $claimant = $before['worktrees'][1];
        self::assertSame('unavailable', $claimant['availability']);
        $location = ['host_id' => $host->toString(), 'root_locator' => 'root:sample', 'relative_path' => 'moved'];
        foreach ([$location, [...$location, 'worktree_id' => $selected['worktree_id']]] as $selection) {
            $response = $this->request('POST', $suffix.'/checkout-match', $selection);
            $match = $this->assertResponse($response, 200, 'match')['data'];
            self::assertSame('refused', $match['outcome']);
            self::assertSame('physical_claim_conflict', $match['reason']);
            self::assertSame('inspect_registration', $match['next_action']);
            foreach (['confirmation', 'checkout_id', 'worktree_id', 'candidate_path'] as $key) {
                self::assertNull($match[$key]);
            }
            self::assertSame([], $match['relink_impact']);
            self::assertSame([], $match['replacement_impact']);
            self::assertStringNotContainsString($claimant['worktree_id'], (string) $response->getBody());
            self::assertStringNotContainsString($claimant['checkout_id'], (string) $response->getBody());
        }
        $response = $this->request('POST', $suffix.'/checkout-preview', $location);
        $preview = $this->assertResponse($response, 200, 'checkout')['data'];
        self::assertSame('physical_claim_conflict', $preview['reason']);
        self::assertNull($preview['confirmation']);
        self::assertStringNotContainsString($claimant['worktree_id'], (string) $response->getBody());
        self::assertStringNotContainsString($claimant['checkout_id'], (string) $response->getBody());
        self::assertSame($before, $read());
        self::assertSame($history, $this->history());
        self::assertSame($events, $this->checkoutEvents);
    }

    /**
     * Requires manual reconfirmation after a remount, even when the path is unchanged
     */
    public function testRemountAndMarkerHold(): void
    {
        [$id, $host, $observer] = $this->checkoutFixture();
        $suffix = '/'.$id;
        $body = $this->checkoutBody($id, $host, 'checkout');
        $this->assertResponse($this->request('POST', $suffix.'/checkouts', $body), 200, 'link');
        $links = $this->assertResponse($this->request('GET', $suffix.'/checkouts'), 200, 'links')['data'];
        $candidate = [
            'host_id'       => $host->toString(),
            'root_locator'  => 'root:sample',
            'relative_path' => 'checkout',
            'worktree_id'   => $links['worktrees'][0]['worktree_id']
        ];
        $observer->activation = 'remounted';
        $held = $this->assertResponse($this->request('GET', $suffix.'/checkouts'), 200, 'links')['data'];
        self::assertSame('unavailable', $held['worktrees'][0]['availability']);
        $proof = $this->assertResponse(
            $this->request('POST', $suffix.'/checkout-match', $candidate),
            200,
            'match'
        )['data'];
        self::assertSame('mount_reconfirmation_required', $proof['reason']);
        $relink = [
            ...$candidate,
            'confirmation'      => $proof['confirmation'],
            'expected_revision' => $proof['revision'],
            'confirm'           => true
        ];
        $observer->hasMarker = true;
        $marker = $this->assertResponse(
            $this->request('POST', $suffix.'/checkout-match', $candidate),
            200,
            'match'
        )['data'];
        self::assertSame('existing_marker_requires_reconciliation', $marker['reason']);
        self::assertNull($marker['confirmation']);
        self::assertNull($marker['checkout_id']);
        $this->assertResponse($this->request('POST', $suffix.'/checkout-relinks', $relink), 409, 'relink');
        $observer->hasMarker = false;
        $this->assertResponse($this->request('POST', $suffix.'/checkout-relinks', $relink), 200, 'relink');
        self::assertContains(CheckoutRelinked::class, $this->checkoutEvents);
        $current = $this->assertResponse($this->request('GET', $suffix.'/checkouts'), 200, 'links')['data'];
        self::assertSame('available', $current['worktrees'][0]['availability']);
        self::assertSame($candidate['worktree_id'], $current['worktrees'][0]['worktree_id']);
    }

    /**
     * Refuses linked Worktree remount when only its own objects match, and retains sibling designation on success
     */
    public function testLinkedWorktreeRemountRequiresCommonContinuity(): void
    {
        [$id, $host, $observer] = $this->checkoutFixture();
        $suffix = '/'.$id;
        $collection = $suffix.'/checkouts';
        foreach (['checkout', 'sibling'] as $path) {
            $body = $this->checkoutBody($id, $host, $path);
            $this->assertResponse($this->request('POST', $collection, $body), 200, 'link');
        }
        $read = fn(): array => $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        [$primary, $sibling] = $read()['worktrees'];
        $this->assertResponse($this->request('PUT', $suffix.'/designated-worktree', [
            'worktree_id' => $primary['worktree_id'], 'expected_revision' => 3
        ]), 200, 'designate');
        $input = [
            'host_id'       => $host->toString(),
            'root_locator'  => 'root:sample',
            'relative_path' => 'sibling',
            'worktree_id'   => $sibling['worktree_id']
        ];
        $explain = fn(): array => $this->assertResponse(
            $this->request('POST', $suffix.'/checkout-match', $input),
            200,
            'match'
        )['data'];
        $observer->activation = 'remounted';
        $observer->replaceCommon = true;
        $refused = $explain();
        self::assertSame('relink_identity_unverified', $refused['reason']);
        self::assertNull($refused['confirmation']);
        $observer->replaceCommon = false;
        $proposal = $explain();
        self::assertSame('mount_reconfirmation_required', $proposal['reason']);
        self::assertSame([], $proposal['replacement_impact']);
        self::assertSame([
            [
                'worktree_id'        => $primary['worktree_id'],
                'root_locator'       => 'root:sample',
                'relative_path'      => 'checkout',
                'availability_after' => 'unavailable',
                'designated'         => true
            ],
            [
                'worktree_id'        => $sibling['worktree_id'],
                'root_locator'       => 'root:sample',
                'relative_path'      => 'sibling',
                'availability_after' => 'available',
                'designated'         => false
            ]
        ], $proposal['relink_impact']);
        $confirm = [
            ...$input,
            'confirmation'      => $proposal['confirmation'],
            'expected_revision' => $proposal['revision'],
            'confirm'           => true
        ];
        $observer->replaceCommon = true;
        $this->assertResponse($this->request('POST', $suffix.'/checkout-relinks', $confirm), 409, 'relink');
        $observer->replaceCommon = false;
        $this->assertResponse($this->request('POST', $suffix.'/checkout-relinks', $confirm), 200, 'relink');
        [$retainedPrimary, $retainedSibling] = $read()['worktrees'];
        self::assertSame($primary['worktree_id'], $retainedPrimary['worktree_id']);
        self::assertTrue($retainedPrimary['designated']);
        self::assertSame('unavailable', $retainedPrimary['availability']);
        self::assertSame($sibling['worktree_id'], $retainedSibling['worktree_id']);
        self::assertSame($primary['checkout_id'], $retainedSibling['checkout_id']);
        self::assertSame('available', $retainedSibling['availability']);
        self::assertFalse($retainedSibling['designated']);
    }

    /**
     * Shows and binds the entire replacement impact when a sibling is designated
     */
    public function testReplacementConsentIncludesDesignatedSibling(): void
    {
        [$id, $host, $observer] = $this->checkoutFixture();
        $suffix = '/'.$id;
        $collection = $suffix.'/checkouts';
        foreach (['checkout', 'sibling'] as $path) {
            $body = $this->checkoutBody($id, $host, $path);
            $this->assertResponse($this->request('POST', $collection, $body), 200, 'link');
        }
        $read = fn(): array => $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        [$primary, $sibling] = $read()['worktrees'];
        $input = [
            'host_id'       => $host->toString(),
            'root_locator'  => 'root:sample',
            'relative_path' => 'checkout',
            'worktree_id'   => $primary['worktree_id']
        ];
        $explain = fn(): array => $this->assertResponse(
            $this->request('POST', $suffix.'/checkout-match', $input),
            200,
            'match'
        )['data'];
        $confirm = fn(array $proposal): ResponseInterface => $this->request('POST', $suffix.'/checkout-relinks', [
            ...$input,
            'confirmation'      => $proposal['confirmation'],
            'expected_revision' => $proposal['revision'],
            'confirm'           => true
        ]);
        $observer->replacePrimary = $observer->replaceCommon = true;
        $beforeDesignation = $explain();
        $observer->replacePrimary = $observer->replaceCommon = false;
        $this->assertResponse($this->request('PUT', $suffix.'/designated-worktree', [
            'worktree_id' => $sibling['worktree_id'], 'expected_revision' => $beforeDesignation['revision']
        ]), 200, 'designate');
        $observer->replacePrimary = $observer->replaceCommon = true;
        $proposal = $explain();
        self::assertSame($primary['checkout_id'], $proposal['checkout_id']);
        self::assertSame([
            [
                'worktree_id'        => $primary['worktree_id'],
                'root_locator'       => 'root:sample',
                'relative_path'      => 'checkout',
                'availability_after' => 'unavailable',
                'designated'         => false
            ],
            [
                'worktree_id'        => $sibling['worktree_id'],
                'root_locator'       => 'root:sample',
                'relative_path'      => 'sibling',
                'availability_after' => 'unavailable',
                'designated'         => true
            ]
        ], $proposal['replacement_impact']);
        $this->assertResponse($confirm($beforeDesignation), 409, 'relink');
        $this->assertResponse($confirm([
            ...$beforeDesignation, 'revision' => $proposal['revision']
        ]), 409, 'relink');
        $this->assertResponse($confirm($proposal), 200, 'relink');
        [$retainedPrimary, $retainedSibling, $replacement] = $read()['worktrees'];
        self::assertSame($sibling['worktree_id'], $retainedSibling['worktree_id']);
        self::assertTrue($retainedSibling['designated']);
        self::assertSame('unavailable', $retainedSibling['availability']);
        self::assertSame('unavailable', $retainedPrimary['availability']);
        self::assertSame('available', $replacement['availability']);
        self::assertFalse($replacement['designated']);

        // The old sibling stays in history but no longer reserves this location.
        $this->checkoutBody($id, $host, 'sibling');
        $observer->primaryPath = 'sibling';
        $observer->siblingPath = 'other';
        $destination = [...$input, 'relative_path' => 'sibling', 'worktree_id' => $replacement['worktree_id']];
        $move = $this->assertResponse(
            $this->request('POST', $suffix.'/checkout-match', $destination),
            200,
            'match'
        )['data'];
        self::assertSame('moved_link', $move['reason']);
        $this->assertResponse($this->request('POST', $suffix.'/checkout-relinks', [
            ...$destination,
            'confirmation'      => $move['confirmation'],
            'expected_revision' => $move['revision'],
            'confirm'           => true
        ]), 200, 'relink');
        [, $historical, $moved] = $read()['worktrees'];
        self::assertSame($retainedSibling, $historical);
        self::assertSame($replacement['worktree_id'], $moved['worktree_id']);
        self::assertSame('sibling', $moved['relative_path']);
    }

    /**
     * Replaces a clone only with explicit consent, preserving old identity and designation through rollback and commit
     */
    public function testConfirmedCloneReplacementRetainsHistory(): void
    {
        [$id, $host, $observer] = $this->checkoutFixture();
        $suffix = '/'.$id;
        $collection = $suffix.'/checkouts';
        $body = $this->checkoutBody($id, $host, 'checkout');
        $this->assertResponse($this->request('POST', $collection, $body), 200, 'link');
        $read = fn(): array => $this->assertResponse($this->request('GET', $collection), 200, 'links')['data'];
        $old = $read()['worktrees'][0];
        $this->assertResponse($this->request('PUT', $suffix.'/designated-worktree', [
            'worktree_id' => $old['worktree_id'], 'expected_revision' => 2
        ]), 200, 'designate');
        $observer->replacePrimary = $observer->replaceCommon = true;
        $candidate = [
            'host_id'       => $host->toString(),
            'root_locator'  => 'root:sample',
            'relative_path' => 'checkout',
            'worktree_id'   => $old['worktree_id']
        ];
        $explain = fn(): array => $this->assertResponse(
            $this->request('POST', $suffix.'/checkout-match', $candidate),
            200,
            'match'
        )['data'];
        $proposal = $explain();
        self::assertSame('replacement_checkout_candidate', $proposal['reason']);
        self::assertSame('confirm_replacement', $proposal['next_action']);
        $confirm = [
            ...$candidate,
            'confirmation'      => $proposal['confirmation'],
            'expected_revision' => $proposal['revision'],
            'confirm'           => true
        ];
        $observer->hasMarker = true;
        self::assertNull($explain()['confirmation']);
        $this->assertResponse($this->request('POST', $suffix.'/checkout-relinks', $confirm), 409, 'relink');
        $observer->hasMarker = false;
        $this->connection->executeStatement(<<<'SQL'
ALTER TABLE checkout_link_history ADD CONSTRAINT fixture_audit_failure CHECK (action <> 'checkout_superseded')
SQL);

        try {
            $this->assertResponse($this->request('POST', $suffix.'/checkout-relinks', $confirm), 500, 'relink');
            self::assertSame(3, $read()['revision']);
            self::assertCount(1, $read()['worktrees']);
            self::assertSame(['checkout_linked', 'worktree_linked', 'worktree_designated'], $this->history());
        } finally {
            $this->connection->executeStatement(
                'ALTER TABLE checkout_link_history DROP CONSTRAINT fixture_audit_failure'
            );
        }
        $this->relinkReplyLost = true;
        $this->assertResponse($this->request('POST', $suffix.'/checkout-relinks', $confirm), 500, 'relink');
        $recovered = $read();
        self::assertSame(4, $recovered['revision']);
        self::assertSame(['worktree_linked', 'checkout_linked', 'checkout_superseded', 'worktree_designated',
            'worktree_linked', 'checkout_linked'], array_column($recovered['recent_history'], 'action'));
        self::assertSame('checkout', $recovered['recent_history'][2]['relative_path']);
        self::assertSame($old['worktree_id'], $recovered['recent_history'][2]['worktree_id']);
        self::assertStringNotContainsString('/private-', json_encode($recovered, JSON_THROW_ON_ERROR));
        self::assertCount(2, $recovered['worktrees']);
        [$retained, $replacement] = $recovered['worktrees'];
        self::assertSame($old['worktree_id'], $retained['worktree_id']);
        self::assertSame($old['checkout_id'], $retained['checkout_id']);
        self::assertSame('unavailable', $retained['availability']);
        self::assertTrue($retained['designated']);
        self::assertTrue($retained['superseded']);
        self::assertFalse($replacement['superseded']);
        self::assertNotSame($retained['worktree_id'], $replacement['worktree_id']);
        self::assertNotSame($retained['checkout_id'], $replacement['checkout_id']);
        self::assertSame('available', $replacement['availability']);
        self::assertFalse($replacement['designated']);
        $this->assertResponse($this->request('POST', $suffix.'/checkout-relinks', $confirm), 409, 'relink');

        // The superseded Checkout retains its common-directory observation, even without a path claim.
        $observer->replacePrimary = $observer->replaceCommon = false;
        $before = $read();
        $events = $this->checkoutEvents;
        $refusal = $this->assertResponse($this->request('POST', $suffix.'/checkout-match', [
            ...$candidate, 'worktree_id' => $replacement['worktree_id']
        ]), 200, 'match')['data'];
        self::assertSame('refused', $refusal['outcome']);
        self::assertSame('physical_claim_conflict', $refusal['reason']);
        self::assertSame('inspect_registration', $refusal['next_action']);
        foreach (['confirmation', 'checkout_id', 'worktree_id'] as $field) {
            self::assertNull($refusal[$field]);
        }
        self::assertSame([], $refusal['replacement_impact']);
        self::assertSame([], $refusal['relink_impact']);
        self::assertSame($before, $read());
        self::assertSame($events, $this->checkoutEvents);
    }

    /**
     * Preserves retained links and exact source claims through lifecycle conflicts and a current-state recovery read
     */
    public function testArchiveRestoreAndSourceChanges(): void
    {
        [$id, $host] = $this->checkoutFixture();
        $suffix = '/'.$id;
        $body = $this->checkoutBody($id, $host, 'checkout');
        $this->assertResponse($this->request('POST', $suffix.'/checkouts', $body), 200, 'link');
        $links = $this->assertResponse($this->request('GET', $suffix.'/checkouts'), 200, 'links')['data'];
        $link = $links['worktrees'][0];
        $this->assertResponse($this->request('PUT', $suffix.'/designated-worktree', [
            'worktree_id' => $link['worktree_id'], 'expected_revision' => 2
        ]), 200, 'designate');
        $this->assertResponse($this->request('POST', $suffix.'/archives', ['expected_revision' => 1]), 200, 'archive');
        $project = $this->assertResponse($this->request('GET', $suffix), 200, 'get')['data'];
        self::assertSame('archived', $project['lifecycle']);
        self::assertSame(['slug' => false, 'source' => false], $project['restore_conflicts']);
        $retained = $this->assertResponse($this->request('GET', $suffix.'/checkouts'), 200, 'links')['data'];
        $retained = $retained['worktrees'][0];
        self::assertSame($link['worktree_id'], $retained['worktree_id']);
        self::assertSame('unavailable', $retained['availability']);
        self::assertTrue($retained['designated']);
        $this->assertResponse($this->request('POST', $suffix.'/checkouts', $body), 409, 'link');
        $this->assertResponse($this->request('PUT', $suffix.'/designated-worktree', [
            'worktree_id' => $link['worktree_id'], 'expected_revision' => 3
        ]), 409, 'designate');
        $original = ['type' => 'git_network_v1', 'locator' => 'https://example.test/sample.git'];
        $other = $this->assertResponse($this->request('POST', '', [
            ...$this->input('source-contender'), 'primary_source' => $original
        ]), 201, 'register')['data']['project_id'];
        $preview = $this->assertResponse($this->request('GET', $suffix), 200, 'get')['data'];
        self::assertSame(['slug' => false, 'source' => true], $preview['restore_conflicts']);
        self::assertStringNotContainsString($other, json_encode($preview, JSON_THROW_ON_ERROR));
        $restore = ['expected_revision' => 2, 'expected_source_revision' => 1];
        $this->assertResponse($this->request('POST', $suffix.'/restores', $restore), 409, 'restore');
        $conflict = $this->assertResponse($this->request('POST', $suffix.'/source-preview', [
            'primary_source' => $original
        ]), 200, 'source-preview')['data'];
        self::assertTrue($conflict['source_claimed']);
        self::assertSame('archived', $conflict['lifecycle']);
        self::assertStringNotContainsString($other, json_encode($conflict, JSON_THROW_ON_ERROR));
        $proposed = [
            'primary_source'  => ['type' => 'git_network_v1', 'locator' => 'https://example.test/fork.git'],
            'upstream_source' => $original
        ];
        $clear = $this->assertResponse(
            $this->request('POST', $suffix.'/source-preview', $proposed),
            200,
            'source-preview'
        );
        self::assertFalse($clear['data']['source_claimed']);
        self::assertSame('sample.git', $clear['data']['sources']['upstream']['path']);
        self::assertSame(1, $clear['data']['source_revision']);
        self::assertSame(2, $clear['data']['lifecycle_revision']);
        $this->time = $this->time->modify('+1 second');
        $this->assertResponse($this->request('PUT', $suffix.'/source', [
            'expected_revision'           => 1,
            'expected_lifecycle_revision' => 2,
            'reason'                      => 'upstream_changed',
            'primary_source'              => ['type' => 'git_network_v1', 'locator' => 'https://example.test/fork.git'],
            'upstream_source'             => $original
        ]), 200, 'source');
        $this->assertResponse($this->request('POST', $suffix.'/restores', $restore), 409, 'restore');
        $this->time = $this->time->modify('+1 second');
        $this->assertResponse($this->request('POST', $suffix.'/restores', [
            ...$restore, 'expected_source_revision' => 2
        ]), 200, 'restore');
        $details = $this->assertResponse($this->request('GET', $suffix), 200, 'get')['data'];
        self::assertSame('active', $details['lifecycle']);
        self::assertNull($details['restore_conflicts']);
        self::assertSame('fork.git', $details['primary_source']['path']);
        self::assertSame('sample.git', $details['upstream_source']['path']);
        self::assertSame(3, $details['lifecycle_revision']);
        self::assertSame(2, $details['source_revision']);
        $activeSource = $this->connection->fetchOne(
            'SELECT project_id FROM project_sources WHERE active AND source_key LIKE ?',
            ['%sample.git%']
        );
        self::assertSame($other, $activeSource);
        $change = $this->connection->fetchOne(
            'SELECT project_change FROM workspace_audit WHERE action = ?',
            ['project_source_changed']
        );
        self::assertIsString($change);
        $audit = json_decode($change, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('upstream_changed', $audit['reason']);
        self::assertSame('sample.git', $audit['before']['primary']['path']);
        self::assertSame('fork.git', $audit['after']['primary']['path']);
        $ours = $this->assertResponse(
            $this->request('POST', $suffix.'/source-preview', $proposed),
            200,
            'source-preview'
        );
        self::assertFalse($ours['data']['source_claimed']);
        $firstPage = $this->assertResponse($this->request('GET', $suffix.'/history?limit=2'), 200, 'history')['data'];
        self::assertTrue($firstPage['has_more']);
        self::assertSame(['restored', 'source_changed'], array_column($firstPage['items'], 'kind'));
        $publicChange = $firstPage['items'][1];
        self::assertSame($this->actor->getId()->toString(), $publicChange['actor_id']);
        self::assertSame([1, 2], [$publicChange['before_revision'], $publicChange['after_revision']]);
        self::assertSame('upstream_changed', $publicChange['reason']);
        self::assertSame('sample.git', $publicChange['before']['primary']['path']);
        self::assertSame('fork.git', $publicChange['after']['primary']['path']);
        $lastPage = $this->assertResponse($this->request('GET', $suffix.'/history?offset=2'), 200, 'history')['data'];
        self::assertFalse($lastPage['has_more']);
        self::assertSame(['archived'], array_column($lastPage['items'], 'kind'));
        self::assertSame('active', $lastPage['items'][0]['before']);
        self::assertSame('archived', $lastPage['items'][0]['after']);
        self::assertNull($lastPage['items'][0]['reason']);
        $unrelated = $this->assertResponse($this->request('GET', '/'.$other.'/history'), 200, 'history')['data'];
        self::assertSame([], $unrelated['items']);
    }

    /**
     * Distinguishes audit rollback from a committed transition with an uncertain response
     *
     * @phpstan-param class-string $event
     */
    #[DataProvider('projectTransitionFailures')]
    public function testProjectTransitionRollbackAndUncertainReply(string $operation, string $event, string $kind): void
    {
        $id = $this->assertResponse($this->request('POST', '', $this->input('transition')), 201, 'register');
        $suffix = '/'.$id['data']['project_id'];
        if ($operation === 'restore') {
            $archive = $this->request('POST', $suffix.'/archives', ['expected_revision' => 1]);
            $this->assertResponse($archive, 200, 'archive');
        }
        [$method, $path, $body] = match ($operation) {
            'source'  => ['PUT', '/source', [
                'expected_revision'           => 1,
                'expected_lifecycle_revision' => 1,
                'reason'                      => 'locator_changed',
                'primary_source'              => [
                    'type' => 'git_network_v1', 'locator' => 'https://github.com/team/new'
                ]
            ]],
            'archive' => ['POST', '/archives', ['expected_revision' => 1]],
            default   => ['POST', '/restores', ['expected_revision' => 2, 'expected_source_revision' => 1]]
        };
        $before = $this->assertResponse($this->request('GET', $suffix), 200, 'get')['data'];
        $history = $this->assertResponse($this->request('GET', $suffix.'/history'), 200, 'history')['data']['items'];
        $constraint = "CHECK (action <> 'project_".$kind."')";
        $this->connection->executeStatement(
            'ALTER TABLE workspace_audit ADD CONSTRAINT fixture_project_audit_failure '.$constraint
        );
        try {
            $this->assertResponse($this->request($method, $suffix.$path, $body), 500, $operation);
            self::assertSame($before, $this->assertResponse($this->request('GET', $suffix), 200, 'get')['data']);
            $retained = $this->assertResponse($this->request('GET', $suffix.'/history'), 200, 'history')['data'];
            self::assertSame($history, $retained['items']);
        } finally {
            $this->connection->executeStatement(
                'ALTER TABLE workspace_audit DROP CONSTRAINT fixture_project_audit_failure'
            );
        }
        $this->time = $this->time->modify('+1 second');
        $this->projectReplyLost = $event;
        $this->assertResponse($this->request($method, $suffix.$path, $body), 500, $operation);
        $current = $this->assertResponse($this->request('GET', $suffix), 200, 'get')['data'];
        $revised = $operation === 'source' ? 'source_revision' : 'lifecycle_revision';
        self::assertSame($before[$revised] + 1, $current[$revised]);
        $page = $this->assertResponse($this->request('GET', $suffix.'/history'), 200, 'history')['data'];
        self::assertSame($kind, $page['items'][0]['kind']);
        self::assertSame($history, array_slice($page['items'], 1));
        $this->assertResponse($this->request($method, $suffix.$path, $body), 409, $operation);
    }

    /**
     * Supplies each write whose audit must commit before success-event delivery
     *
     * @return iterable<array{string, class-string, string}>
     */
    public static function projectTransitionFailures(): iterable
    {
        yield ['source', ProjectSourceChanged::class, 'source_changed'];
        yield ['archive', ProjectArchived::class, 'archived'];
        yield ['restore', ProjectRestored::class, 'restored'];
    }

    /**
     * Allows one source claimant and one restore winner through two independently admitted connections
     */
    public function testCompetingSourceChangesAndRestores(): void
    {
        $projects = [];
        foreach (['candidate-a', 'candidate-b'] as $slug) {
            $projects[] = $this->assertResponse(
                $this->request('POST', '', $this->input($slug)),
                201,
                'register'
            )['data']['project_id'];
        }
        $change = $this->workerInput([
            'expected_revision'           => 1,
            'expected_lifecycle_revision' => 1,
            'reason'                      => 'locator_changed',
            'primary_source'              => ['type' => 'git_network_v1', 'locator' => 'https://example.test/only.git']
        ]);
        $competingChanges = array_map(
            static fn(string $project): array => array_replace($change, ['mode' => 'source', 'project' => $project]),
            $projects
        );
        $results = $this->compete($competingChanges);
        $statuses = array_column($results, 'status');
        sort($statuses);
        self::assertSame([200, 409], $statuses);
        $winner = $projects[$results[0]['status'] === 200 ? 0 : 1];
        $archived = $this->request('POST', '/'.$winner.'/archives', ['expected_revision' => 1]);
        $this->assertResponse($archived, 200, 'archive');
        $restore = $this->workerInput(['expected_revision' => 2, 'expected_source_revision' => 2]);
        $restore['mode'] = 'restore';
        $restore['project'] = $winner;
        $statuses = array_column($this->compete([$restore, $restore]), 'status');
        sort($statuses);
        self::assertSame([200, 409], $statuses);
        $current = $this->assertResponse($this->request('GET', '/'.$winner), 200, 'get')['data'];
        self::assertSame(3, $current['lifecycle_revision']);
        self::assertSame('only.git', $current['primary_source']['path']);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM project_sources WHERE active'));
    }

    /**
     * Refuses each operation independently before an empty request can reach its input boundary
     */
    #[DataProvider('reconciliationPermissions')]
    public function testReconciliationPermissionIsIndependent(
        string $permission,
        string $method,
        string $path,
        string $operation
    ): void {
        $this->revokeOperation($permission, custom: $permission === 'READ_PROJECTS');
        $request = $this->request($method, '/'.ProjectId::generate().'/'.$path, $method === 'GET' ? null : []);
        $this->assertResponse($request, 403, $operation);
    }

    /**
     * Supplies the separate server-side operation grants
     *
     * @return iterable<array{string, string, string, string}>
     */
    public static function reconciliationPermissions(): iterable
    {
        yield ['ARCHIVE_PROJECTS', 'POST', 'archives', 'archive'];
        yield ['RESTORE_PROJECTS', 'POST', 'restores', 'restore'];
        yield ['CHANGE_PROJECT_SOURCE', 'PUT', 'source', 'source'];
        yield ['CHANGE_PROJECT_SOURCE', 'POST', 'source-preview', 'source-preview'];
        yield ['READ_PROJECTS', 'GET', 'history', 'history'];
        yield ['EXPLAIN_CHECKOUT_MATCH', 'POST', 'checkout-match', 'match'];
        yield ['RELINK_PROJECT_CHECKOUTS', 'POST', 'checkout-relinks', 'relink'];
    }

    /**
     * Obtains fresh consent for the exact selected location
     *
     * @return array{host_id: string, root_locator: string, relative_path: string, confirmation: string, confirm: bool}
     */
    private function checkoutBody(string $project, HostId $host, string $path, string $root = 'root:sample'): array
    {
        $location = ['host_id' => $host->toString(), 'root_locator' => $root, 'relative_path' => $path];
        $response = $this->request('POST', '/'.$project.'/checkout-preview', $location);
        $proposal = $this->assertResponse($response, 200, 'checkout')['data'];
        self::assertIsString($proposal['confirmation']);

        return [...$location, 'confirmation' => $proposal['confirmation'], 'confirm' => true];
    }

    /**
     * Reads retained link history from the independent test connection
     *
     * @return list<string>
     */
    private function history(): array
    {
        return $this->connection->fetchFirstColumn('SELECT action FROM checkout_link_history ORDER BY revision_id');
    }

    /**
     * Refuses absent authentication, revoked sessions and unknown Workspace scope before effects
     */
    public function testAuthenticationAndWorkspaceRefusals(): void
    {
        $before = $this->counts();
        $this->assertResponse($this->request('POST', '', $this->input('anonymous'), null, false), 401, 'register');
        $this->assertResponse($this->request('GET', '', null, WorkspaceId::generate()), 403, 'list');
        $this->assertResponse(
            $this->request('POST', '', $this->input('wrong-scope'), WorkspaceId::generate()),
            403,
            'register'
        );
        $refreshSessionRepository = $this->container->get(RefreshSessionRepository::class);
        self::assertTrue($this->container->get(TransactionalUnitOfWork::class)->commitTransactional(
            fn(): bool => $refreshSessionRepository->replace($this->session, $this->session->revoke())
        ));
        $this->assertResponse($this->request('GET'), 401, 'list');
        self::assertSame($before, $this->counts());
    }

    /**
     * Keeps Workspace access independent of operation permission and never implicitly bootstraps
     */
    public function testWorkspaceMembershipAndBootstrapAbsence(): void
    {
        $userRepository = $this->container->get(UserRepository::class);
        $expected = $userRepository->getById($this->actor->getId());
        self::assertInstanceOf(User::class, $expected);
        $replacement = clone $expected;
        $replacement->removeRole(RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID), $this->time);
        self::assertTrue($this->container->get(TransactionalUnitOfWork::class)->commitTransactional(
            fn(): bool => $userRepository->replaceRoleAssignments($expected, $replacement)
        ));
        $this->assertResponse($this->request('POST', '', $this->input('denied')), 403, 'register');
        $this->assertResponse($this->request('GET'), 403, 'list');
        $this->connection->executeStatement('TRUNCATE workspaces CASCADE');
        $this->assertResponse($this->request('GET'), 403, 'list');
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM workspaces'));
    }

    /**
     * Translates only named final constraints and rolls back a losing partial source set
     */
    #[DataProvider('constraintKinds')]
    public function testFinalConstraintTranslation(string $kind): void
    {
        $input = $this->input('owned');
        $input['primary_source'] = ['type' => 'git_network_v1', 'locator' => 'https://example.test/owned'];
        $id = $this->assertResponse($this->request('POST', '', $input), 201, 'register')['data']['project_id'];
        $before = $this->counts();
        $project = Project::register(
            $kind === 'unknown' ? ProjectId::fromString($id) : ProjectId::generate(),
            $this->workspace,
            new ProjectMetadata('Contender', $kind === 'slug' ? 'owned' : 'contender'),
            new ProjectSources($kind === 'source' ? SourceDescriptor::fromInput($input['primary_source']) : null),
            $this->actor->getId(),
            $this->time
        );
        try {
            $this->container->get(TransactionalUnitOfWork::class)->commitTransactional(
                fn() => $this->container->get(ProjectRepository::class)->add($project)
            );
            self::fail('Final constraint accepted');
        } catch (ProjectConflict $failure) {
            self::assertSame($kind, $failure->getReason());
        } catch (UniqueConstraintViolationException) {
            self::assertSame('unknown', $kind);
        }
        self::assertSame($before, $this->counts());
    }

    /**
     * Supplies recognized business conflicts and an unclassified identity collision
     *
     * @return iterable<array{string}>
     */
    public static function constraintKinds(): iterable
    {
        yield ['slug'];
        yield ['source'];
        yield ['unknown'];
    }

    /**
     * Chooses one winner under real simultaneous HTTP slug/source claims
     */
    #[DataProvider('raceKinds')]
    public function testCompetingHttpClaims(string $kind): void
    {
        $first = $this->input('race-one');
        $second = $this->input($kind === 'slug' ? 'race-one' : 'race-two');
        if ($kind === 'source') {
            $first['primary_source'] = ['type' => 'git_network_v1', 'locator' => 'https://github.com/team/race.git'];
            $second['primary_source'] = ['type' => 'github_repository_v1', 'locator' => 'git@github.com:TEAM/RACE'];
        }
        $results = $this->compete([$this->workerInput($first), $this->workerInput($second)]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        self::assertSame([201, 409], $statuses);
        self::assertSame([1, 1, $kind === 'source' ? 1 : 0, 2, 0], $this->counts());
        $winner = $results[0]['status'] === 201 ? $results[0] : $results[1];
        $loser = $results[0]['status'] === 409 ? $results[0] : $results[1];
        self::assertStringNotContainsString(
            $winner['body']['data']['project_id'],
            json_encode($loser['body'], JSON_THROW_ON_ERROR)
        );
    }

    /**
     * Supplies authoritative concurrent claim types
     *
     * @return iterable<array{string}>
     */
    public static function raceKinds(): iterable
    {
        yield ['slug'];
        yield ['source'];
    }

    /**
     * Allows an admitted request to finish after completed revocation and refuses the next request
     */
    public function testAdmissionTimeRevocationPolicy(): void
    {
        $worker = $this->startWorker([...$this->workerInput($this->input('admitted')), 'barrier' => 'admitted']);
        try {
            self::assertSame('admitted', trim((string) fgets($worker['pipes'][1])));
            // The revocation commits while the request is paused before its command transaction.
            $this->revokeOperation('REGISTER_PROJECTS');
            $this->releaseWorker($worker);
            self::assertSame(201, $this->finishWorker($worker)['status']);
            $this->assertResponse($this->request('POST', '', $this->input('next')), 403, 'register');
            self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM projects'));
        } finally {
            $this->cleanWorker($worker);
        }
    }

    /**
     * Preserves explicit bootstrap current-state inspection and atomic audit
     */
    public function testExplicitBootstrapCurrentStateAndAuditRollback(): void
    {
        $console = new CommandTester($this->container->get(BootstrapWorkspaceCommand::class));
        $intent = [
            '--internal' => true, '--confirm-bootstrap' => true, '--operator' => $this->actor->getId()->toString()
        ];
        self::assertSame(0, $console->execute($intent));
        self::assertSame($this->workspace->toString(), json_decode($console->getDisplay(), true)['workspace_id']);
        self::assertSame([1, 0, 0, 1, 0], $this->counts());
        $this->connection->executeStatement('TRUNCATE workspaces CASCADE');
        $this->connection->executeStatement(<<<'SQL'
ALTER TABLE workspace_audit ADD CONSTRAINT project_fixture_abort CHECK (action <> 'workspace_bootstrapped') NOT VALID
SQL);
        $this->freshApplication();
        self::assertNull($this->container->get(QueryBus::class)->fetch(new FindInitialWorkspace()));
        $console = new CommandTester($this->container->get(BootstrapWorkspaceCommand::class));
        self::assertSame(1, $console->execute($intent));
        self::assertSame([0, 0, 0, 0, 0], $this->counts());
    }

    /**
     * Keeps reference generation non-reserving with independent bounded atomic admission
     */
    public function testConcurrentReferencesAndRollover(): void
    {
        $before = $this->counts();
        $inputs = array_fill(0, 12, [...$this->workerInput([]), 'mode' => 'reference']);
        $results = $this->compete($inputs);
        $statuses = array_column($results, 'status');
        sort($statuses);
        self::assertSame([...array_fill(0, 10, 200), 429, 429], $statuses);
        self::assertSame($before, $this->counts());
        foreach ($results as $result) {
            if ($result['status'] === 200) {
                self::assertFalse($result['body']['data']['reserved']);
                self::assertSame(
                    $result['body']['data']['reference'],
                    ProjectId::fromString($result['body']['data']['reference'])->toString()
                );
            } else {
                self::assertSame('60', $result['retry_after']);
            }
        }
        $this->time = $this->time->modify('+59 seconds');
        $this->assertResponse($this->request('POST', '/references'), 429, 'reference');
        $this->time = $this->time->modify('+1 second');
        $this->assertResponse($this->request('POST', '/references'), 200, 'reference');
        $this->assertResponse($this->request('POST', '/references', ['actor' => 'secret-marker']), 400, 'reference');
        $this->revokeOperation('GENERATE_REFERENCE_IDS');
        $this->assertResponse($this->request('POST', '/references'), 403, 'reference');
    }

    /**
     * Bounds reference bucket capacity while retaining an existing actor's remaining budget
     */
    public function testReferenceBucketCapacity(): void
    {
        $window = $this->time->getTimestamp();
        for ($batch = 0; $batch < 10; ++$batch) {
            $ids = [];
            for ($index = 0; $index < 1000; ++$index) {
                $ids[] = UserId::generate()->toString();
            }
            $sql = 'INSERT INTO reference_generation_limits (actor_id, window_start, attempts) VALUES ';
            $values = implode(',', array_fill(0, 1000, '(?, '.$window.', 1)'));
            $this->connection->executeStatement($sql.$values, $ids);
        }
        $this->assertResponse($this->request('POST', '/references'), 429, 'reference');
        self::assertSame(10000, (int) $this->connection->fetchOne('SELECT count(*) FROM reference_generation_limits'));
        $this->connection->delete('reference_generation_limits', ['actor_id' => $ids[0]]);
        $this->assertResponse($this->request('POST', '/references'), 200, 'reference');
        $this->assertResponse($this->request('POST', '/references'), 200, 'reference');
        self::assertSame(10000, (int) $this->connection->fetchOne(
            'SELECT count(*) FROM reference_generation_limits WHERE window_start = ?',
            [$window]
        ));
    }

    /**
     * Preserves one initial Workspace winner under competing trusted commands and Console entries
     */
    public function testConcurrentBootstrapEntries(): void
    {
        foreach (['bootstrap', 'bootstrap_console'] as $mode) {
            $this->connection->executeStatement('TRUNCATE workspaces CASCADE');
            $results = $this->compete(array_fill(0, 2, [...$this->workerInput([]), 'mode' => $mode]));
            $statuses = array_column($results, 'status');
            sort($statuses);
            self::assertSame(['bootstrapped', 'conflict'], $statuses);
            self::assertSame([1, 0, 0, 1, 0], $this->counts());
        }
    }

    /**
     * Creates and inspects Wayfinder records through independent Project-scoped operations
     */
    public function testWayfinderCreationHistoryAndAdmission(): void
    {
        $project = $this->assertResponse($this->request('POST', '', $this->input('wayfinder')), 201, 'register');
        $path = '/'.$project['data']['project_id'].'/wayfinder';
        $mapInput = ['slug' => 'Decision', 'destination' => 'Resolve a question', 'done_condition' => 'One result'];
        $this->assertResponse($this->request('GET', $path.'/maps', authenticated: false), 401, 'wayfinder-list');
        $correlation = str_repeat('a', 32);
        $response = $this->request('POST', $path.'/maps', $mapInput, correlation: $correlation);
        self::assertSame($correlation, $response->getHeaderLine('X-Correlation-ID'));
        $created = $this->assertResponse($response, 201, 'wayfinder-create-map');
        self::assertSame(['id'], array_keys($created['data']));
        $mapId = $created['data']['id'];
        $mapPath = $path.'/maps/'.$mapId;
        $this->assertResponse($this->request('POST', $path.'/maps', $mapInput), 409, 'wayfinder-create-map');
        $ticketInput = ['question' => 'Synthetic question marker', 'boundary' => 'This Project'];
        $this->assertResponse(
            $this->request('POST', $mapPath.'/tickets', $ticketInput + ['reference' => 'WF-099']),
            400,
            'wayfinder-create-ticket'
        );
        $response = $this->request('POST', $mapPath.'/tickets', $ticketInput, correlation: 'synthetic-invalid');
        $ticketCorrelation = $response->getHeaderLine('X-Correlation-ID');
        $created = $this->assertResponse($response, 201, 'wayfinder-create-ticket');
        self::assertSame(['id'], array_keys($created['data']));
        $ticketId = $created['data']['id'];
        $page = $this->assertResponse($this->request('GET', $path.'/maps'), 200, 'wayfinder-list')['data'];
        self::assertSame([['id' => $mapId, 'slug' => 'decision', 'version' => 1]], $page['records']);
        $map = $this->assertResponse($this->request('GET', $mapPath), 200, 'wayfinder-map')['data'];
        self::assertSame([['id' => $ticketId, 'reference' => 'WF-001', 'version' => 1]], $map['tickets']['records']);
        self::assertSame($correlation, $map['history'][0]['request_correlation_id']);
        self::assertNull($map['history'][0]['correlation_id']);
        self::assertSame($this->actor->getId()->toString(), $map['history'][0]['actor_id']);
        $detail = $this->assertResponse(
            $this->request('GET', $path.'/tickets/'.$ticketId),
            200,
            'wayfinder-ticket'
        )['data'];
        self::assertSame($ticketInput['question'], $detail['question']);
        self::assertSame($mapId, $detail['map_id']);
        $history = $detail['history'][0];
        self::assertSame('planning.wayfinder_ticket_created', $history['name']);
        self::assertSame($ticketCorrelation, $history['request_correlation_id']);
        self::assertNull($history['correlation_id']);
        self::assertSame($this->actor->getId()->toString(), $history['actor_id']);
        foreach (['content_key', 'content_digest', 'payload', $ticketInput['question']] as $hidden) {
            self::assertStringNotContainsString($hidden, json_encode($history, JSON_THROW_ON_ERROR));
        }
        $this->assertResponse(
            $this->request('GET', '/'.ProjectId::generate().'/wayfinder/maps'),
            404,
            'wayfinder-list'
        );
        $this->assertResponse(
            $this->request('POST', '/'.$project['data']['project_id'].'/archives', ['expected_revision' => 1]),
            200,
            'archive'
        );
        $this->assertResponse($this->request('GET', $mapPath), 404, 'wayfinder-map');
        $this->assertResponse(
            $this->request('POST', $mapPath.'/tickets', $ticketInput),
            404,
            'wayfinder-create-ticket'
        );
        $this->revokeOperation('READ_WAYFINDER', custom: false);
        $this->assertResponse($this->request('GET', $mapPath), 403, 'wayfinder-map');
    }

    /**
     * Previews authorized creation without claiming a slug, identity or reference
     */
    public function testWayfinderCreationPreviews(): void
    {
        $project = $this->assertResponse(
            $this->request('POST', '', $this->input('wayfinder-preview')),
            201,
            'register'
        );
        $path = '/'.$project['data']['project_id'].'/wayfinder/maps';
        $mapInput = ['slug' => 'Decision', 'destination' => 'Resolve a question', 'done_condition' => 'One result'];
        $ticketInput = ['question' => 'Clarify the scope', 'boundary' => 'This Project'];
        $tables = [
            'wayfinder_maps', 'wayfinder_tickets', 'wayfinder_ticket_counters', 'event_store_events',
            'wayfinder_payloads', 'wayfinder_creation_audit'
        ];
        $counts = fn(): array => array_map(
            fn(string $table): string => (string) $this->connection->fetchOne('SELECT count(*) FROM '.$table),
            $tables
        );
        $before = $counts();
        $this->assertResponse(
            $this->request('POST', $path.'/creation-preview', $mapInput, authenticated: false),
            401,
            'wayfinder-preview-map'
        );
        $this->assertResponse(
            $this->request('POST', $path.'/creation-preview', ['destination' => ' '] + $mapInput),
            422,
            'wayfinder-preview-map'
        );
        $preview = $this->assertResponse(
            $this->request('POST', $path.'/creation-preview', $mapInput),
            200,
            'wayfinder-preview-map'
        );
        self::assertSame(['eligible' => true], $preview['data']);
        self::assertSame($before, $counts());
        $map = $this->assertResponse($this->request('POST', $path, $mapInput), 201, 'wayfinder-create-map')['data'];
        $mapPath = $path.'/'.$map['id'];
        $ticketPath = $mapPath.'/tickets';
        $before = $counts();
        $preview = $this->assertResponse(
            $this->request('POST', $path.'/creation-preview', ['slug' => 'decision'] + $mapInput),
            200,
            'wayfinder-preview-map'
        );
        self::assertSame(['eligible' => false], $preview['data']);
        $other = $this->assertResponse($this->request('POST', '', $this->input('other-preview')), 201, 'register');
        $otherPath = '/'.$other['data']['project_id'].'/wayfinder/maps';
        $this->assertResponse(
            $this->request('POST', $otherPath.'/'.$map['id'].'/tickets/creation-preview', $ticketInput),
            404,
            'wayfinder-preview-ticket'
        );
        $this->assertResponse(
            $this->request('POST', $path.'/'.WayfinderMapId::generate().'/tickets/creation-preview', $ticketInput),
            404,
            'wayfinder-preview-ticket'
        );
        $this->assertResponse(
            $this->request('POST', $ticketPath.'/creation-preview', ['boundary' => ' '] + $ticketInput),
            422,
            'wayfinder-preview-ticket'
        );
        $preview = $this->assertResponse(
            $this->request('POST', $ticketPath.'/creation-preview', $ticketInput),
            200,
            'wayfinder-preview-ticket'
        );
        self::assertSame(['eligible' => true], $preview['data']);
        self::assertSame($before, $counts());
        $this->assertResponse($this->request('POST', $ticketPath, $ticketInput), 201, 'wayfinder-create-ticket');
        $map = $this->assertResponse($this->request('GET', $mapPath), 200, 'wayfinder-map')['data'];
        self::assertSame('WF-001', $map['tickets']['records'][0]['reference']);
        $this->connection->executeStatement('UPDATE wayfinder_ticket_counters SET allocated = 9223372036854775807');
        $preview = $this->assertResponse(
            $this->request('POST', $ticketPath.'/creation-preview', $ticketInput),
            200,
            'wayfinder-preview-ticket'
        );
        self::assertSame(['eligible' => false], $preview['data']);
        $this->connection->executeStatement('UPDATE wayfinder_maps SET active = false WHERE id = ?', [
            $map['map']['id']
        ]);
        $this->assertResponse(
            $this->request('POST', $ticketPath.'/creation-preview', $ticketInput),
            404,
            'wayfinder-preview-ticket'
        );
        $this->assertResponse(
            $this->request('POST', '/'.$project['data']['project_id'].'/archives', ['expected_revision' => 1]),
            200,
            'archive'
        );
        $this->assertResponse(
            $this->request('POST', $path.'/creation-preview', $mapInput),
            404,
            'wayfinder-preview-map'
        );
        $this->revokeOperation('CREATE_WAYFINDER_TICKETS', custom: false);
        $this->assertResponse(
            $this->request('POST', $ticketPath.'/creation-preview', $ticketInput),
            403,
            'wayfinder-preview-ticket'
        );
    }

    /**
     * Pages both Wayfinder lists and sorts before choosing the page
     */
    public function testWayfinderHierarchyPages(): void
    {
        $project = $this->assertResponse($this->request('POST', '', $this->input('wayfinder-page')), 201, 'register');
        $path = '/'.$project['data']['project_id'].'/wayfinder/maps';
        $map = $this->assertResponse($this->request('POST', $path, [
            'slug' => 'page', 'destination' => 'A list', 'done_condition' => 'Complete traversal'
        ]), 201, 'wayfinder-create-map')['data'];
        $this->assertResponse($this->request('POST', $path, [
            'slug' => 'another', 'destination' => 'Another list', 'done_condition' => 'Complete traversal'
        ]), 201, 'wayfinder-create-map');
        $detailPath = $path.'/'.$map['id'];
        for ($index = 0; $index < 2; ++$index) {
            $this->assertResponse($this->request('POST', $detailPath.'/tickets', [
                'question' => 'Which option?', 'boundary' => 'This map'
            ]), 201, 'wayfinder-create-ticket');
        }
        foreach (
            [[$path, 'wayfinder-list', null, 'Slug', 'slug', ['another', 'page']], [
            $detailPath, 'wayfinder-map', 'tickets', 'Reference', 'reference', ['WF-001', 'WF-002']
            ]] as [$url, $operation, $nested, $sort, $field, $values]
        ) {
            foreach ([1, 2, 3, 1001] as $number) {
                $body = $this->assertResponse(
                    $this->request('GET', $url.'?page='.$number.'&per_page=1&sort='.$sort.'&order=desc'),
                    200,
                    $operation
                )['data'];
                $page = $nested === null ? $body : $body[$nested];
                self::assertSame($number, $page['page']);
                self::assertSame(1, $page['per_page']);
                self::assertSame(2, $page['total_pages']);
                self::assertSame(2, $page['total_records']);
                self::assertSame($number <= 2 ? [$values[2 - $number]] : [], array_column($page['records'], $field));
            }
            $body = $this->assertResponse($this->request('GET', $url), 200, $operation)['data'];
            $page = $nested === null ? $body : $body[$nested];
            self::assertSame($values, array_column($page['records'], $field));
            $ids = array_column($page['records'], 'id');
            rsort($ids, SORT_STRING);
            $body = $this->assertResponse(
                $this->request('GET', $url.'?sort=ID&order=desc&per_page=100'),
                200,
                $operation
            )['data'];
            $page = $nested === null ? $body : $body[$nested];
            self::assertSame($ids, array_column($page['records'], 'id'));
            foreach (
                ['offset=1', 'page=0', 'per_page=101', 'sort=Unknown', 'order=down',
                'page='.PHP_INT_MAX.'&per_page=100'] as $invalid
            ) {
                self::assertContains($this->request('GET', $url.'?'.$invalid)->getStatusCode(), [400, 422]);
            }
        }
    }

    /**
     * Serializes independent competing slug, identity and reference claims without orphan effects
     */
    public function testWayfinderCompetingCreates(): void
    {
        $project = $this->assertResponse($this->request('POST', '', $this->input('wayfinder-race')), 201, 'register');
        $scope = [
            'workspace_id' => $this->workspace->toString(),
            'project_id'   => $project['data']['project_id'],
            'actor_kind'   => 'user',
            'actor_id'     => $this->actor->getId()->toString()
        ];
        $map = $scope + ['slug' => 'competing-map', 'destination' => 'A decision', 'done_condition' => 'One result'];
        $first = WayfinderMapId::generate()->toString();
        $second = WayfinderMapId::generate()->toString();
        $firstWorker = array_replace($this->workerInput([]), [
            'mode'    => 'wayfinder_map',
            'command' => $map + ['map_id' => $first]
        ]);
        $secondWorker = array_replace($firstWorker, ['command' => $map + ['map_id' => $second]]);
        $statuses = array_column($this->compete([$firstWorker, $secondWorker]), 'status');
        sort($statuses);
        self::assertSame([201, 409], $statuses);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM wayfinder_maps'));
        $ticket = $scope + [
            'map_id'   => $this->connection->fetchOne('SELECT id FROM wayfinder_maps'),
            'question' => 'Which independent create succeeds?',
            'boundary' => 'This map'
        ];
        $id = WayfinderTicketId::generate()->toString();
        $firstWorker = array_replace($firstWorker, [
            'mode' => 'wayfinder_ticket', 'command' => $ticket + ['ticket_id' => $id]
        ]);
        $statuses = array_column($this->compete([$firstWorker, $firstWorker]), 'status');
        sort($statuses);
        self::assertSame([201, 409], $statuses);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT allocated FROM wayfinder_ticket_counters'));
        $workers = [];
        for ($index = 0; $index < 2; $index++) {
            $workers[] = array_replace($firstWorker, [
                'command' => $ticket + ['ticket_id' => WayfinderTicketId::generate()->toString()]
            ]);
        }
        self::assertSame([201, 201], array_column($this->compete($workers), 'status'));
        self::assertSame([1, 2, 3], array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT reference_number FROM wayfinder_tickets ORDER BY reference_number'
        )));
        self::assertSame(3, (int) $this->connection->fetchOne('SELECT allocated FROM wayfinder_ticket_counters'));
        foreach (['event_store_events', 'wayfinder_creation_audit', 'wayfinder_payloads'] as $table) {
            self::assertSame(4, (int) $this->connection->fetchOne('SELECT count(*) FROM '.$table));
        }
    }

    /**
     * Recovers current state through an authorized read after a committed ticket response fails
     */
    public function testWayfinderLostCreateResponseRetainsReference(): void
    {
        $project = $this->assertResponse($this->request('POST', '', $this->input('wayfinder-lost')), 201, 'register');
        $path = '/'.$project['data']['project_id'].'/wayfinder/maps';
        $input = ['slug' => 'Recover', 'destination' => 'Find current state', 'done_condition' => 'Read the ticket'];
        $map = $this->assertResponse($this->request('POST', $path, $input), 201, 'wayfinder-create-map');
        $mapPath = $path.'/'.$map['data']['id'];
        $ticketInput = ['question' => 'Where is the committed ticket?', 'boundary' => 'This Project'];
        $this->projectReplyLost = WayfinderTicketCreated::class;
        $failed = $this->request('POST', $mapPath.'/tickets', $ticketInput);
        $this->assertResponse($failed, 500, 'wayfinder-create-ticket');
        $this->projectReplyLost = null;
        $current = $this->assertResponse($this->request('GET', $mapPath), 200, 'wayfinder-map');
        $current = $current['data']['tickets']['records'];
        self::assertCount(1, $current);
        self::assertSame('WF-001', $current[0]['reference']);
        $created = $this->request('POST', $mapPath.'/tickets', $ticketInput);
        $this->assertResponse($created, 201, 'wayfinder-create-ticket');
        $after = $this->assertResponse($this->request('GET', $mapPath), 200, 'wayfinder-map');
        $after = $after['data']['tickets']['records'];
        self::assertSame(['WF-001', 'WF-002'], array_column($after, 'reference'));
        self::assertSame($current[0]['id'], $after[0]['id']);
        self::assertNotSame($current[0]['id'], $after[1]['id']);
    }

    /**
     * Refuses repeated nested keys before source interpretation
     */
    public function testNestedDuplicateKeys(): void
    {
        $this->freshApplication();
        $before = $this->counts();
        $request = (new ServerRequestFactory())->createServerRequest(
            'POST',
            'https://localhost/api/v1/workspaces/'.$this->workspace->toString().'/projects'
        )
            ->withHeader('Authorization', 'Bearer '.$this->token)->withHeader('Content-Type', 'application/json');
        $request->getBody()->write(<<<'JSON'
{"display_name":"Project","slug":"project","primary_source":{
    "type":"git_network_v1","locator":"https://example.test/a","locator":"https://example.test/secret-marker"
}}
JSON);
        $this->assertResponse($this->app->handle($request), 400, 'register');
        self::assertSame($before, $this->counts());
    }

    /**
     * Supplies ordinary creation input without replay metadata
     *
     * @return array<string, mixed>
     */
    private function input(string $slug): array
    {
        return ['display_name' => 'Project '.$slug, 'slug' => $slug];
    }

    /**
     * Executes one actual independently authenticated HTTP request
     *
     * @phpstan-param array<string, mixed>|null $body
     */
    private function request(
        string $method,
        string $suffix = '',
        ?array $body = null,
        ?WorkspaceId $workspace = null,
        bool $authenticated = true,
        ?Connection $connection = null,
        ?string $correlation = null
    ): ResponseInterface {
        $this->freshApplication($connection);
        $path = '/api/v1/workspaces/'.($workspace ?? $this->workspace)->toString();
        $path .= $suffix === '/references' ? $suffix : '/projects'.$suffix;
        $request = (new ServerRequestFactory())->createServerRequest($method, 'https://localhost'.$path);
        if ($authenticated) {
            $request = $request->withHeader('Authorization', 'Bearer '.$this->token);
        }
        if ($correlation !== null) {
            $request = $request->withHeader('X-Correlation-ID', $correlation);
        }
        if ($body !== null) {
            $request = $request->withHeader('Content-Type', 'application/json');
            $request->getBody()->write(json_encode($body, JSON_THROW_ON_ERROR));
        }

        $response = $this->app->handle($request);
        $this->assertSecretObservability($response, $this->connection, $this->logs, [$this->token]);

        return $response;
    }

    /**
     * Checks actual wire responses and non-disclosure against the generated operation contract
     *
     * @return array<string, mixed>
     */
    private function assertResponse(ResponseInterface $response, int $status, string $operation): array
    {
        self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/D', $response->getHeaderLine('X-Correlation-ID'));
        self::assertFalse($response->hasHeader('Set-Cookie'));
        self::assertFalse($response->hasHeader('Access-Control-Allow-Origin'));
        static $json = null;
        $json ??= Document::generate();
        [$path, $method] = match ($operation) {
            'register' => ['/projects', 'post'], 'get' => ['/projects/{project_id}', 'get'],
            'list' => ['/projects', 'get'], 'preview' => ['/projects/conflict-preview', 'post'],
            'checkout' => ['/projects/{project_id}/checkout-preview', 'post'],
            'links' => ['/projects/{project_id}/checkouts', 'get'],
            'link' => ['/projects/{project_id}/checkouts', 'post'],
            'designate' => ['/projects/{project_id}/designated-worktree', 'put'],
            'archive' => ['/projects/{project_id}/archives', 'post'],
            'restore' => ['/projects/{project_id}/restores', 'post'],
            'source' => ['/projects/{project_id}/source', 'put'],
            'source-preview' => ['/projects/{project_id}/source-preview', 'post'],
            'history' => ['/projects/{project_id}/history', 'get'],
            'match' => ['/projects/{project_id}/checkout-match', 'post'],
            'relink' => ['/projects/{project_id}/checkout-relinks', 'post'],
            'wayfinder-create-map' => ['/projects/{project_id}/wayfinder/maps', 'post'],
            'wayfinder-create-ticket' => ['/projects/{project_id}/wayfinder/maps/{map_id}/tickets', 'post'],
            'wayfinder-preview-map' => ['/projects/{project_id}/wayfinder/maps/creation-preview', 'post'],
            'wayfinder-preview-ticket' => [
                '/projects/{project_id}/wayfinder/maps/{map_id}/tickets/creation-preview', 'post'
            ],
            'wayfinder-list' => ['/projects/{project_id}/wayfinder/maps', 'get'],
            'wayfinder-map' => ['/projects/{project_id}/wayfinder/maps/{map_id}', 'get'],
            'wayfinder-ticket' => ['/projects/{project_id}/wayfinder/tickets/{ticket_id}', 'get'],
            'reference' => ['/references', 'post'], default => throw new LogicException('Unknown operation')
        };
        (new ValidatorBuilder())->fromJson($json)->getResponseValidator()->validate(
            new OperationAddress('/api/v1/workspaces/{workspace_id}'.$path, $method),
            $response
        );
        foreach (['secret-marker', 'SQLSTATE', 'uq_workspace', 'password_hash', 'credential_digest'] as $secret) {
            self::assertStringNotContainsString($secret, (string) $response->getBody());
        }

        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Counts authoritative effects separately from technical rate metadata
     *
     * @return list<int>
     */
    private function counts(): array
    {
        return array_map(
            fn(string $table): int => (int) $this->connection->fetchOne('SELECT count(*) FROM '.$table),
            ['workspaces', 'projects', 'project_sources', 'workspace_audit', 'workspace_history']
        );
    }

    /**
     * Boots fresh request state after successful or failed handler transactions
     */
    private function freshApplication(?Connection $connection = null): void
    {
        $this->app = WorkspaceTestClock::application($this->time, $connection);
        $this->container = $this->app->getContainer();
        if ($this->checkoutObserver !== null) {
            $observer = $this->checkoutObserver;
            $this->container->set(CheckoutObserver::class, static fn(): CheckoutObserver => $observer);
            $eventDispatcher = $this->container->get(EventDispatcher::class);
            $events = [
                CheckoutLinked::class, CheckoutRelinked::class, WorktreeLinked::class, WorktreeDesignated::class
            ];
            foreach ($events as $event) {
                $eventDispatcher->addHandler(ClassName::underscore($event), function () use ($event): void {
                    $this->checkoutEvents[] = $event;
                });
            }
        }
        $this->container->get('http.failure.logger')->setHandlers([$this->logs]);
        if ($this->projectReplyLost !== null) {
            $this->container->get(EventDispatcher::class)->addHandler(
                ClassName::underscore($this->projectReplyLost),
                function (): never {
                    self::assertFalse($this->container->get(Connection::class)->isTransactionActive());
                    throw new RuntimeException('secret-marker');
                }
            );
        }
        if ($this->relinkReplyLost) {
            $this->container->get(EventDispatcher::class)->addHandler(
                ClassName::underscore(CheckoutRelinked::class),
                function (): never {
                    self::assertFalse($this->container->get(Connection::class)->isTransactionActive());
                    self::assertSame(['checkout_linked', 'worktree_linked', 'worktree_designated',
                        'checkout_superseded', 'checkout_linked', 'worktree_linked'], $this->history());
                    throw new RuntimeException('secret-marker');
                }
            );
        }
        if ($this->checkoutReplyLost) {
            $this->container->get(EventDispatcher::class)->addHandler(
                ClassName::underscore(CheckoutLinked::class),
                function (): never {
                    self::assertFalse($this->container->get(Connection::class)->isTransactionActive());
                    self::assertSame(['checkout_linked', 'worktree_linked'], $this->history());
                    throw new RuntimeException('secret-marker');
                }
            );
        }
        $this->container->get(EventDispatcher::class)->addHandler(
            ClassName::underscore(ProjectRegistered::class),
            function (): void {
                $this->events[] = [
                    $this->container->get(Connection::class)->isTransactionActive(),
                    (int) $this->connection->fetchOne(
                        "SELECT count(*) FROM workspace_audit WHERE action = 'project_registered'"
                    )
                ];
                if ($this->dispatchThrows) {
                    throw new RuntimeException('secret-marker');
                }
            }
        );
    }

    /**
     * Commits current permission revocation through the real owning writer
     */
    private function revokeOperation(string $name, bool $custom = true): void
    {
        $this->freshApplication();
        $roleRepository = $this->container->get(RoleRepository::class);
        $expected = $roleRepository->getById($this->operationRole->getId());
        $permission = $this->container->get(PermissionRepository::class)->getByName(PermissionName::fromString($name));
        $replacement = $custom ? $expected->revokePermissionFromCustom($permission->getId(), $this->time) : null;
        // The approved complete-catalog default now grants this through Super Admin too.
        // Revoke every fixture grant to exercise actual operation denial, not just custom-role removal.
        $super = $roleRepository->getById(RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID));
        $superReplacement = $super->reconcileManaged(
            $super->getName(),
            array_values(array_filter(
                $super->getPermissionIds(),
                static fn($id): bool => !$id->equals($permission->getId())
            )),
            $this->time
        );
        $this->container->get(TransactionalUnitOfWork::class)->commitTransactional(
            function () use ($roleRepository, $expected, $replacement, $super, $superReplacement): void {
                if ($replacement !== null) {
                    self::assertTrue($roleRepository->replace($expected, $replacement));
                }
                self::assertTrue($roleRepository->replace($super, $superReplacement));
            }
        );
    }

    /**
     * Supplies safe invocation fields to independent workers
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function workerInput(array $body): array
    {
        return [
            'mode'      => 'register',
            'clock'     => $this->time->format(DATE_ATOM),
            'body'      => $body,
            'workspace' => $this->workspace->toString(),
            'actor'     => $this->actor->getId()->toString(),
            'token'     => $this->token
        ];
    }

    /**
     * Releases simultaneous guarded invocations and collects bounded results
     *
     * @param list<array<string, mixed>> $inputs
     *
     * @return list<array<string, mixed>>
     */
    private function compete(array $inputs): array
    {
        $workers = [];
        try {
            foreach ($inputs as $input) {
                $workers[] = $this->startWorker($input);
            }
            foreach ($workers as $worker) {
                self::assertSame('ready', trim((string) fgets($worker['pipes'][1])));
            }
            foreach ($workers as $worker) {
                $this->releaseWorker($worker);
            }
            $results = [];
            foreach ($workers as &$worker) {
                $results[] = $this->finishWorker($worker);
            }
            unset($worker);

            return $results;
        } finally {
            foreach ($workers as $worker) {
                $this->cleanWorker($worker);
            }
        }
    }

    /**
     * Starts one isolated connection and protocol barrier
     *
     * @param array<string, mixed> $input
     *
     * @return array{process: resource, pipes: array<int, resource>, finished: bool}
     */
    private function startWorker(array $input): array
    {
        $pipes = [];
        $process = proc_open([
            PHP_BINARY, '-r', <<<'PHP'
                use Tests\Support\ProjectRaceWorker;

                require "vendor/autoload.php";
                ProjectRaceWorker::run();
                PHP
        ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, dirname(__DIR__, 3));
        self::assertIsResource($process);
        stream_set_timeout($pipes[1], 20);
        fwrite($pipes[0], json_encode($input, JSON_THROW_ON_ERROR)."\n");
        fflush($pipes[0]);
        self::assertGreaterThan(0, (int) fgets($pipes[1]));

        return ['process' => $process, 'pipes' => $pipes, 'finished' => false];
    }

    /**
     * Releases one observed barrier
     *
     * @param array{process: resource, pipes: array<int, resource>, finished: bool} $worker
     */
    private function releaseWorker(array $worker): void
    {
        fwrite($worker['pipes'][0], "go\n");
        fflush($worker['pipes'][0]);
    }

    /**
     * Collects one safe result and successful worker exit
     *
     * @param array{process: resource, pipes: array<int, resource>, finished: bool} $worker
     *
     * @return array<string, mixed>
     */
    private function finishWorker(array &$worker): array
    {
        $result = json_decode((string) fgets($worker['pipes'][1]), true, flags: JSON_THROW_ON_ERROR);
        foreach ($worker['pipes'] as $pipe) {
            fclose($pipe);
        }
        $exit = proc_close($worker['process']);
        $worker['finished'] = true;
        self::assertSame(0, $exit);

        return $result;
    }

    /**
     * Stops only an unfinished fixture worker after an interrupted assertion
     *
     * @param array{process: resource, pipes: array<int, resource>, finished: bool} $worker
     */
    private function cleanWorker(array $worker): void
    {
        if (!$worker['finished']) {
            proc_terminate($worker['process']);
            foreach ($worker['pipes'] as $pipe) {
                fclose($pipe);
            }
            proc_close($worker['process']);
        }
    }
}
