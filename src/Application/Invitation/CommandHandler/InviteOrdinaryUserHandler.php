<?php

declare(strict_types=1);

namespace App\Application\Invitation\CommandHandler;

use App\Application\Authorization\IncompleteMembership;
use App\Application\Authorization\InstallationAssignmentPolicy;
use App\Domain\Authorization\MembershipState;
use App\Domain\Authorization\TrustedOperator;
use App\Domain\Invitation\Command\InviteOrdinaryUser;
use App\Domain\Invitation\InvitationAttributionRepository;
use App\Domain\Invitation\OperatorInvitationAttribution;
use App\Domain\Messaging\RedactedCommandAttempt;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use Fight\Common\Domain\Value\Identifier\Uuid;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use InvalidArgumentException;
use Throwable;

/**
 * Class InviteOrdinaryUserHandler
 *
 * Records an ordinary invitation and independent trusted operator attribution
 */
final readonly class InviteOrdinaryUserHandler implements CommandHandler
{
    /**
     * Constructs InviteOrdinaryUserHandler
     */
    public function __construct(
        private CommandBus $commandBus,
        private InstallationAssignmentPolicy $assignmentPolicy,
        private TransactionalUnitOfWork $transactionalUnitOfWork,
        private InvitationAttributionRepository $invitationAttributionRepository,
        private EventDispatcher $eventDispatcher
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function commandRegistration(): string
    {
        return InviteOrdinaryUser::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        /** @var InviteOrdinaryUser $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== InviteOrdinaryUser::class) {
            throw new InvalidArgumentException('Unexpected ordinary invitation command.');
        }
        $userId = $command->getUserId();
        $email = $command->getEmail();
        $operator = $command->getOperator();
        $invocationId = $command->getInvocationId();
        try {
            $this->invite($userId, $email, $operator, $invocationId);
        } catch (Throwable $failure) {
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent(
                    new RedactedCommandAttempt('invite_ordinary_user'),
                    'Ordinary invitation incomplete.'
                ));
            } catch (Throwable) {
                // Failure reporting must not replace the original error.
            }
            throw $failure;
        }
    }

    /**
     * Records the package invitation before attributing the trusted invocation
     */
    private function invite(UserId $userId, EmailAddress $email, TrustedOperator $operator, Uuid $invocationId): void
    {
        $systemId = SystemId::generate();
        $attribution = new OperatorInvitationAttribution($operator, $userId, $invocationId);
        $this->assignmentPolicy->requireInstallation();
        try {
            $this->commandBus->execute(new InvitePendingUser($systemId, $userId, $email));
        } catch (Throwable) {
            throw new IncompleteMembership(new MembershipState($userId));
        }
        try {
            $this->transactionalUnitOfWork->commitTransactional(
                fn() => $this->invitationAttributionRepository->add($attribution)
            );
        } catch (Throwable) {
            throw new IncompleteMembership(new MembershipState($userId, 'confirmed'));
        }
    }
}
