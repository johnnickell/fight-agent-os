<?php

declare(strict_types=1);

namespace Tests\Unit\Bootstrap;

use App\Adapter\Console\BootstrapInvitationCommand;
use App\Adapter\Persistence\Bootstrap\PostgresBootstrapEvidenceRepository;
use App\Adapter\Persistence\Locking\AuthorizationReferenceFences;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\ResendInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\RetryInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\InvitationDeliveryStatusView;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Messaging\Command\Command;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Protects trusted admission and exact bootstrap recovery targets
 */
final class BootstrapInvitationTest extends TestCase
{
    /**
     * Refuses requests without local admission, confirmation or valid identifiers before any dispatch
     *
     * @phpstan-param array<string, bool|string> $inputs
     */
    #[DataProvider('unadmitted')]
    public function testRefusesUnadmittedRequest(array $inputs, int $verbosity, string $expected): void
    {
        $queryBus = $this->createMock(QueryBus::class);
        $queryBus->expects(self::never())->method('fetch');
        $commandBus = $this->createMock(SynchronousCommandBus::class);
        $commandBus->expects(self::never())->method('execute');
        $tester = new CommandTester(new BootstrapInvitationCommand(
            $queryBus,
            $commandBus,
            $this->repository(false),
            SystemId::generate()
        ));

        self::assertSame(2, $tester->execute(['user-id' => UserId::generate()->toString()] + $inputs, [
            'verbosity' => $verbosity
        ]));
        self::assertStringContainsString($expected, $tester->getDisplay());
    }

    /**
     * Supplies denied local invocations
     *
     * @return iterable<string, array{array<string, bool|string>, int, string}>
     */
    public static function unadmitted(): iterable
    {
        yield 'missing local admission' => [[], OutputInterface::VERBOSITY_NORMAL, 'Use --internal'];
        yield 'missing confirmation' => [
            ['--internal' => true, 'operation' => 'retry'],
            OutputInterface::VERBOSITY_NORMAL,
            'Use --internal'
        ];
        yield 'invalid delivery ID' => [
            ['--internal' => true, 'operation' => 'resend', 'delivery-id' => 'invalid', '--confirm' => true],
            OutputInterface::VERBOSITY_NORMAL,
            'Supply valid'
        ];
        yield 'silent request' => [
            ['--internal' => true, 'operation' => 'status'],
            OutputInterface::VERBOSITY_SILENT,
            ''
        ];
    }

    /**
     * Requires the retained attempt and its exact current marked generation for delivery operations
     *
     * @phpstan-param class-string<Command>|null $expectedCommand
     */
    #[DataProvider('operations')]
    public function testRecoveryTargetsTheVerifiedGeneration(
        string $scenario,
        string $operation,
        ?string $expectedCommand,
        int $exit,
        string $message
    ): void {
        $user = UserId::generate();
        $original = ActivationDeliveryId::generate();
        $current = ActivationDeliveryId::generate();
        $now = new DateTimeImmutable();
        $view = new UserView(
            $user,
            EmailAddress::fromString('fixture@example.test'),
            $scenario === 'active' ? UserState::ACTIVE : UserState::PENDING_ACTIVATION,
            [],
            $now,
            $now
        );
        $status = new InvitationDeliveryStatusView(
            $user,
            CredentialDeliveryStatus::PERMANENT_FAILURE,
            $now->modify('+1 day'),
            $current,
            ActivationOrigin::PRIVATE_INVITATION,
            $scenario !== 'ordinary'
        );
        $queryBus = $this->createMock(QueryBus::class);
        if ($scenario === 'missing evidence') {
            $queryBus->expects(self::never())->method('fetch');
        } elseif ($scenario === 'missing User') {
            $queryBus->expects(self::once())->method('fetch')->willThrowException(new ResourceNotFound());
        } else {
            $queryBus->expects(self::exactly(2))->method('fetch')->willReturnOnConsecutiveCalls($view, $status);
        }
        $commandBus = $this->createMock(SynchronousCommandBus::class);
        if ($expectedCommand === null) {
            $commandBus->expects(self::never())->method('execute');
        } else {
            $commandBus->expects(self::once())->method('execute')->with(self::callback(
                static function (Command $command) use ($expectedCommand, $user, $current): bool {
                    self::assertInstanceOf($expectedCommand, $command);
                    $payload = $command->toArray();
                    self::assertSame($user->toString(), $payload['user_id']);
                    $deliveryId = $payload['expected_activation_delivery_id'] ?? $payload['activation_delivery_id'];
                    self::assertSame($current->toString(), $deliveryId);

                    return true;
                }
            ));
        }
        $tester = new CommandTester(new BootstrapInvitationCommand(
            $queryBus,
            $commandBus,
            $this->repository($scenario === 'missing evidence' ? false : $original->toString()),
            SystemId::generate()
        ));
        $inputs = ['user-id' => $user->toString(), '--internal' => true, 'operation' => $operation];
        if ($operation !== 'status') {
            $inputs['--confirm'] = true;
            $inputs['delivery-id'] = $scenario === 'old delivery' ? $original->toString() : $current->toString();
        }
        self::assertSame($exit, $tester->execute($inputs));
        self::assertStringContainsString($message, $tester->getDisplay());
        self::assertStringNotContainsString('fixture@example.test', $tester->getDisplay());
    }

    /**
     * Supplies observed current-state and recovery outcomes
     *
     * @return iterable<array{string, string, class-string<Command>|null, int, string}>
     */
    public static function operations(): iterable
    {
        yield ['current', 'status', null, 0, 'Current delivery status: permanent_failure'];
        yield ['missing evidence', 'status', null, 1, 'No committed bootstrap record'];
        yield ['missing User', 'status', null, 0, 'No current bootstrap User'];
        yield ['ordinary', 'status', null, 0, 'No current bootstrap invitation'];
        yield ['old delivery', 'resend', null, 1, 'recovery refused'];
        yield ['active', 'retry', null, 1, 'recovery refused'];
        yield ['current', 'deliver', DeliverUserInvitation::class, 0, 'operation completed'];
        yield ['current', 'retry', RetryInvitationDelivery::class, 0, 'operation completed'];
        yield ['current', 'resend', ResendInvitationDelivery::class, 0, 'operation completed'];
    }

    /**
     * Keeps unexpected read diagnostics out of output and directs inspection of the same attempt
     */
    public function testReadFailureRemainsUncertain(): void
    {
        $queryBus = $this->createStub(QueryBus::class);
        $queryBus->method('fetch')->willThrowException(new RuntimeException('private diagnostic'));
        $tester = new CommandTester(new BootstrapInvitationCommand(
            $queryBus,
            $this->createStub(SynchronousCommandBus::class),
            $this->repository(ActivationDeliveryId::generate()->toString()),
            SystemId::generate()
        ));

        self::assertSame(1, $tester->execute(['user-id' => UserId::generate()->toString(), '--internal' => true]));
        self::assertStringContainsString('Inspect this attempt', $tester->getDisplay());
        self::assertStringNotContainsString('private diagnostic', $tester->getDisplay());
    }

    /**
     * Supplies guarded fixture evidence without a database
     */
    private function repository(string|false $delivery): PostgresBootstrapEvidenceRepository
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('transactional')->willReturnCallback(static fn(\Closure $read): mixed => $read());
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('fetchOne')->willReturnOnConsecutiveCalls('read committed', $delivery);

        return new PostgresBootstrapEvidenceRepository(
            $connection,
            new AuthorizationReferenceFences($connection),
            RoleId::generate()
        );
    }
}
