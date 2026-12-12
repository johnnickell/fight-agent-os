<?php

declare(strict_types=1);

namespace App\Application\Invitation\CommandHandler;

use App\Application\Invitation\Failure\IncompleteInvitation;
use App\Application\Invitation\View\InvitationIssuanceView;
use App\Domain\Authorization\MembershipEvidenceRepository;
use App\Domain\Invitation\Command\IssueInvitation;
use App\Domain\Invitation\InvitationRoleEvidence;
use App\Domain\Messaging\RedactedCommandAttempt;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\FindInvitationDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\InvitationDeliveryStatusView;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\CredentialDeliveryAbsent;
use Fight\AccessControl\Domain\AccessControl\User\Command\AssignRoleToUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\Exception\DuplicateEmailException;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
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
        try {
            $this->issue($command);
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
    private function issue(IssueInvitation $intent): void
    {
        $actorId = $intent->getActorId();
        $userId = $intent->getUserId();
        $email = $intent->getEmail();
        $mode = $intent->getMode();
        try {
            $this->commandBus->execute(new InvitePendingUser($actorId, $userId, $email));
        } catch (Throwable $failure) {
            if ($failure instanceof StateConflict && $failure->getPrevious() instanceof DuplicateEmailException) {
                throw new StateConflict();
            }
            throw new IncompleteInvitation($this->inspect($intent));
        }
        try {
            $this->commandBus->execute(new AssignRoleToUser($actorId, $userId, $mode->roleId()));
            $user = $this->findTarget($intent);
            if (
                $user === null
                || $user->getState() !== UserState::PENDING_ACTIVATION
                || !$this->hasExpectedMembership($user, $intent)
            ) {
                throw new LogicException('Invitation membership is unconfirmed.');
            }
            $evidence = InvitationRoleEvidence::confirmed($actorId, $userId, $mode);
            $this->transactionalUnitOfWork->commitTransactional(fn() => $this->membershipEvidenceRepository->add(
                $evidence
            ));
        } catch (Throwable) {
            // Earlier package commits can survive. Never retry or compensate an uncertain mutation.
            throw new IncompleteInvitation($this->inspect($intent));
        }
    }

    /**
     * Reads retained origin only when the shared transaction boundary remains usable
     */
    private function inspect(IssueInvitation $intent): InvitationIssuanceView
    {
        if ($this->transactionalUnitOfWork->isClosed()) {
            return new InvitationIssuanceView(null, 'unknown', false, null);
        }

        try {
            $user = $this->findTarget($intent);
        } catch (Throwable) {
            $user = null;
        }
        if ($user === null || !in_array($user->getState(), [UserState::PENDING_ACTIVATION, UserState::ACTIVE], true)) {
            return new InvitationIssuanceView(null, 'unknown', false, null);
        }
        if ($user->getState() === UserState::ACTIVE) {
            return new InvitationIssuanceView($intent->getUserId(), 'unconfirmed', false, null);
        }
        try {
            /** @var InvitationDeliveryStatusView|CredentialDeliveryAbsent $status */
            $status = $this->queryBus->fetch(new FindInvitationDeliveryStatus($intent->getUserId()));
            $delivery = $status instanceof CredentialDeliveryAbsent ? null : $status;
        } catch (Throwable) {
            $delivery = null;
        }

        return new InvitationIssuanceView(
            $intent->getUserId(),
            $this->hasExpectedMembership($user, $intent) ? 'confirmed' : 'unconfirmed',
            false,
            $delivery
        );
    }

    /**
     * Finds the target by ID and verifies that its email still matches this issuance
     */
    private function findTarget(IssueInvitation $intent): ?UserView
    {
        /** @var UserView $user */
        $user = $this->queryBus->fetch(new GetUserById($intent->getUserId()));

        return $user->getEmail()->canonical() === $intent->getEmail()->canonical() ? $user : null;
    }

    /**
     * Checks that the separate assignment established the intended exact membership
     */
    private function hasExpectedMembership(UserView $user, IssueInvitation $intent): bool
    {
        $roles = $user->getRoleIds();

        return count($roles) === 1 && $roles[0]->equals($intent->getMode()->roleId());
    }
}
