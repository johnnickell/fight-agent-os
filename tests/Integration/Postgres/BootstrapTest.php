<?php

declare(strict_types=1);

namespace Tests\Integration\Postgres;

use App\Adapter\Console\SafeConsoleApplication;
use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Domain\Authorization\InstallationManagedPolicy;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Process\Process;

/**
 * Exercises native bootstrap and exact-generation recovery on guarded PostgreSQL
 */
final class BootstrapTest extends TestCase
{
    private Connection $connection;
    private string|false $previousDeliveryKey;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->previousDeliveryKey = getenv('APP_CREDENTIAL_DELIVERY_KEY');
        putenv('APP_CREDENTIAL_DELIVERY_KEY='.bin2hex(random_bytes(32)));
        $url = (string) getenv('TEST_DATABASE_URL');
        $guard = new DatabaseTargetGuard(explode(',', (string) getenv('TEST_DATABASE_ALLOWED_HOST')));
        $expected = $guard->assertConfigured((string) getenv('APP_ENV'), $url);
        $this->connection = DriverManager::getConnection((new DsnParser([
            'postgres' => 'pdo_pgsql', 'postgresql' => 'pdo_pgsql'
        ]))->parse($url));
        $guard->assertConnected($this->connection, $expected);
        $this->connection->executeStatement(
            'TRUNCATE super_admin_bootstrap, users, roles, permissions, audit_evidence CASCADE'
        );
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        if ($this->previousDeliveryKey === false) {
            putenv('APP_CREDENTIAL_DELIVERY_KEY');
        } else {
            putenv('APP_CREDENTIAL_DELIVERY_KEY='.$this->previousDeliveryKey);
        }
        if (isset($this->connection)) {
            $this->connection->executeStatement('TRUNCATE super_admin_bootstrap, users, roles, permissions CASCADE');
            $this->connection->close();
        }
    }

    /**
     * Keeps bootstrap closed on an empty database fenced by restore
     */
    public function testRestoreFenceRefusesBootstrapOnEmptyDatabase(): void
    {
        $name = $this->connection->fetchOne('SELECT current_database()');
        self::assertIsString($name);
        $database = $this->connection->quoteIdentifier($name);
        $this->connection->executeStatement(
            "COMMENT ON DATABASE $database IS 'Fight Agent OS: bootstrap blocked by restore'"
        );
        try {
            $process = $this->bootstrap('restored@example.test');
            self::assertSame(1, $process->getExitCode());
            self::assertStringContainsString('bootstrap refused', $process->getErrorOutput());
            foreach (['super_admin_bootstrap', 'activation_grants', 'users', 'roles', 'permissions'] as $table) {
                self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM '.$table));
            }
        } finally {
            $this->connection->executeStatement("COMMENT ON DATABASE $database IS NULL");
        }
    }

    /**
     * Confirms exact pending state and defers delivery through the native Console
     */
    public function testNativeBootstrapClosesPermanentlyAndDeliversAfterCommit(): void
    {
        $first = $this->bootstrap('first@example.test');
        self::assertSame(0, $first->getExitCode(), $first->getErrorOutput());
        self::assertStringContainsString('Pending Super Admin prepared.', $first->getOutput());
        self::assertStringNotContainsString('first@example.test', $first->getOutput());
        $row = $this->connection->fetchAssociative('SELECT * FROM super_admin_bootstrap');
        self::assertIsArray($row);
        self::assertSame(SystemId::generate()->toString(), $row['system_id']);
        self::assertStringContainsString((string) $row['user_id'], $first->getOutput());
        self::assertSame('pending_activation', $this->connection->fetchOne('SELECT state FROM users'));
        self::assertNull($this->connection->fetchOne('SELECT password_hash FROM users'));
        self::assertEqualsCanonicalizing(
            [InstallationManagedPolicy::USER_ROLE_ID, InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID],
            $this->connection->fetchFirstColumn('SELECT role_id FROM user_role_assignments')
        );
        self::assertSame('pending', $this->connection->fetchOne('SELECT delivery_status FROM activation_grants'));
        self::assertSame(
            $row['activation_delivery_id'],
            $this->connection->fetchOne('SELECT delivery_id FROM activation_grants WHERE bootstrap')
        );
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM audit_evidence'));
        $beforeRetry = $this->bootstrap('second@example.test');
        self::assertSame(1, $beforeRetry->getExitCode());
        self::assertStringContainsString('bootstrap refused', $beforeRetry->getErrorOutput());
        self::assertStringNotContainsString('second@example.test', $beforeRetry->getErrorOutput());
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM users'));

        $container = require dirname(__DIR__, 3).'/config/services.php';
        $container->set(Connection::class, fn(): Connection => $this->connection);
        $observed = [];
        $provider = $this->createMock(CredentialDeliveryProvider::class);
        $provider->expects(self::exactly(2))->method('deliver')->willReturnCallback(
            function () use (&$observed): CredentialDeliveryOutcome {
                $observed[] = [
                    $this->connection->isTransactionActive(),
                    (int) $this->connection->fetchOne('SELECT count(*) FROM super_admin_bootstrap'),
                    $this->connection->fetchOne(
                        "SELECT delivery_id FROM activation_grants WHERE delivery_status = 'claimed'"
                    )
                ];

                return CredentialDeliveryOutcome::PERMANENT_FAILURE;
            }
        );
        $container->set(CredentialDeliveryProvider::class, static fn(): CredentialDeliveryProvider => $provider);
        $console = new ApplicationTester($container->get(SafeConsoleApplication::class));
        $target = (string) $row['user_id'];
        $delivery = (string) $row['activation_delivery_id'];
        $input = ['command' => 'access:bootstrap:invitation', 'user-id' => $target];
        self::assertSame(0, $console->run([
            'command'    => 'credential:delivery',
            'operation'  => 'run',
            '--internal' => true
        ]), $console->getDisplay());
        self::assertSame([[false, 1, $delivery]], $observed);
        self::assertSame(
            'permanent_failure',
            $this->connection->fetchOne('SELECT delivery_status FROM activation_grants')
        );

        $recovery = $input + ['operation' => 'resend', '--confirm' => true];
        self::assertSame(1, $console->run($recovery + ['delivery-id' => ActivationDeliveryId::generate()->toString()]));
        self::assertStringContainsString('recovery refused', $console->getDisplay());
        self::assertSame(0, $console->run($recovery + ['delivery-id' => $delivery]));
        self::assertSame(1, $console->run($recovery + ['delivery-id' => $delivery]));
        self::assertSame(0, $console->run($input));
        self::assertStringContainsString('Original activation delivery ID: '.$delivery, $console->getDisplay());
        $successor = $this->connection->fetchOne(
            'SELECT delivery_id FROM activation_grants WHERE generation = 1 AND bootstrap'
        );
        self::assertIsString($successor);
        self::assertNotSame($delivery, $successor);
        self::assertSame([[false, 1, $delivery], [false, 1, $successor]], $observed);
        self::assertStringContainsString('Current activation delivery ID: '.$successor, $console->getDisplay());

        $this->connection->executeStatement('DELETE FROM users');
        self::assertSame($row, $this->connection->fetchAssociative('SELECT * FROM super_admin_bootstrap'));
        self::assertSame(0, $console->run($input));
        self::assertStringContainsString('Original activation delivery ID: '.$delivery, $console->getDisplay());
        self::assertStringNotContainsString('Current activation delivery ID:', $console->getDisplay());
        self::assertSame(1, $this->bootstrap('third@example.test')->getExitCode());
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM users'));
    }

    /**
     * Refuses bootstrap for an existing elevated User even without a bootstrap record
     */
    public function testExistingSuperAdminRefusesBootstrap(): void
    {
        $first = $this->bootstrap('existing@example.test');
        self::assertSame(0, $first->getExitCode(), $first->getErrorOutput());
        $this->connection->executeStatement('TRUNCATE super_admin_bootstrap, activation_grants');

        $second = $this->bootstrap('other@example.test');
        self::assertSame(1, $second->getExitCode());
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM super_admin_bootstrap'));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM users'));
    }

    /**
     * Closes first-account setup when one ordinary User already exists, even for a different email
     */
    public function testOrdinaryUserClosesBootstrapWithoutWrites(): void
    {
        $user = $this->connection->transactional(fn(): User => $this->addOrdinaryUser());

        $this->assertBootstrapRefusedWithoutWrites($this->bootstrap('candidate@example.test'), $user);
    }

    /**
     * Waits for ordinary User creation to commit before deciding first-account eligibility
     */
    public function testConcurrentOrdinaryUserClosesBootstrapWithoutWrites(): void
    {
        $observer = DriverManager::getConnection($this->connection->getParams());
        $applicationName = 'bootstrap-test-'.bin2hex(random_bytes(8));
        $process = $this->bootstrapProcess('candidate@example.test');
        $process->setTimeout(15);

        $this->connection->beginTransaction();
        try {
            $user = $this->addOrdinaryUser();
            $writerPid = (int) $this->connection->fetchOne('SELECT pg_backend_pid()');
            $process->start(env: ['PGAPPNAME' => $applicationName]);
            $deadline = microtime(true) + 5;
            do {
                $blocked = $observer->fetchOne(<<<'SQL'
SELECT EXISTS (
    SELECT 1 FROM pg_stat_activity
    WHERE datname = current_database() AND application_name = ? AND ? = ANY(pg_blocking_pids(pid))
)
SQL, [$applicationName, $writerPid]);
                if (!$blocked) {
                    usleep(10000);
                }
            } while (!$blocked && $process->isRunning() && microtime(true) < $deadline);
            self::assertTrue($blocked, 'Native bootstrap must wait for the uncommitted ordinary User creation.');

            $this->connection->commit();
            $process->wait();
            $this->assertBootstrapRefusedWithoutWrites($process, $user);
        } finally {
            $process->stop(0);
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            $observer->close();
        }
    }

    /**
     * Adds a User without bootstrap Roles through the configured repository
     */
    private function addOrdinaryUser(): User
    {
        $container = require dirname(__DIR__, 3).'/config/services.php';
        $container->set(Connection::class, fn(): Connection => $this->connection);
        $email = EmailAddress::fromString('existing@example.test');
        $user = User::invite(UserId::generate(), $email, new DateTimeImmutable());
        $container->get(UserRepository::class)->add($user);

        return $user;
    }

    /**
     * Checks that the ordinary User is the only durable effect
     */
    private function assertBootstrapRefusedWithoutWrites(Process $process, User $user): void
    {
        self::assertSame(1, $process->getExitCode(), $process->getErrorOutput());
        self::assertStringContainsString('first-account setup is closed or blocked', $process->getErrorOutput());
        self::assertSame([$user->getId()->toString()], $this->connection->fetchFirstColumn('SELECT id FROM users'));
        $tables = [
            'super_admin_bootstrap', 'activation_grants', 'roles', 'permissions', 'role_permissions',
            'user_role_assignments', 'audit_evidence'
        ];
        foreach ($tables as $table) {
            self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM '.$table), $table);
        }
    }

    /**
     * Launches the actual Console against the guarded fixture database
     */
    private function bootstrap(string $email): Process
    {
        $process = $this->bootstrapProcess($email);
        $process->run();

        return $process;
    }

    /**
     * Prepares the native Console process for the guarded PostgreSQL target
     */
    private function bootstrapProcess(string $email): Process
    {
        return new Process(
            [PHP_BINARY, dirname(__DIR__, 3).'/scripts/console.php', 'access:bootstrap:admin', $email, '--confirm'],
            env: [
                'APP_ENV'                     => 'test',
                'DATABASE_URL'                => (string) getenv('TEST_DATABASE_URL'),
                'APP_CREDENTIAL_DELIVERY_KEY' => (string) getenv('APP_CREDENTIAL_DELIVERY_KEY'),
                'APP_ACCESS_TOKEN_CONFIG'     => (string) getenv('APP_ACCESS_TOKEN_CONFIG'),
                'APP_CSRF_MAC_KEY'            => (string) getenv('APP_CSRF_MAC_KEY'),
                'APP_BROWSER_ORIGIN'          => (string) getenv('APP_BROWSER_ORIGIN')
            ]
        );
    }
}
