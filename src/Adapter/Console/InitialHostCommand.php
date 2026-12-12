<?php

declare(strict_types=1);

namespace App\Adapter\Console;

use App\Application\Workspace\Host\View\HostView;
use App\Application\Workspace\Workspace\View\WorkspaceView;
use App\Domain\Workspace\Host\Command\EnrollInitialHost;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\InitialHostAlreadyExists;
use App\Domain\Workspace\Host\Query\FindInitialHost;
use App\Domain\Workspace\Workspace\Query\FindInitialWorkspace;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Class InitialHostCommand
 *
 * Uses the trusted local Console boundary for database-only enrollment and current-state inspection
 */
#[AsCommand(name: 'host:initial', description: 'Inspect or explicitly enroll the installation Host')]
final class InitialHostCommand extends Command
{
    /**
     * Constructs InitialHostCommand
     */
    public function __construct(private readonly CommandBus $commandBus, private readonly QueryBus $queryBus)
    {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $this->addOption('internal', null, InputOption::VALUE_NONE, 'Acknowledge trusted local operation');
        $this->addOption('enroll', null, InputOption::VALUE_NONE, 'Confirm creation of the initial Host identity');
        $this->addOption('operator', null, InputOption::VALUE_REQUIRED, 'Installation operator attribution UUID');
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $error = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $enroll = $input->getOption('enroll') === true;
        $operator = $input->getOption('operator');
        if (
            $input->getOption('internal') !== true || $this->hasRepeatedOptions($input)
            || ($enroll ? !is_string($operator) || !preg_match(
                '/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D',
                $operator
            ) : $operator !== null)
        ) {
            $error->writeln('Use --internal to inspect or --internal --enroll --operator=UUID to enroll.');

            return self::INVALID;
        }
        try {
            if (!$enroll) {
                $host = $this->queryBus->fetch(new FindInitialHost());
                assert($host === null || $host instanceof HostView);
                $this->writeResult($output, $host === null ? ['host' => null] : [
                    'host_id'      => $host->getId()->toString(),
                    'workspace_id' => $host->getWorkspaceId()->toString(),
                    'revision'     => $host->getRevision(),
                    'enrolled_at'  => $host->getEnrolledAt()->format('Y-m-d\TH:i:s.uP')
                ]);

                return self::SUCCESS;
            }
            $workspace = $this->queryBus->fetch(new FindInitialWorkspace());
            if ($workspace === null) {
                $error->writeln('Bootstrap the initial Workspace before enrolling a Host.');

                return self::FAILURE;
            }
            assert($workspace instanceof WorkspaceView);
            $hostId = HostId::generate();
            $this->commandBus->execute(new EnrollInitialHost(
                $hostId,
                $workspace->getId(),
                UserId::fromString($operator)
            ));
            $this->writeResult($output, ['host_id' => $hostId->toString()]);

            return self::SUCCESS;
        } catch (InitialHostAlreadyExists) {
            $error->writeln('The initial Host already exists. Inspect it with host:initial --internal.');
        } catch (Throwable) {
            if ($enroll) {
                $error->writeln('Host enrollment outcome is uncertain. Inspect it with host:initial --internal.');
            } else {
                $error->writeln('Host enrollment state could not be read.');
            }
        }

        return self::FAILURE;
    }

    /**
     * Rejects ambiguous repeated operator and confirmation options
     */
    private function hasRepeatedOptions(InputInterface $input): bool
    {
        if (!$input instanceof ArgvInput) {
            return false;
        }
        $seen = [];
        foreach ($input->getRawTokens() as $token) {
            $option = explode('=', $token, 2)[0];
            if (in_array($option, ['--internal', '--enroll', '--operator'], true)) {
                if (isset($seen[$option])) {
                    return true;
                }
                $seen[$option] = true;
            }
        }

        return false;
    }

    /**
     * Serializes only the typed enrollment view or the entry-generated ID
     *
     * @param OutputInterface               $output
     * @param array<string, int|string|null> $result
     */
    private function writeResult(OutputInterface $output, array $result): void
    {
        $output->writeln(json_encode($result, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
    }
}
