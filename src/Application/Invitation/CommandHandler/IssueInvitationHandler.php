<?php

declare(strict_types=1);

namespace App\Application\Invitation\CommandHandler;

use App\Application\Invitation\Failure\IncompleteInvitation;
use App\Application\Invitation\View\InvitationIssuanceView;
use App\Domain\Authorization\InstallationManagedPolicy;
use App\Domain\Authorization\MembershipEvidenceRepository;
use App\Domain\Invitation\Command\IssueInvitation;
use App\Domain\Invitation\InvitationRoleEvidence;
use App\Domain\Messaging\RedactedCommandAttempt;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\FindInvitationDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\InvitationDeliveryStatusView;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\CredentialDeliveryAbsent;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\Command\AssignRoleToUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\Exception\DuplicateEmailException;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use InvalidArgumentException;
use LogicException;
use Throwable;

/**
 * Class IssueInvitationHandler
 *
 * Coordinates independent invitation origin, role assignment and owned audit
 */
final readonly class IssueInvitationHandler implements CommandHandler
{
    /**
     * Constructs IssueInvitationHandler
     */
    public function __construct(
        private CommandBus $commandBus,
        private QueryBus $queryBus,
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
        return IssueInvitation::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        /** @var IssueInvitation $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== IssueInvitation::class) {
            throw new InvalidArgumentException('Unexpected invitation command.');
        }
        $actorId = $command->getActorId();
        $userId = $command->getUserId();
        $email = $command->getEmail();
        try {
            $this->issue($actorId, $userId, $email);
        } catch (Throwable $failure) {
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent(
                    new RedactedCommandAttempt('issue_invitation'),
                    'Invitation did not complete normally.'
                ));
            } catch (Throwable) {
                // Failure reporting must not replace the original error.
            }
            throw $failure;
        }
    }

    /**
     * Issues the invitation and preserves the separate required membership evidence
     */
    private function issue(UserId $actorId, UserId $userId, EmailAddress $email): void
    {
        try {
            $this->commandBus->execute(new InvitePendingUser($actorId, $userId, $email));
        } catch (Throwable $failure) {
            if ($failure instanceof StateConflict && $failure->getPrevious() instanceof DuplicateEmailException) {
                throw new StateConflict();
            }
            throw new IncompleteInvitation($this->inspect($userId, $email));
        }
        try {
            $this->commandBus->execute(new AssignRoleToUser(
                $actorId,
                $userId,
                RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID)
            ));
            $user = $this->findTarget($userId, $email);
            if (
                $user === null
                || $user->getState() !== UserState::PENDING_ACTIVATION
                || !$this->hasExpectedMembership($user)
            ) {
                throw new LogicException('Invitation membership is unconfirmed.');
            }
            $evidence = InvitationRoleEvidence::confirmed($actorId, $userId);
            $this->transactionalUnitOfWork->commitTransactional(fn() => $this->membershipEvidenceRepository->add(
                $evidence
            ));
        } catch (Throwable) {
            // Earlier package commits can survive. Never retry or compensate an uncertain mutation.
            throw new IncompleteInvitation($this->inspect($userId, $email));
        }
    }

    /**
     * Reads retained origin only when the shared transaction boundary remains usable
     */
    private function inspect(UserId $userId, EmailAddress $email): InvitationIssuanceView
    {
        if ($this->transactionalUnitOfWork->isClosed()) {
            return new InvitationIssuanceView(null, 'unknown', false, null);
        }

        try {
            $user = $this->findTarget($userId, $email);
        } catch (Throwable) {
            $user = null;
        }
        if ($user === null || !in_array($user->getState(), [UserState::PENDING_ACTIVATION, UserState::ACTIVE], true)) {
            return new InvitationIssuanceView(null, 'unknown', false, null);
        }
        if ($user->getState() === UserState::ACTIVE) {
            return new InvitationIssuanceView($userId, 'unconfirmed', false, null);
        }
        try {
            /** @var InvitationDeliveryStatusView|CredentialDeliveryAbsent $status */
            $status = $this->queryBus->fetch(new FindInvitationDeliveryStatus($userId));
            $delivery = $status instanceof CredentialDeliveryAbsent ? null : $status;
        } catch (Throwable) {
            $delivery = null;
        }

        return new InvitationIssuanceView(
            $userId,
            $this->hasExpectedMembership($user) ? 'confirmed' : 'unconfirmed',
            false,
            $delivery
        );
    }

    /**
     * Finds the target by ID and verifies that its email still matches this issuance
     */
    private function findTarget(UserId $userId, EmailAddress $email): ?UserView
    {
        /** @var UserView $user */
        $user = $this->queryBus->fetch(new GetUserById($userId));

        return $user->getEmail()->canonical() === $email->canonical() ? $user : null;
    }

    /**
     * Checks that the separate assignment established the intended exact membership
     */
    private function hasExpectedMembership(UserView $user): bool
    {
        $roles = array_map(static fn(RoleId $roleId): string => $roleId->toString(), $user->getRoleIds());

        return count($roles) === 2
            && in_array(InstallationManagedPolicy::USER_ROLE_ID, $roles, true)
            && in_array(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID, $roles, true);
    }
}
