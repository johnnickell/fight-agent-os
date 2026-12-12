<?php

declare(strict_types=1);

namespace App\Application\Workspace\Workspace\CommandHandler;

use App\Application\Workspace\Workspace\WorkspaceBootstrapAudit;
use App\Domain\Workspace\Workspace\Command\BootstrapWorkspace;
use App\Domain\Workspace\Workspace\Workspace;
use App\Domain\Workspace\Workspace\WorkspaceRepository;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use InvalidArgumentException;
use Throwable;

/**
 * Class BootstrapWorkspaceHandler
 *
 * Coordinates explicit initial Workspace persistence and required atomic audit
 */
final readonly class BootstrapWorkspaceHandler implements CommandHandler
{
    /**
     * Constructs BootstrapWorkspaceHandler
     */
    public function __construct(
        private WorkspaceRepository $workspaceRepository,
        private WorkspaceBootstrapAudit $workspaceBootstrapAudit,
        private TransactionalUnitOfWork $transactionalUnitOfWork,
        private Clock $clock,
        private EventDispatcher $eventDispatcher
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function commandRegistration(): string
    {
        return BootstrapWorkspace::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        /** @var BootstrapWorkspace $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== BootstrapWorkspace::class) {
            throw new InvalidArgumentException('Unexpected Workspace command.');
        }
        $workspaceId = $command->getWorkspaceId();
        $operatorId = $command->getOperatorId();
        try {
            $this->transactionalUnitOfWork->commitTransactional(function () use ($workspaceId, $operatorId): void {
                $workspace = new Workspace($workspaceId, $this->clock->now());
                $this->workspaceRepository->add($workspace);
                $this->workspaceBootstrapAudit->record($workspace, $operatorId);
            });
        } catch (Throwable $failure) {
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent($command, 'Workspace bootstrap failed.'));
            } catch (Throwable) {
                // Failure reporting must not replace the original error.
            }
            throw $failure;
        }
    }
}
