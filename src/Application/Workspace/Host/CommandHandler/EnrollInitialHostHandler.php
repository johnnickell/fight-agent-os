<?php

declare(strict_types=1);

namespace App\Application\Workspace\Host\CommandHandler;

use App\Application\Workspace\Host\HostEnrollmentAudit;
use App\Domain\Workspace\Host\Command\EnrollInitialHost;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostRepository;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use InvalidArgumentException;
use Throwable;

/**
 * Class EnrollInitialHostHandler
 *
 * Commits the Host and its required audit together without physical effects
 */
final readonly class EnrollInitialHostHandler implements CommandHandler
{
    /**
     * Constructs EnrollInitialHostHandler
     */
    public function __construct(
        private HostRepository $hostRepository,
        private HostEnrollmentAudit $hostEnrollmentAudit,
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
        return EnrollInitialHost::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        /** @var EnrollInitialHost $command */
        $command = $commandMessage->payload();
        if ($commandMessage->payloadType()->toClassName() !== EnrollInitialHost::class) {
            throw new InvalidArgumentException('Unexpected Host command.');
        }
        $hostId = $command->getHostId();
        $workspaceId = $command->getWorkspaceId();
        $operatorId = $command->getOperatorId();
        try {
            $this->transactionalUnitOfWork->commitTransactional(function () use (
                $hostId,
                $workspaceId,
                $operatorId
            ): void {
                $host = new Host($hostId, $workspaceId, $this->clock->now());
                $this->hostRepository->addInitial($host);
                $this->hostEnrollmentAudit->record($host, $operatorId);
            });
        } catch (Throwable $failure) {
            try {
                $this->eventDispatcher->trigger(new CommandFailedEvent($command, 'Host enrollment failed.'));
            } catch (Throwable) {
                // Failure reporting must not replace the original error.
            }
            throw $failure;
        }
    }
}
