<?php

declare(strict_types=1);

namespace App\Application\Authorization\CommandHandler;

use App\Application\Authorization\IncompleteMembership;
use App\Application\Authorization\InstallationAssignmentPolicy;
use App\Domain\Authorization\Command\AddUserRole;
use App\Domain\Authorization\MembershipEvidenceRepository;
use App\Domain\Authorization\MembershipProgress;
use App\Domain\Authorization\MembershipState;
use App\Domain\Authorization\OperatorMembershipEvidence;
use App\Domain\Authorization\TrustedOperator;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\Command\AssignRoleToUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use Fight\Common\Domain\Value\Identifier\Uuid;
use InvalidArgumentException;
use Throwable;

/**
 * Class AddUserRoleHandler
 *
 * Adds eligible membership and separately records what this invocation confirmed
 */
final readonly class AddUserRoleHandler implements CommandHandler
{
    /**
     * Constructs AddUserRoleHandler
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
        return AddUserRole::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        /** @var AddUserRole $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== AddUserRole::class) {
            throw new InvalidArgumentException('Unexpected role assignment command.');
        }
        $userId = $command->userId();
        $roleId = $command->roleId();
        $operator = $command->operator();
        $invocationId = $command->invocationId();
        try {
            $this->addMembership($userId, $roleId, $operator, $invocationId);
        } catch (Throwable $failure) {
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent($command, 'Role assignment incomplete.'));
            } catch (Throwable) {
                // Failure reporting must not replace the original error.
            }
            throw $failure;
        }
    }

    /**
     * Applies the assignment and reconciles acknowledgements without repeating a write
     */
    private function addMembership(UserId $userId, RoleId $roleId, TrustedOperator $operator, Uuid $invocationId): void
    {
        $evidence = OperatorMembershipEvidence::membershipConfirmed($operator, $userId, $roleId, $invocationId);
        try {
            $before = $this->assignmentPolicy->requireEligibleAssignment($userId, $roleId);
            $this->commandBus->execute(new AssignRoleToUser(SystemId::generate(), $userId, $roleId));
            $this->assignmentPolicy->requireAdditiveOutcome($before, $roleId);
            $this->transactionalUnitOfWork->commitTransactional(
                fn() => $this->membershipEvidenceRepository->add($evidence)
            );

            return;
        } catch (Throwable) {
            // A failed acknowledgement does not establish whether the transaction committed.
        }
        try {
            $state = $this->membershipProgress->inspect($evidence);
        } catch (Throwable) {
            $state = new MembershipState();
        }
        if (!$state->isComplete()) {
            throw new IncompleteMembership($state);
        }
    }
}
