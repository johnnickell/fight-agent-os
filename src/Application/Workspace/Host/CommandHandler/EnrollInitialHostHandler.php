<?php

declare(strict_types=1);

namespace App\Application\Workspace\Host\CommandHandler;

use App\Application\Workspace\Host\HostEnrollmentAudit;
use App\Domain\Workspace\Host\Command\EnrollInitialHost;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostRepository;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use InvalidArgumentException;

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
        private Clock $clock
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
        $command = $commandMessage->payload();
        if (!$command instanceof EnrollInitialHost) {
            throw new InvalidArgumentException('Unexpected Host command.');
        }
        $this->transactionalUnitOfWork->commitTransactional(function () use ($command): void {
            $host = new Host($command->getHostId(), $command->getWorkspaceId(), $this->clock->now());
            $this->hostRepository->addInitial($host);
            $this->hostEnrollmentAudit->record($host, $command->getOperatorId());
        });
    }
}
