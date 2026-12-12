<?php

declare(strict_types=1);

namespace App\Application\Bootstrap\CommandHandler;

use App\Application\Bootstrap\IncompleteBootstrap;
use App\Domain\Authorization\InstallationManagedPolicy;
use App\Domain\Authorization\ManagedPolicyCatalog;
use App\Domain\Authorization\MembershipEvidenceRepository;
use App\Domain\Bootstrap\BootstrapEvidence;
use App\Domain\Bootstrap\BootstrapProgress;
use App\Domain\Bootstrap\BootstrapState;
use App\Domain\Bootstrap\Command\BootstrapSuperAdmin;
use App\Domain\Messaging\RedactedCommandAttempt;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\Command\ReconcileManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedPolicyPlan;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\Query\PreviewManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\Command\AssignRoleToUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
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
 * Class BootstrapSuperAdminHandler
 *
 * Coordinates a trusted manual bootstrap with independent package commits and inspected outcomes
 */
final readonly class BootstrapSuperAdminHandler implements CommandHandler
{
    /**
     * Constructs BootstrapSuperAdminHandler
     */
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private UserRepository $users,
        private BootstrapProgress $progress,
        private ManagedPolicyCatalog $managedPolicyCatalog,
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
        return BootstrapSuperAdmin::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        /** @var BootstrapSuperAdmin $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== BootstrapSuperAdmin::class) {
            throw new InvalidArgumentException('Unexpected bootstrap command.');
        }
        try {
            $this->bootstrap($command);
        } catch (Throwable $failure) {
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent(
                    new RedactedCommandAttempt('bootstrap_super_admin'),
                    'Super Admin bootstrap did not complete normally.'
                ));
            } catch (Throwable) {
                // Failure reporting must not replace the original error.
            }
            throw $failure;
        }
    }

    /**
     * Applies bootstrap and reconciles independently committed steps on an uncertain outcome
     */
    private function bootstrap(BootstrapSuperAdmin $command): void
    {
        $userId = $command->userId();
        $email = $command->email();
        $roleId = RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID);
        try {
            $hasSuperAdmin = $this->users->hasRoleAssignment($roleId);
        } catch (Throwable) {
            throw new IncompleteBootstrap(new BootstrapState('unknown'));
        }
        if ($hasSuperAdmin) {
            throw new IncompleteBootstrap(new BootstrapState('refused'));
        }
        try {
            $policy = $this->managedPolicyCatalog->load();
            $this->commands->execute(new ReconcileManagedPolicy($policy));
            $plan = $this->queries->fetch(new PreviewManagedPolicy($policy));
            if (!$plan instanceof ManagedPolicyPlan) {
                throw new LogicException('Managed bootstrap authority is unavailable.');
            }
            /** @var ManagedPolicyPlan $plan */
            InstallationManagedPolicy::assertReconciled($plan, $policy);
            $role = $this->queries->fetch(new GetRoleById($roleId));
            if (!$role instanceof RoleView) {
                throw new LogicException('Managed bootstrap authority is unavailable.');
            }
            /** @var RoleView $role */
            if (!$role->getRoleId()->equals($roleId) || !$role->isManaged()) {
                throw new LogicException('Managed bootstrap authority is unavailable.');
            }
            $systemId = SystemId::generate();
            $this->commands->execute(new InvitePendingUser($systemId, $userId, $email));
            $this->commands->execute(new AssignRoleToUser($systemId, $userId, $roleId));
            $state = $this->progress->inspect($command);
            if ($state->invitation() !== 'confirmed' || $state->assignment() !== 'confirmed') {
                throw new LogicException('Bootstrap completion is unavailable.');
            }
            $this->transactionalUnitOfWork->commitTransactional(
                fn() => $this->membershipEvidenceRepository->add(BootstrapEvidence::completed($command))
            );

            return;
        } catch (Throwable) {
            // An exception never proves rollback across independently committed package steps.
        }
        try {
            $observed = $this->progress->inspect($command);
            $state = new BootstrapState(
                'admitted',
                $observed->invitation(),
                $observed->assignment(),
                $observed->audit()
            );
        } catch (Throwable) {
            $state = new BootstrapState('admitted');
        }
        if (!$state->isComplete()) {
            throw new IncompleteBootstrap($state);
        }
    }
}
