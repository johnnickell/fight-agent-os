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
use Symfony\Component\Console\Input\ArgvInput;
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
#[AsCommand(name: 'access:bootstrap:admin', description: 'Bootstrap the first Super Admin when none exists')]
final class BootstrapSuperAdminCommand extends Command
{
    public const string USAGE = 'Required: --internal --confirm-bootstrap --email=EMAIL';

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
        $this->addOption('internal', null, InputOption::VALUE_NONE, 'Acknowledge trusted local operation');
        $this->addOption(
            'confirm-bootstrap',
            null,
            InputOption::VALUE_NONE,
            'Confirm preparation of the first Super Admin'
        );
        $this->addOption('email', null, InputOption::VALUE_REQUIRED, 'Pending Super Admin email');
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
            if (!$input->getOption('internal') || !$input->getOption('confirm-bootstrap') || $this->repeated($input)) {
                throw new InvalidArgumentException('Explicit bootstrap confirmation is required.');
            }
            $email = TrustedOperatorInput::email((string) $input->getOption('email'));
        } catch (Throwable) {
            $error->writeln(self::USAGE, OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);

            return self::INVALID;
        }
        $format = OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET;
        try {
            $userId = UserId::generate();
        } catch (Throwable) {
            $error->writeln('Could not allocate a bootstrap User ID. Bootstrap was not dispatched.', $format);

            return self::FAILURE;
        }
        $output->writeln('Bootstrap User ID: '.$userId->toString(), $format);
        try {
            $this->commandBus->execute(new BootstrapSuperAdmin($this->systemId, $userId, $email));
        } catch (StateConflict) {
            $error->writeln(
                'Super Admin bootstrap refused. Check installation eligibility and the managed catalog.',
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

    /**
     * Rejects ambiguous repeated confirmation and identity options
     */
    private function repeated(InputInterface $input): bool
    {
        if (!$input instanceof ArgvInput) {
            return false;
        }
        $seen = [];
        foreach ($input->getRawTokens() as $token) {
            $option = explode('=', $token, 2)[0];
            if (!in_array($option, ['--internal', '--confirm-bootstrap', '--email'], true)) {
                continue;
            }
            if (isset($seen[$option])) {
                return true;
            }
            $seen[$option] = true;
        }

        return false;
    }
}
