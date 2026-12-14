<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Authorization\JsonManagedPolicy;
use App\Adapter\Console\ManagedPolicyConsole;
use App\Adapter\Persistence\AccessControl\Agent\PostgresAgentRepository;
use App\Adapter\Persistence\AccessControl\Feature\PostgresFeatureRepository;
use App\Adapter\Persistence\AccessControl\Permission\PostgresPermissionRepository;
use App\Adapter\Persistence\AccessControl\Role\PostgresRoleRepository;
use App\Adapter\Persistence\AccessControl\User\PostgresUserRepository;
use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Adapter\Persistence\Locking\AuthenticationAuthorityFences;
use App\Adapter\Persistence\Locking\AuthorizationReferenceFences;
use App\Adapter\Persistence\PersistenceConflict;
use App\Adapter\Persistence\PostgresManagedPolicyUnitOfWork;
use App\Domain\Authorization\InstallationManagedPolicy;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Application\AccessControl\ManagedPolicy\CommandHandler\ReconcileManagedPolicyHandler;
use Fight\AccessControl\Application\AccessControl\ManagedPolicy\QueryHandler\PreviewManagedPolicyHandler;
use Fight\AccessControl\Application\AccessControl\ManagedPolicy\Service\ManagedPolicyPlanner;
use Fight\AccessControl\Application\AccessControl\Role\CommandHandler\GrantPermissionToCustomRoleHandler;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\Agent\Agent;
use Fight\AccessControl\Domain\AccessControl\Agent\AgentCredentialId;
use Fight\AccessControl\Domain\AccessControl\Agent\AgentId;
use Fight\AccessControl\Domain\AccessControl\Agent\AgentName;
use Fight\AccessControl\Domain\AccessControl\Feature\Feature;
use Fight\AccessControl\Domain\AccessControl\Feature\FeatureId;
use Fight\AccessControl\Domain\AccessControl\Feature\FeatureName;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\Command\ReconcileManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\Event\ManagedPolicyReconciled;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedRoleDefinition;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\Query\PreviewManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\Permission\Permission;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;
use Fight\AccessControl\Domain\AccessControl\Role\Command\GrantPermissionToCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\InMemoryCommandRouter;
use Fight\Common\Adapter\Messaging\Command\Sync\RoutingCommandBus;
use Fight\Common\Adapter\Messaging\Query\Routing\InMemoryQueryRouter;
use Fight\Common\Adapter\Messaging\Query\RoutingQueryBus;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTransactionalUnitOfWork;
use Fight\Common\Application\Error\Exception\RuleViolation;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use Fight\Common\Domain\Messaging\Event\Event;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Qualifies installation policy operations against the owned PostgreSQL adapters
 */
final class ManagedPolicyTest extends TestCase
{
    private Connection $connection;
    private PostgresPermissionRepository $permissionRepository;
    private PostgresRoleRepository $roleRepository;
    private PostgresUserRepository $userRepository;
    private PostgresAgentRepository $agentRepository;
    private DbalTransactionalUnitOfWork $unitOfWork;
    /** @var list<Event> */
    private array $events = [];

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->connection = $this->connection();
        $this->connection->executeStatement('TRUNCATE users, agents, roles, permissions CASCADE');
        $referenceFences = new AuthorizationReferenceFences($this->connection);
        $this->permissionRepository = new PostgresPermissionRepository($this->connection, $referenceFences);
        $this->roleRepository = new PostgresRoleRepository($this->connection, $referenceFences);
        $this->userRepository = new PostgresUserRepository(
            $this->connection,
            $referenceFences,
            new AuthenticationAuthorityFences($this->connection)
        );
        $this->agentRepository = new PostgresAgentRepository($this->connection, $referenceFences);
        $this->unitOfWork = new DbalTransactionalUnitOfWork($this->connection);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->connection->close();
    }

    /**
     * Previews without writes and reconciles exact authority with post-commit events and stable repeated state
     */
    public function testFreshPreviewApplyAndIdempotency(): void
    {
        $console = $this->console();
        // PostgreSQL enforces the query contract rather than merely comparing final rows.
        $this->connection->beginTransaction();
        $this->connection->executeStatement('SET TRANSACTION READ ONLY');
        $preview = $this->runConsole($console, 'preview');
        $this->connection->commit();
        self::assertSame([], $this->observedEvents());
        self::assertSame('0', (string) $this->connection->fetchOne('SELECT count(*) FROM permissions'));
        self::assertSame(array_fill(0, 42, 'CREATE'), array_column($preview['plan']['permissions'], 'action'));
        self::assertSame(['CREATE', 'CREATE'], array_column($preview['plan']['roles'], 'action'));
        $this->runConsole($console, 'apply');
        self::assertCount(1, $this->events);
        self::assertInstanceOf(ManagedPolicyReconciled::class, $this->events[0]);
        $this->assertExactPolicy();
        $state = $this->snapshot();
        $preview = $this->runConsole($console, 'preview');
        self::assertSame(array_fill(0, 42, 'UNCHANGED'), array_column($preview['plan']['permissions'], 'action'));
        self::assertSame(['UNCHANGED', 'UNCHANGED'], array_column($preview['plan']['roles'], 'action'));
        $this->runConsole($console, 'apply');
        self::assertSame($state, $this->snapshot());
        // The tagged handler emits a completed reconciliation event even on a no-op.
        self::assertCount(2, $this->events);
    }

    /**
     * Adds the new protected capabilities only through explicit reconciliation without changing prior assignments
     */
    public function testProtectedCatalogUpgrade(): void
    {
        $current = new JsonManagedPolicy()->load();
        $permissions = array_slice($current->getPermissions(), 0, 25);
        [$userRole, $superAdmin] = $current->getRoles();
        $previous = new ManagedPolicy($permissions, [
            $userRole,
            new ManagedRoleDefinition(
                $superAdmin->getId(),
                $superAdmin->getName(),
                array_map(static fn($permission): PermissionId => $permission->getId(), $permissions)
            )
        ], array_slice($current->getReferencedPermissionIds(), 0, 25));
        self::assertSame(
            '6ca2bfcf0eb36dd5f089153df489a1e4af480802f34010ba78fa4a0a1369681d',
            hash('sha256', json_encode($previous->toArray(), JSON_THROW_ON_ERROR))
        );
        $this->runConsole($this->console($previous), 'apply');
        $user = User::invite(UserId::generate(), EmailAddress::fromString('ordinary@example.test'), $this->now());
        $user->assignRole(RoleId::fromString(InstallationManagedPolicy::USER_ROLE_ID), $this->now());
        $this->unitOfWork->commitTransactional(function () use ($user): void {
            $this->userRepository->add($user);
        });
        $before = $this->snapshot();
        $user = $this->userRepository->getById($user->getId());
        $ordinary = $this->roleRepository->getById(RoleId::fromString(InstallationManagedPolicy::USER_ROLE_ID));
        $console = $this->console();
        $this->connection->beginTransaction();
        $this->connection->executeStatement('SET TRANSACTION READ ONLY');
        $preview = $this->runConsole($console, 'preview');
        $this->connection->commit();
        self::assertSame($before, $this->snapshot());
        $actions = array_column($preview['plan']['permissions'], 'action', 'name');
        self::assertSame([
            'ARCHIVE_PROJECTS'              => 'CREATE',
            'CHANGE_PROJECT_SOURCE'         => 'CREATE',
            'CREATE_WAYFINDER_MAPS'         => 'CREATE',
            'CREATE_WAYFINDER_TICKETS'      => 'CREATE',
            'DESIGNATE_PROJECT_WORKTREES'   => 'CREATE',
            'DOWNLOAD_LOG_ARCHIVES'         => 'CREATE',
            'EXPLAIN_CHECKOUT_MATCH'        => 'CREATE',
            'EXPORT_LOGS'                   => 'CREATE',
            'LINK_PROJECT_CHECKOUTS'        => 'CREATE',
            'PREVIEW_PROJECT_CHECKOUTS'     => 'CREATE',
            'READ_INSTALLATION_INFORMATION' => 'CREATE',
            'READ_LOGS'                     => 'CREATE',
            'READ_PROJECT_CHECKOUTS'        => 'CREATE',
            'READ_WAYFINDER'                => 'CREATE',
            'RELINK_PROJECT_CHECKOUTS'      => 'CREATE',
            'RESTORE_LOG_ARCHIVES'          => 'CREATE',
            'RESTORE_PROJECTS'              => 'CREATE'
        ], array_filter($actions, static fn(string $action): bool => $action !== 'UNCHANGED'));
        self::assertSame(['RECONCILE', 'UNCHANGED'], array_column($preview['plan']['roles'], 'action'));
        foreach (array_keys(array_filter($actions, static fn(string $action): bool => $action === 'CREATE')) as $name) {
            self::assertNull($this->permissionRepository->getByName(PermissionName::fromString($name)));
        }
        $this->runConsole($console, 'apply');
        $this->assertExactPolicy();
        $after = $this->snapshot();
        self::assertSame($before['permissions'], array_values(array_filter(
            $after['permissions'],
            static fn(array $row): bool => isset(array_flip(array_column($before['permissions'], 'id'))[$row['id']])
        )));
        self::assertEquals($ordinary, $this->roleRepository->getById($ordinary->getId()));
        self::assertEquals($user, $this->userRepository->getById($user->getId()));
        $this->runConsole($console, 'apply');
        self::assertSame($after, $this->snapshot());
    }

    /**
     * Reconciles a disposable future definition into Super Admin without expanding other grants
     */
    public function testFutureCatalogConvergence(): void
    {
        $this->runConsole($this->console(), 'apply');
        $baseline = (new JsonManagedPolicy())->load();
        $permissions = $baseline->toArray()['permissions'];
        $future = PermissionId::generate();
        $permissions[] = ['id' => $future->toString(), 'name' => 'FUTURE_CAPABILITY', 'tier' => 'ADMIN_SAFE'];
        $roles = [
            [
                'id'          => InstallationManagedPolicy::USER_ROLE_ID,
                'name'        => 'ROLE_USER',
                'permissions' => ['VIEW_DASHBOARD', 'READ_OWN_SESSIONS', 'DELETE_OWN_SESSIONS']
            ],
            ['id' => InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID, 'name' => 'ROLE_SUPER_ADMIN', 'permissions' => '*']
        ];
        $custom = Role::define(RoleId::generate(), RoleName::fromString('ROLE_CUSTOM'), [], $this->now());
        $agent = Agent::provision(
            AgentId::generate(),
            AgentName::fromString('future-fixture'),
            AgentCredentialId::generate(),
            'synthetic-envelope',
            $this->now()
        );
        $this->unitOfWork->commitTransactional(function () use ($custom, $agent): void {
            $this->roleRepository->add($custom);
            $this->agentRepository->add($agent);
        });
        $console = $this->console(InstallationManagedPolicy::create($permissions, $roles));
        $this->runConsole($console, 'apply');
        $super = $this->roleRepository->getById(RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID));
        self::assertCount(43, $super->getPermissionIds());
        self::assertTrue($super->hasPermission($future));
        self::assertCount(3, $this->roleRepository->getById(RoleId::fromString(
            InstallationManagedPolicy::USER_ROLE_ID
        ))->getPermissionIds());
        self::assertEquals($custom, $this->roleRepository->getById($custom->getId()));
        self::assertEquals($agent, $this->agentRepository->getById($agent->getId()));
        $state = $this->snapshot();
        $this->runConsole($console, 'apply');
        self::assertSame($state, $this->snapshot());
        self::assertSame(['UNCHANGED', 'UNCHANGED'], array_column(
            $this->runConsole($console, 'preview')['plan']['roles'],
            'action'
        ));
    }

    /**
     * Repairs supported managed drift while preserving unrelated custom authority
     */
    #[DataProvider('protectedPermissions')]
    public function testDriftRepairAndObsoleteRemoval(string $name): void
    {
        $console = $this->console();
        $this->runConsole($console, 'apply');
        $custom = Permission::define(PermissionId::generate(), PermissionName::fromString('CUSTOM_READ'), $this->now());
        $obsolete = $this->obsoletePermission();
        $customRole = Role::define(
            RoleId::generate(),
            RoleName::fromString('ROLE_CUSTOM'),
            [$custom->getId()],
            $this->now()
        );
        $old = Role::defineManaged(
            RoleId::generate(),
            RoleName::fromString('ROLE_OLD'),
            [$obsolete->getId()],
            $this->now()
        );
        $this->unitOfWork->commitTransactional(function () use ($custom, $customRole, $obsolete, $old, $name): void {
            $this->permissionRepository->add($custom);
            $this->permissionRepository->add($obsolete);
            $this->roleRepository->add($customRole);
            $this->roleRepository->add($old);
            $protected = $this->permissionRepository->getByName(PermissionName::fromString($name));
            self::assertTrue($this->permissionRepository->replace($protected, $protected->reconcileManaged(
                PermissionName::fromString('OLD_PROTECTED'),
                PermissionTier::ADMIN_SAFE,
                $this->now()->modify('+1 second')
            )));
            $user = $this->roleRepository->getById(RoleId::fromString(InstallationManagedPolicy::USER_ROLE_ID));
            self::assertTrue($this->roleRepository->replace($user, $user->reconcileManaged(
                RoleName::fromString('ROLE_OLD_USER'),
                [],
                $this->now()->modify('+1 second')
            )));
        });
        $plan = $this->runConsole($console, 'preview')['plan'];
        self::assertSame('RECONCILE', array_column($plan['permissions'], 'action', 'name')[$name]);
        self::assertSame('RECONCILE', array_column($plan['roles'], 'action', 'name')['ROLE_USER']);
        self::assertSame('REMOVE', array_column($plan['permissions'], 'action', 'name')['OBSOLETE']);
        self::assertSame('REMOVE', array_column($plan['roles'], 'action', 'name')['ROLE_OLD']);
        $this->runConsole($console, 'apply');
        $this->assertExactPolicy();
        self::assertNull($this->permissionRepository->getById($obsolete->getId()));
        self::assertNull($this->roleRepository->getById($old->getId()));
        self::assertEquals($custom, $this->permissionRepository->getById($custom->getId()));
        $preserved = $this->roleRepository->getById($customRole->getId());
        self::assertFalse($preserved->isManaged());
        self::assertTrue($preserved->getName()->equals($customRole->getName()));
        self::assertEquals($customRole->getUpdatedAt(), $preserved->getUpdatedAt());
        self::assertEquals($customRole->getPermissionIds(), $preserved->getPermissionIds());
    }

    /**
     * Rejects unmanaged name and identity collisions without converting or partially creating authority
     */
    #[DataProvider('collisions')]
    public function testUnmanagedConflict(string $collision): void
    {
        $policy = (new JsonManagedPolicy())->load();
        $definition = $policy->getPermissions()[0];
        $this->permissionRepository->add(Permission::define(
            $collision === 'identity' ? $definition->getId() : PermissionId::generate(),
            PermissionName::fromString($collision === 'identity' ? 'CUSTOM_READ' : 'VIEW_DASHBOARD'),
            $this->now()
        ));
        $state = $this->snapshot();
        $this->runConsole($this->console(), 'preview', 1);
        self::assertSame([], $this->observedEvents());
        $this->runConsole($this->console(), 'apply', 1);
        self::assertSame($state, $this->snapshot());
        self::assertInstanceOf(CommandFailedEvent::class, $this->events[0]);
    }

    /**
     * Preserves obsolete authority when code or persisted assignments still reference it
     */
    #[DataProvider('references')]
    public function testRemovalFences(string $reference): void
    {
        $permission = $this->obsoletePermission();
        $policy = (new JsonManagedPolicy())->load();
        $role = Role::defineManaged(RoleId::generate(), RoleName::fromString('ROLE_OLD'), [], $this->now());
        $this->unitOfWork->commitTransactional(function () use ($reference, $permission, $role): void {
            $this->permissionRepository->add($permission);
            if ($reference === 'role') {
                $this->roleRepository->add(Role::define(
                    RoleId::generate(),
                    RoleName::fromString('ROLE_CUSTOM'),
                    [$permission->getId()],
                    $this->now()
                ));
            }
            if ($reference === 'feature') {
                (new PostgresFeatureRepository($this->connection, new AuthorizationReferenceFences($this->connection)))
                    ->add(Feature::define(
                        FeatureId::generate(),
                        FeatureName::fromString('old-feature'),
                        $permission->getId()
                    ));
            }
            if ($reference === 'agent') {
                $agent = Agent::provision(
                    AgentId::generate(),
                    AgentName::fromString('fixture-only'),
                    AgentCredentialId::generate(),
                    'synthetic-envelope',
                    $this->now()
                );
                $this->agentRepository->add($agent);
                self::assertTrue($this->agentRepository->replacePermissionAssignments(
                    $agent,
                    $agent->grantPermission($permission->getId(), $this->now()->modify('+1 second'))
                ));
            }
            if ($reference === 'user') {
                $this->roleRepository->add($role);
                $user = User::invite(
                    UserId::generate(),
                    EmailAddress::fromString('fixture@example.test'),
                    $this->now()
                );
                $user->assignRole($role->getId(), $this->now());
                $this->userRepository->add($user);
            }
        });
        if ($reference === 'code') {
            $policy = new ManagedPolicy(
                $policy->getPermissions(),
                $policy->getRoles(),
                [...$policy->getReferencedPermissionIds(), $permission->getId()]
            );
        }
        $state = $this->snapshot();
        $this->runConsole($this->console($policy), 'apply', 1);
        self::assertSame($state, $this->snapshot());
        self::assertInstanceOf(CommandFailedEvent::class, $this->events[0]);
    }

    /**
     * Rolls back permissions when persistence fails after writes have begun
     */
    public function testInjectedWriteFailureRollsBackAndRedacts(): void
    {
        $this->connection->executeStatement("CREATE FUNCTION reject_policy_role() RETURNS trigger LANGUAGE plpgsql AS '
            BEGIN RAISE EXCEPTION ''SQL private-token fixture''; END;'");
        $this->connection->executeStatement('CREATE TRIGGER reject_policy_role BEFORE INSERT ON roles
            FOR EACH ROW EXECUTE FUNCTION reject_policy_role()');
        try {
            $this->runConsole($this->console(), 'apply', 1);
            self::assertSame('0', (string) $this->connection->fetchOne('SELECT count(*) FROM permissions'));
            self::assertSame('0', (string) $this->connection->fetchOne('SELECT count(*) FROM roles'));
            self::assertCount(1, $this->events);
            self::assertInstanceOf(CommandFailedEvent::class, $this->events[0]);
        } finally {
            $this->connection->executeStatement('DROP TRIGGER reject_policy_role ON roles');
            $this->connection->executeStatement('DROP FUNCTION reject_policy_role()');
        }
    }

    /**
     * Revalidates advisory previews and rejects a competing create after transactional preflight
     */
    public function testStalePreviewAndConcurrentPreflightConflict(): void
    {
        $this->runConsole($this->console(), 'preview');
        $other = $this->connection();
        try {
            $competitor = $this->console(null, function () use ($other): void {
                $permissionRepository = new PostgresPermissionRepository(
                    $other,
                    new AuthorizationReferenceFences($other)
                );
                $permissionRepository->add(Permission::define(
                    PermissionId::generate(),
                    PermissionName::fromString('VIEW_DASHBOARD'),
                    $this->now()
                ));
            });
            $this->runConsole($competitor, 'apply', 1);
            self::assertSame('1', (string) $other->fetchOne('SELECT count(*) FROM permissions'));
            self::assertSame('0', (string) $other->fetchOne('SELECT count(*) FROM roles'));
            // A new apply must not trust the previously successful preview either.
            $this->runConsole($this->console(), 'apply', 1);
            self::assertCount(2, $this->events);
        } finally {
            $other->close();
        }
    }

    /**
     * Fails boundedly under a competing write and succeeds only after its rollback
     */
    public function testCompetingUncommittedCreate(): void
    {
        $other = $this->connection();
        $definition = (new JsonManagedPolicy())->load()->getPermissions()[0];
        $otherPermissionRepository = new PostgresPermissionRepository($other, new AuthorizationReferenceFences($other));
        try {
            $other->beginTransaction();
            $otherPermissionRepository->add(Permission::defineManaged(
                $definition->getId(),
                $definition->getName(),
                $definition->getTier(),
                $this->now()
            ));
            $this->connection->executeStatement("SET lock_timeout = '100ms'");
            $this->runConsole($this->console(), 'apply', 1);
            self::assertSame('0', (string) $this->connection->fetchOne('SELECT count(*) FROM permissions'));
            $other->rollBack();
            $this->runConsole($this->console(), 'apply');
            $this->assertExactPolicy();
        } finally {
            $other->close();
        }
    }

    /**
     * Rejects malformed stored definitions without treating corrupt managed authority as absent
     */
    public function testMalformedStoredDefinition(): void
    {
        $this->runConsole($this->console(), 'apply');
        $this->connection->update('permissions', ['name' => 'invalid name'], ['name' => 'READ_SWAGGER']);
        $state = $this->snapshot();
        $this->runConsole($this->console(), 'preview', 1);
        $this->runConsole($this->console(), 'apply', 1);
        self::assertSame($state, $this->snapshot());
        self::assertCount(2, $this->events);
        self::assertInstanceOf(CommandFailedEvent::class, $this->events[1]);
    }

    /**
     * Keeps protected catalog authority out of custom Roles and direct Agent assignments
     */
    #[DataProvider('protectedPermissions')]
    public function testProtectedPermissionCannotBeDelegated(string $name): void
    {
        $this->runConsole($this->console(), 'apply');
        $protected = $this->permissionRepository->getByName(PermissionName::fromString($name));
        $agent = Agent::provision(
            AgentId::generate(),
            AgentName::fromString('protected-log-fixture'),
            AgentCredentialId::generate(),
            'synthetic-envelope',
            $this->now()
        );
        $this->unitOfWork->commitTransactional(function () use ($agent): void {
            $this->agentRepository->add($agent);
        });
        $agent = $this->agentRepository->getById($agent->getId());
        $this->unitOfWork->commitTransactional(function () use ($agent, $protected): void {
            self::assertFalse($this->agentRepository->replacePermissionAssignments(
                $agent,
                $agent->grantPermission($protected->getId(), $this->now()->modify('+1 second'))
            ));
        });
        self::assertEquals($agent, $this->agentRepository->getById($agent->getId()));
        $custom = Role::define(RoleId::generate(), RoleName::fromString('ROLE_EMPTY_CUSTOM'), [], $this->now());
        $this->unitOfWork->commitTransactional(function () use ($custom): void {
            $this->roleRepository->add($custom);
        });
        $state = $this->snapshot();
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn($this->now()->modify('+1 second'));
        $commandRouter = new InMemoryCommandRouter();
        $commandRouter->registerHandler(GrantPermissionToCustomRole::class, new GrantPermissionToCustomRoleHandler(
            $this->roleRepository,
            $this->permissionRepository,
            $clock,
            $this->unitOfWork,
            $this->createStub(EventDispatcher::class)
        ));
        try {
            (new RoutingCommandBus($commandRouter))->execute(new GrantPermissionToCustomRole(
                UserId::generate(),
                $custom->getId(),
                $protected->getId(),
                $custom->getRevision()
            ));
            self::fail('Package delegation must reject protected authority.');
        } catch (RuleViolation) {
            self::assertSame($state, $this->snapshot());
        }
        $this->connection->beginTransaction();
        try {
            self::assertFalse($this->agentRepository->validatePermissionAssignments([$protected]));
            $this->roleRepository->add(Role::define(
                RoleId::generate(),
                RoleName::fromString('ROLE_CUSTOM'),
                [$protected->getId()],
                $this->now()
            ));
            self::fail('A custom Role must not hold protected authority.');
        } catch (PersistenceConflict $failure) {
            self::assertSame('Role permission membership is not authoritative.', $failure->getMessage());
        } finally {
            $this->connection->rollBack();
        }
        self::assertSame($state, $this->snapshot());
    }

    /**
     * Allows one complete winner when two reconciliation transactions planned the empty catalog
     */
    public function testCompetingReconciliations(): void
    {
        $other = $this->connection();
        try {
            $loser = $this->console(connection: $other);
            $winner = $this->console(afterPreflight: function () use ($loser): void {
                $this->runConsole($loser, 'apply', 1);
            });
            $this->runConsole($winner, 'apply');
            $this->assertExactPolicy();
            self::assertCount(2, $this->events);
            self::assertInstanceOf(CommandFailedEvent::class, $this->events[0]);
            self::assertInstanceOf(ManagedPolicyReconciled::class, $this->events[1]);
        } finally {
            $other->close();
        }
    }

    /**
     * Supplies protected capabilities including the unchanged Swagger boundary
     *
     * @return iterable<string, array{string}>
     */
    public static function protectedPermissions(): iterable
    {
        $names = ['READ_SWAGGER', 'READ_LOGS', 'EXPORT_LOGS', 'RESTORE_LOG_ARCHIVES', 'DOWNLOAD_LOG_ARCHIVES',
            'READ_INSTALLATION_INFORMATION', 'PREVIEW_PROJECT_CHECKOUTS', 'READ_PROJECT_CHECKOUTS',
            'LINK_PROJECT_CHECKOUTS', 'DESIGNATE_PROJECT_WORKTREES'];
        foreach ($names as $name) {
            yield $name => [$name];
        }
    }

    /**
     * Supplies unmanaged collision kinds
     *
     * @return iterable<array{string}>
     */
    public static function collisions(): iterable
    {
        yield ['name'];
        yield ['identity'];
    }

    /**
     * Supplies independent removal fences
     *
     * @return iterable<array{string}>
     */
    public static function references(): iterable
    {
        yield ['code'];
        yield ['role'];
        yield ['feature'];
        yield ['agent'];
        yield ['user'];
    }

    /**
     * Composes real package buses and handlers on the canonical test connection
     */
    private function console(
        ?ManagedPolicy $policy = null,
        ?Closure $afterPreflight = null,
        ?Connection $connection = null
    ): ManagedPolicyConsole {
        $connection ??= $this->connection;
        $referenceFences = new AuthorizationReferenceFences($connection);
        $permissionRepository = new PostgresPermissionRepository($connection, $referenceFences);
        $roleRepository = new PostgresRoleRepository($connection, $referenceFences);
        $userRepository = new PostgresUserRepository(
            $connection,
            $referenceFences,
            new AuthenticationAuthorityFences($connection)
        );
        $agentRepository = new PostgresAgentRepository($connection, $referenceFences);
        $planner = new ManagedPolicyPlanner($permissionRepository, $roleRepository, $userRepository, $agentRepository);
        $eventDispatcher = $this->createStub(EventDispatcher::class);
        $eventDispatcher->method('trigger')->willReturnCallback(function (Event $event) use ($connection): void {
            self::assertFalse($connection->isTransactionActive(), 'Events follow commit or rollback.');
            $this->events[] = $event;
        });
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturnCallback(function () use ($afterPreflight): DateTimeImmutable {
            $afterPreflight?->__invoke();

            return $this->now();
        });
        $transactionalUnitOfWork = new DbalTransactionalUnitOfWork($connection);
        $commandRouter = new InMemoryCommandRouter();
        $commandRouter->registerHandler(ReconcileManagedPolicy::class, new ReconcileManagedPolicyHandler(
            $permissionRepository,
            $roleRepository,
            $planner,
            new PostgresManagedPolicyUnitOfWork($connection, $transactionalUnitOfWork),
            $eventDispatcher,
            $clock
        ));
        $queryRouter = new InMemoryQueryRouter();
        $queryRouter->registerHandler(PreviewManagedPolicy::class, new PreviewManagedPolicyHandler($planner));

        return new ManagedPolicyConsole(
            $policy ?? (new JsonManagedPolicy())->load(),
            new RoutingQueryBus($queryRouter),
            new RoutingCommandBus($commandRouter)
        );
    }

    /**
     * Observes safe output from the real operation
     *
     * @return array<string, mixed>
     */
    private function runConsole(ManagedPolicyConsole $console, string $operation, int $expectedExit = 0): array
    {
        $output = '';
        $error = '';
        $exit = $console->run([$operation, '--internal'], static function (string $text) use (&$output): void {
            $output .= $text;
        }, static function (string $text) use (&$error): void {
            $error .= $text;
        });
        self::assertSame($expectedExit, $exit, $error);
        if ($exit !== 0) {
            self::assertSame('', $output);
            self::assertSame(ManagedPolicyConsole::FAILURE, $error);

            return [];
        }
        self::assertSame('', $error);

        return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Compares complete installed managed definitions and memberships
     */
    private function assertExactPolicy(): void
    {
        $policy = (new JsonManagedPolicy())->load();
        self::assertCount(42, $this->permissionRepository->getManaged());
        self::assertCount(2, $this->roleRepository->getManaged());
        foreach ($policy->getPermissions() as $definition) {
            $actual = $this->permissionRepository->getById($definition->getId());
            self::assertTrue($actual->isManaged());
            self::assertTrue($actual->getName()->equals($definition->getName()));
            self::assertSame($definition->getTier(), $actual->getTier());
        }
        foreach ($policy->getRoles() as $definition) {
            $actual = $this->roleRepository->getById($definition->getId());
            self::assertTrue($actual->isManaged());
            self::assertTrue($actual->getName()->equals($definition->getName()));
            self::assertEqualsCanonicalizing($definition->getPermissionIds(), $actual->getPermissionIds());
        }
    }

    /**
     * Observes events without assuming callbacks cannot change them
     *
     * @return list<Event>
     */
    private function observedEvents(): array
    {
        return $this->events;
    }

    /**
     * Captures authority including timestamps for rollback and idempotency assertions
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function snapshot(): array
    {
        return [
            'permissions' => $this->connection->fetchAllAssociative('SELECT * FROM permissions ORDER BY id'),
            'roles'       => $this->connection->fetchAllAssociative('SELECT * FROM roles ORDER BY id'),
            'memberships' => $this->connection->fetchAllAssociative(
                'SELECT * FROM role_permissions ORDER BY role_id, permission_id'
            )
        ];
    }

    /**
     * Creates a removable managed fixture outside the installation catalog
     */
    private function obsoletePermission(): Permission
    {
        return Permission::defineManaged(
            PermissionId::generate(),
            PermissionName::fromString('OBSOLETE'),
            PermissionTier::ADMIN_SAFE,
            $this->now()
        );
    }

    /**
     * Supplies a deterministic policy clock
     */
    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-10-11T12:00:00Z');
    }

    /**
     * Opens only the guarded dedicated test database
     */
    private function connection(): Connection
    {
        $url = (string) getenv('TEST_DATABASE_URL');
        $guard = new DatabaseTargetGuard(explode(',', (string) getenv('TEST_DATABASE_ALLOWED_HOST')));
        $expected = $guard->assertConfigured((string) getenv('APP_ENV'), $url);
        $connection = DriverManager::getConnection((new DsnParser(['postgresql' => 'pdo_pgsql']))->parse($url));
        $guard->assertConnected($connection, $expected);

        return $connection;
    }
}
