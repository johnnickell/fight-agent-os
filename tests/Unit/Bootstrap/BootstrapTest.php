<?php

declare(strict_types=1);

namespace Tests\Unit\Bootstrap;

use App\Adapter\Console\BootstrapSuperAdminCommand;
use App\Adapter\Console\SafeConsoleApplication;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\Command\BootstrapSuperAdmin;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\Exception\BootstrapCommitUncertainException;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Protects admission and the exact retained identity for atomic bootstrap
 */
final class BootstrapTest extends TestCase
{
    /**
     * Refuses missing, repeated or malformed input before dispatch
     *
     * @phpstan-param list<string> $options
     */
    #[DataProvider('invalidInputs')]
    public function testInvalidInputDoesNotDispatch(array $options, string $message): void
    {
        $bus = $this->createMock(SynchronousCommandBus::class);
        $bus->expects(self::never())->method('execute');
        $console = new SafeConsoleApplication();
        $console->setAutoExit(false);
        $console->addCommand(new BootstrapSuperAdminCommand($bus, SystemId::generate()));
        $output = new BufferedOutput();

        self::assertSame(2, $console->run(new ArgvInput(['console', 'access:bootstrap:admin', ...$options]), $output));
        $messageOutput = $output->fetch();
        self::assertStringContainsString($message, $messageOutput);
        self::assertStringNotContainsString('fixture@example.test', $messageOutput);
        self::assertStringNotContainsString('private malformed input', $messageOutput);
    }

    /**
     * Supplies refused Console arguments
     *
     * @return iterable<string, array{list<string>, string}>
     */
    public static function invalidInputs(): iterable
    {
        yield 'missing email' => [['--confirm'], 'Invalid console input'];
        yield 'missing confirmation' => [['fixture@example.test'], 'Required:'];
        yield 'extra email' => [['fixture@example.test', 'other@example.test', '--confirm'], 'Invalid console input'];
        yield 'bad email' => [['private malformed input', '--confirm'], 'Required:'];
    }

    /**
     * Keeps the dispatched identity visible even if the transaction result is uncertain
     */
    #[DataProvider('results')]
    public function testCommandResult(string $scenario, int $exit, string $message): void
    {
        $actor = SystemId::generate();
        $bus = $this->createMock(SynchronousCommandBus::class);
        $tester = new CommandTester(new BootstrapSuperAdminCommand($bus, $actor));
        $bus->expects(self::once())->method('execute')->willReturnCallback(
            static function (BootstrapSuperAdmin $command) use ($actor, $scenario, $tester): void {
                self::assertSame($actor, $command->getSystemId());
                self::assertSame('fixture@example.test', $command->getEmail()->canonical());
                self::assertStringContainsString($command->getUserId()->toString(), $tester->getDisplay());
                if ($scenario === 'uncertain') {
                    throw new BootstrapCommitUncertainException($command->getUserId());
                }
                if ($scenario === 'refused') {
                    throw new StateConflict('private-fixture-diagnostic');
                }
            }
        );
        self::assertSame($exit, $tester->execute(
            ['email' => 'Fixture@example.test', '--confirm' => true],
            ['verbosity' => OutputInterface::VERBOSITY_QUIET]
        ));
        self::assertStringContainsString($message, $tester->getDisplay());
        self::assertStringNotContainsString('private-fixture-diagnostic', $tester->getDisplay());
        self::assertStringNotContainsString('fixture@example.test', $tester->getDisplay());
    }

    /**
     * Supplies successful, refused and uncertain transaction results
     *
     * @return iterable<string, array{string, int, string}>
     */
    public static function results(): iterable
    {
        yield 'success' => ['success', 0, 'Pending Super Admin prepared.'];
        yield 'refused' => [
            'refused', 1, 'first-account setup is closed or blocked. Check the bootstrap runbook.'
        ];
        yield 'uncertain' => ['uncertain', 1, 'Bootstrap may have committed. Inspect this attempt before retrying.'];
    }

    /**
     * Refuses to dispatch when the retained User ID would be suppressed
     */
    public function testSilentOutputDoesNotDispatch(): void
    {
        $bus = $this->createMock(SynchronousCommandBus::class);
        $bus->expects(self::never())->method('execute');
        $tester = new CommandTester(new BootstrapSuperAdminCommand($bus, SystemId::generate()));

        self::assertSame(2, $tester->execute(
            ['email' => 'fixture@example.test', '--confirm' => true],
            ['verbosity' => OutputInterface::VERBOSITY_SILENT]
        ));
    }
}
