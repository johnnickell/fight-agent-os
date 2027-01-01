<?php

declare(strict_types=1);

namespace App\Adapter\Console;

use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\Command\BootstrapSuperAdmin;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Class BootstrapSuperAdminCommand
 *
 * Translates explicit trusted-console confirmation without exposing private diagnostics
 */
#[AsCommand(name: 'access:bootstrap:admin', description: 'Prepare the first User as a pending Super Admin')]
final class BootstrapSuperAdminCommand extends Command
{
    public const string USAGE = 'Required: access:bootstrap:admin EMAIL --confirm';

    /**
     * Constructs BootstrapSuperAdminCommand
     */
    public function __construct(
        private readonly SynchronousCommandBus $commandBus,
        private readonly SystemId $systemId
    ) {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Pending Super Admin email')
            ->addOption('confirm', null, InputOption::VALUE_NONE, 'Confirm preparation of the first Super Admin')
            ->setHelp(self::USAGE);
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $error = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        if ($output->isSilent()) {
            return self::INVALID;
        }
        try {
            if (!$input->getOption('confirm')) {
                throw new InvalidArgumentException('Explicit bootstrap confirmation is required.');
            }
            $email = TrustedOperatorInput::email((string) $input->getArgument('email'));
        } catch (Throwable) {
            $error->writeln(self::USAGE, OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);

            return self::INVALID;
        }
        $format = OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET;
        $userId = UserId::generate();
        $output->writeln('Bootstrap User ID: '.$userId->toString(), $format);
        try {
            $this->commandBus->execute(new BootstrapSuperAdmin($this->systemId, $userId, $email));
        } catch (StateConflict) {
            $error->writeln(
                'Super Admin bootstrap refused; first-account setup is closed or blocked. Check the bootstrap runbook.',
                $format
            );

            return self::FAILURE;
        } catch (Throwable) {
            $error->writeln('Bootstrap may have committed. Inspect this attempt before retrying.', $format);

            return self::FAILURE;
        }
        $output->writeln('Pending Super Admin prepared. Delivery is handled separately.', $format);

        return self::SUCCESS;
    }
}
