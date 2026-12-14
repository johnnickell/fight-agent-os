<?php

declare(strict_types=1);

namespace App\Adapter\Console;

use App\Application\Bootstrap\IncompleteBootstrap;
use App\Domain\Bootstrap\BootstrapProgress;
use App\Domain\Bootstrap\Command\BootstrapSuperAdmin;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Messaging\Command\CommandBus;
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
#[AsCommand(name: 'user:bootstrap-super-admin', description: 'Bootstrap the first Super Admin when none exists')]
final class BootstrapSuperAdminCommand extends Command
{
    public const string USAGE = 'Required: --internal --confirm-bootstrap --operator=UUID --email=EMAIL';

    /**
     * Constructs BootstrapSuperAdminCommand
     */
    public function __construct(
        private readonly CommandBus $commandBus,
        private readonly BootstrapProgress $bootstrapProgress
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
            'Confirm initial elevation and independently committed steps'
        );
        $this->addOption('operator', null, InputOption::VALUE_REQUIRED, 'Enrolled operator UUID');
        $this->addOption('email', null, InputOption::VALUE_REQUIRED, 'Pending Super Admin email');
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $error = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        try {
            if (!$input->getOption('internal') || !$input->getOption('confirm-bootstrap') || $this->repeated($input)) {
                throw new InvalidArgumentException('Explicit bootstrap confirmation is required.');
            }
            $operator = TrustedOperatorInput::operator((string) $input->getOption('operator'), 'bootstrap');
            $email = TrustedOperatorInput::email((string) $input->getOption('email'));
        } catch (Throwable) {
            $error->writeln(self::USAGE, OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);

            return self::INVALID;
        }
        try {
            $userId = UserId::generate();
            try {
                $this->commandBus->execute(new BootstrapSuperAdmin($operator, $email, $userId));
                $state = $this->bootstrapProgress->inspect($userId, $email, $operator);
            } catch (IncompleteBootstrap $failure) {
                $state = $failure->state();
            }
            $result = [
                'status'     => $state->isComplete() ? 'bootstrap_complete' : 'partial_or_uncertain',
                'admission'  => $state->admission(),
                'invitation' => $state->invitation(),
                'assignment' => $state->assignment(),
                'audit'      => $state->audit()
            ];
            if ($state->invitation() === 'confirmed') {
                $result['user_id'] = $userId->toString();
            }
            if (!$state->isComplete()) {
                $result['recovery'] = 'Inspect state; retry only without a Super Admin. Email conflicts stay failures.';
                $error->writeln(
                    json_encode($result, JSON_THROW_ON_ERROR),
                    OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET
                );

                return self::FAILURE;
            }
            $output->writeln(json_encode($result, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);

            return self::SUCCESS;
        } catch (Throwable) {
            $error->writeln(
                'Bootstrap outcome is uncertain; inspect trusted state before another manual attempt.',
                OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET
            );

            return self::FAILURE;
        }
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
            if (!in_array($option, ['--internal', '--confirm-bootstrap', '--operator', '--email'], true)) {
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
