<?php

declare(strict_types=1);

namespace Tests\Unit\Bootstrap;

use App\Adapter\Console\BootstrapInvitationCommand;
use App\Adapter\Console\SafeConsoleApplication;
use App\Application\Bootstrap\View\BootstrapRecordView;
use App\Domain\Bootstrap\Query\FindBootstrapRecord;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\ResendInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\RetryInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\FindInvitationDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\InvitationDeliveryStatusView;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Messaging\Command\Command;
use Fight\Common\Domain\Messaging\Query\Query;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Protects trusted admission and exact bootstrap recovery targets
 */
final class BootstrapInvitationTest extends TestCase
{
    /**
     * Rejects the removed inspection flag with safe guidance for the intended command
     */
    public function testRemovedInspectionFlagPointsToCommandHelp(): void
    {
        $queryBus = $this->createMock(QueryBus::class);
        $queryBus->expects(self::never())->method('fetch');
        $commandBus = $this->createMock(SynchronousCommandBus::class);
        $commandBus->expects(self::never())->method('execute');
        $application = new SafeConsoleApplication();
        $application->setAutoExit(false);
        $application->addCommand(new BootstrapInvitationCommand($queryBus, $commandBus, SystemId::generate()));
        $userId = UserId::generate()->toString();
        $input = new ArgvInput(['console', 'access:bootstrap:invitation', $userId, '--internal']);
        $output = new BufferedOutput();

        self::assertSame(2, $application->run($input, $output));
        self::assertSame('Invalid console input; use ./bin/console help <command>.'."\n", $output->fetch());
    }

    /**
     * Refuses invalid recovery requests before any dispatch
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
        $deliveryId = ActivationDeliveryId::generate()->toString();
        yield 'missing delivery ID' => [
            ['operation' => 'retry', '--confirm' => true],
            OutputInterface::VERBOSITY_NORMAL,
            'Use retry or resend'
        ];
        yield 'missing confirmation' => [
            ['operation' => 'retry', 'delivery-id' => $deliveryId],
            OutputInterface::VERBOSITY_NORMAL,
            'Use retry or resend'
        ];
        yield 'worker-only delivery' => [
            ['operation' => 'deliver', 'delivery-id' => $deliveryId, '--confirm' => true],
            OutputInterface::VERBOSITY_NORMAL,
            'Use retry or resend'
        ];
        yield 'invalid delivery ID' => [
            ['operation' => 'resend', 'delivery-id' => 'invalid', '--confirm' => true],
            OutputInterface::VERBOSITY_NORMAL,
            'Supply valid'
        ];
        yield 'silent request' => [[], OutputInterface::VERBOSITY_SILENT, ''];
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
        $record = match ($scenario) {
            'missing evidence' => null,
            'different evidence User' => new BootstrapRecordView(UserId::generate(), $original),
            default => new BootstrapRecordView($user, $original)
        };
        $reads = [FindBootstrapRecord::class];
        if ($record !== null && $record->getUserId()->equals($user)) {
            $reads[] = GetUserById::class;
            if ($scenario !== 'missing User') {
                $reads[] = FindInvitationDeliveryStatus::class;
            }
        }
        $queryBus = $this->createMock(QueryBus::class);
        $index = 0;
        $queryBus->expects(self::exactly(count($reads)))->method('fetch')->willReturnCallback(
            static function (Query $query) use (&$index, $reads, $record, $view, $status, $scenario, $user): mixed {
                self::assertInstanceOf($reads[$index++], $query);
                self::assertSame($user->toString(), $query->toArray()['user_id']);

                return match ($query::class) {
                    FindBootstrapRecord::class => $record,
                    GetUserById::class => $scenario === 'missing User' ? throw new ResourceNotFound() : $view,
                    FindInvitationDeliveryStatus::class => $status
                };
            }
        );
        $commandBus = $this->createMock(SynchronousCommandBus::class);
        if ($expectedCommand === null) {
            $commandBus->expects(self::never())->method('execute');
        } else {
            $commandBus->expects(self::once())->method('execute')->with(self::callback(
                static function (Command $command) use ($expectedCommand, $user, $current): bool {
                    self::assertInstanceOf($expectedCommand, $command);
                    $payload = $command->toArray();
                    self::assertSame($user->toString(), $payload['user_id']);
                    self::assertSame($current->toString(), $payload['expected_activation_delivery_id']);

                    return true;
                }
            ));
        }
        $tester = new CommandTester(new BootstrapInvitationCommand(
            $queryBus,
            $commandBus,
            SystemId::generate()
        ));
        $inputs = ['user-id' => $user->toString()];
        if ($operation !== 'status') {
            $inputs['operation'] = $operation;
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
        yield ['different evidence User', 'status', null, 1, 'No committed bootstrap record'];
        yield ['missing User', 'status', null, 0, 'No current bootstrap User'];
        yield ['ordinary', 'status', null, 0, 'No current bootstrap invitation'];
        yield ['old delivery', 'resend', null, 1, 'recovery refused'];
        yield ['active', 'retry', null, 1, 'recovery refused'];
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
            SystemId::generate()
        ));

        self::assertSame(1, $tester->execute(['user-id' => UserId::generate()->toString()]));
        self::assertStringContainsString('Inspect this attempt', $tester->getDisplay());
        self::assertStringNotContainsString('private diagnostic', $tester->getDisplay());
    }
}
