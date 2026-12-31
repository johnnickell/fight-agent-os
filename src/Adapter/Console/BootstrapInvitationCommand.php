<?php

declare(strict_types=1);

namespace App\Adapter\Console;

use App\Application\Bootstrap\View\BootstrapRecordView;
use App\Domain\Bootstrap\Query\FindBootstrapRecord;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\ResendInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\RetryInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\FindInvitationDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\InvitationDeliveryStatusView;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Class BootstrapInvitationCommand
 *
 * Inspects a retained bootstrap attempt and admits recovery for an exact current generation
 */
#[AsCommand('access:bootstrap:invitation', 'Inspect or recover an invitation for a retained bootstrap User ID')]
final class BootstrapInvitationCommand extends Command
{
    /**
     * Constructs BootstrapInvitationCommand
     */
    public function __construct(
        private readonly QueryBus $queryBus,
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
        $this->addArgument('user-id', InputArgument::REQUIRED, 'Retained bootstrap User ID')
            ->addArgument('operation', InputArgument::OPTIONAL, 'status, deliver, retry, or resend', 'status')
            ->addArgument('delivery-id', InputArgument::OPTIONAL, 'Exact activation delivery ID for recovery')
            ->addOption('internal', null, InputOption::VALUE_NONE, 'Acknowledge trusted local operation')
            ->addOption('confirm', null, InputOption::VALUE_NONE, 'Confirm the selected recovery operation');
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $format = OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET;
        if ($output->isSilent()) {
            return self::INVALID;
        }

        $operation = $input->getArgument('operation');
        $requestedDeliveryId = $input->getArgument('delivery-id');
        if (
            !$input->getOption('internal')
            || !in_array($operation, ['status', 'deliver', 'retry', 'resend'], true)
            || ($operation === 'status' && $requestedDeliveryId !== null)
            || ($operation !== 'status' && ($requestedDeliveryId === null || !$input->getOption('confirm')))
        ) {
            $output->writeln('Use --internal and supply an exact delivery ID and --confirm for recovery.', $format);

            return self::INVALID;
        }

        try {
            $userId = UserId::fromString((string) $input->getArgument('user-id'));
            $deliveryId = null;
            if ($requestedDeliveryId !== null) {
                $deliveryId = ActivationDeliveryId::fromString((string) $requestedDeliveryId);
            }
        } catch (DomainException) {
            $output->writeln('Supply valid User and activation delivery IDs.', $format);

            return self::INVALID;
        }

        try {
            $record = $this->queryBus->fetch(new FindBootstrapRecord($userId));
            if (!$record instanceof BootstrapRecordView || !$record->getUserId()->equals($userId)) {
                $output->writeln('No committed bootstrap record was verified. Escalate before retrying.', $format);

                return self::FAILURE;
            }

            $output->writeln([
                'Bootstrap commit confirmed for User ID: '.$userId->toString(),
                'Original activation delivery ID: '.$record->getOriginalDeliveryId()->toString()
            ], $format);

            $user = $this->queryBus->fetch(new GetUserById($userId));
            $invitation = $this->queryBus->fetch(new FindInvitationDeliveryStatus($userId));
            if (
                !$user instanceof UserView || !$user->getUserId()->equals($userId)
                || !$invitation instanceof InvitationDeliveryStatusView || !$invitation->isBootstrap()
                || !$invitation->getUserId()->equals($userId)
            ) {
                $output->writeln('No current bootstrap invitation was verified.', $format);

                return $deliveryId === null ? self::SUCCESS : self::FAILURE;
            }

            if ($deliveryId === null) {
                $output->writeln([
                    'Current User state: '.$user->getState()->value,
                    'Current activation delivery ID: '.$invitation->getActivationDeliveryId()->toString(),
                    'Current delivery status: '.$invitation->getStatus()->value,
                    'Current expiry: '.$invitation->getExpiresAt()->format(DATE_ATOM)
                ], $format);

                return self::SUCCESS;
            }

            if (
                $user->getState() !== UserState::PENDING_ACTIVATION
                || !$invitation->getActivationDeliveryId()->equals($deliveryId)
            ) {
                throw new StateConflict();
            }

            $this->commandBus->execute(match ($operation) {
                'deliver' => new DeliverUserInvitation($this->systemId, $userId, $deliveryId),
                'retry' => new RetryInvitationDelivery($this->systemId, $userId, $deliveryId),
                'resend' => new ResendInvitationDelivery($this->systemId, $userId, $deliveryId)
            });
        } catch (ResourceNotFound) {
            $output->writeln('No current bootstrap User was found.', $format);

            return $deliveryId === null ? self::SUCCESS : self::FAILURE;
        } catch (StateConflict) {
            $output->writeln('Bootstrap invitation recovery refused. Inspect the current generation.', $format);

            return self::FAILURE;
        } catch (Throwable) {
            $output->writeln(
                'Bootstrap invitation operation interrupted. Inspect this attempt before retrying.',
                $format
            );

            return self::FAILURE;
        }

        $output->writeln(
            'Bootstrap invitation operation completed. Inspect the current generation for status.',
            $format
        );

        return self::SUCCESS;
    }
}
