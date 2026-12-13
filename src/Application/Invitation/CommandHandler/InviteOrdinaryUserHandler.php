<?php

declare(strict_types=1);

namespace App\Application\Invitation\CommandHandler;

use App\Application\Authorization\IncompleteMembership;
use App\Application\Authorization\InstallationAssignmentPolicy;
use App\Domain\Authorization\InstallationManagedPolicy;
use App\Domain\Authorization\MembershipEvidenceRepository;
use App\Domain\Authorization\MembershipProgress;
use App\Domain\Authorization\MembershipState;
use App\Domain\Authorization\OperatorMembershipEvidence;
use App\Domain\Authorization\TrustedOperator;
use App\Domain\Invitation\Command\InviteOrdinaryUser;
use App\Domain\Messaging\RedactedCommandAttempt;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\Command\AssignRoleToUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use Fight\Common\Domain\Value\Identifier\Uuid;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use InvalidArgumentException;
use LogicException;
use Throwable;

/**
 * Class InviteOrdinaryUserHandler
 *
 * Invites an ordinary user through separate origin, assignment and evidence commits
 */
final readonly class InviteOrdinaryUserHandler implements CommandHandler
{
    /**
     * Constructs InviteOrdinaryUserHandler
     */
    public function __construct(
        private CommandBus $commandBus,
        private InstallationAssignmentPolicy $assignmentPolicy,
        private MembershipProgress $membershipProgress,
        private TransactionalUnitOfWork $transactionalUnitOfWork,
        private MembershipEvidenceRepository $membershipEvidenceRepository,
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
     * Issues an invitation and reconciles its independently committed steps
     */
    private function invite(UserId $userId, EmailAddress $email, TrustedOperator $operator, Uuid $invocationId): void
    {
        $systemId = SystemId::generate();
        $roleId = RoleId::fromString(InstallationManagedPolicy::USER_ROLE_ID);
        $evidence = OperatorMembershipEvidence::membershipConfirmed($operator, $userId, $roleId, $invocationId);
        try {
            $this->assignmentPolicy->requireInstallation();
            $this->commandBus->execute(new InvitePendingUser($systemId, $userId, $email));
            $this->assignmentPolicy->requireEligibleAssignment($userId, $roleId);
            $this->commandBus->execute(new AssignRoleToUser($systemId, $userId, $roleId));
            $user = $this->assignmentPolicy->requireUser($userId);
            if (
                $user->getEmail()->toString() !== $email->toString()
                || $user->getState() !== UserState::PENDING_ACTIVATION
                || array_map(static fn(RoleId $id): string => $id->toString(), $user->getRoleIds()) !== [
                    InstallationManagedPolicy::USER_ROLE_ID
                ]
            ) {
                throw new LogicException('The ordinary invitation outcome was not established.');
            }
            $this->transactionalUnitOfWork->commitTransactional(
                fn() => $this->membershipEvidenceRepository->add($evidence)
            );

            return;
        } catch (Throwable) {
            // Earlier package commits can survive any later failure.
        }
        try {
            $state = $this->membershipProgress->inspect($evidence, $email);
        } catch (Throwable) {
            $state = new MembershipState();
        }
        if (!$state->isComplete()) {
            throw new IncompleteMembership($state);
        }
    }
}
