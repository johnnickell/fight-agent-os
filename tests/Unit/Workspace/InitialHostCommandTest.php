<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use App\Adapter\Console\InitialHostCommand;
use App\Adapter\Console\SafeConsoleApplication;
use App\Application\Workspace\Host\View\HostView;
use App\Application\Workspace\Workspace\View\WorkspaceView;
use App\Domain\Workspace\Host\Command\EnrollInitialHost;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\InitialHostAlreadyExists;
use App\Domain\Workspace\Host\Query\FindInitialHost;
use App\Domain\Workspace\Workspace\Query\FindInitialWorkspace;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Exercises trusted local admission and fresh read recovery
 */
final class InitialHostCommandTest extends TestCase
{
    /**
     * Generates the typed ID before dispatch and prints that ID, not a response replay
     */
    public function testExplicitEnrollment(): void
    {
        $operator = UserId::generate();
        $workspace = new WorkspaceView(WorkspaceId::generate(), new DateTimeImmutable());
        $queryBus = $this->createMock(QueryBus::class);
        $queryBus->expects(self::once())->method('fetch')->with(new FindInitialWorkspace())->willReturn($workspace);
        $created = null;
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::once())->method('execute')->willReturnCallback(
            static function (EnrollInitialHost $command) use ($operator, $workspace, &$created): void {
                self::assertTrue($command->getOperatorId()->equals($operator));
                self::assertSame($workspace->getId(), $command->getWorkspaceId());
                $created = $command->getHostId()->toString();
            }
        );
        $console = new CommandTester(new InitialHostCommand($commandBus, $queryBus));
        self::assertSame(0, $console->execute($this->intent($operator)));
        self::assertSame(['host_id' => $created], json_decode($console->getDisplay(), true));
    }

    /**
     * Reads authoritative state after uncertainty without issuing enrollment
     */
    public function testInspectionIsReadOnly(): void
    {
        $time = new DateTimeImmutable('2026-11-07T12:00:00Z');
        $host = new HostView(HostId::generate(), WorkspaceId::generate(), $time, 1);
        $queryBus = $this->createMock(QueryBus::class);
        $queryBus->expects(self::exactly(2))->method('fetch')->with(new FindInitialHost())
            ->willReturnOnConsecutiveCalls(null, $host);
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::never())->method('execute');
        $console = new CommandTester(new InitialHostCommand($commandBus, $queryBus));
        self::assertSame(0, $console->execute(['--internal' => true]));
        self::assertSame(['host' => null], json_decode($console->getDisplay(), true));
        self::assertSame(0, $console->execute(['--internal' => true]));
        self::assertSame([
            'host_id'      => $host->getId()->toString(),
            'workspace_id' => $host->getWorkspaceId()->toString(),
            'revision'     => 1,
            'enrolled_at'  => '2026-11-07T12:00:00.000000+00:00'
        ], json_decode($console->getDisplay(), true));
    }

    /**
     * Refuses invalid or ambiguous admission without dispatch or private input disclosure
     */
    public function testAdmission(): void
    {
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::never())->method('execute');
        $queryBus = $this->createMock(QueryBus::class);
        $queryBus->expects(self::never())->method('fetch');
        $app = new SafeConsoleApplication();
        $app->setAutoExit(false);
        $app->addCommand(new InitialHostCommand($commandBus, $queryBus));
        foreach (
            [[], ['--internal', '--enroll'], ['--internal', '--operator=private-value'],
                ['--internal', '--enroll', '--operator=private-value'], ['--internal', '--internal'],
                ['--internal', '--unknown=private-value', '-vvv']] as $arguments
        ) {
            $output = new BufferedOutput();
            self::assertSame(2, $app->run(new ArgvInput(['console', 'host:initial', ...$arguments]), $output));
            self::assertStringNotContainsString('private-value', $output->fetch());
        }
    }

    /**
     * Does not implicitly bootstrap a missing Workspace or invent a Host ID
     */
    public function testEnrollmentRequiresWorkspace(): void
    {
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::never())->method('execute');
        $queryBus = $this->createStub(QueryBus::class);
        $queryBus->method('fetch')->willReturn(null);
        $console = new CommandTester(new InitialHostCommand($commandBus, $queryBus));
        self::assertSame(1, $console->execute($this->intent(UserId::generate())));
        self::assertStringContainsString('Bootstrap the initial Workspace', $console->getDisplay());
    }

    /**
     * Keeps slot conflicts, uncertain enrollment and unavailable inspection distinct without leaking errors
     */
    public function testSafeFailure(): void
    {
        $workspace = new WorkspaceView(WorkspaceId::generate(), new DateTimeImmutable());
        $queryBus = $this->createStub(QueryBus::class);
        $queryBus->method('fetch')->willReturn($workspace);
        foreach ([new InitialHostAlreadyExists(), new RuntimeException('private-value')] as $failure) {
            $commandBus = $this->createStub(CommandBus::class);
            $commandBus->method('execute')->willThrowException($failure);
            $console = new CommandTester(new InitialHostCommand($commandBus, $queryBus));
            self::assertSame(1, $console->execute($this->intent(UserId::generate())));
            self::assertStringContainsString(
                $failure instanceof InitialHostAlreadyExists ? 'already exists' : 'uncertain',
                $console->getDisplay()
            );
            self::assertStringNotContainsString('private-value', $console->getDisplay());
        }
        $failingQueryBus = $this->createStub(QueryBus::class);
        $failingQueryBus->method('fetch')->willThrowException(new RuntimeException('private-value'));
        $console = new CommandTester(new InitialHostCommand($this->createStub(CommandBus::class), $failingQueryBus));
        self::assertSame(1, $console->execute(['--internal' => true]));
        self::assertSame("Host enrollment state could not be read.\n", $console->getDisplay());
    }

    /**
     * Supplies explicit trusted local enrollment options
     *
     * @return array<string, bool|string>
     */
    private function intent(UserId $operator): array
    {
        return ['--internal' => true, '--enroll' => true, '--operator' => $operator->toString()];
    }
}
