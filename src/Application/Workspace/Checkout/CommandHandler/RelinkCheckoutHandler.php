<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\CommandHandler;

use App\Application\Workspace\Checkout\CheckoutLinkAudit;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\Command\RelinkCheckout;
use App\Domain\Workspace\Checkout\Event\CheckoutRelinked;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use InvalidArgumentException;

/**
 * Class RelinkCheckoutHandler
 *
 * Commits a confirmed move, remount or replacement without changing Git
 */
final readonly class RelinkCheckoutHandler implements CommandHandler
{
    /**
     * Constructs RelinkCheckoutHandler
     *
     * Receives proof, aggregate and transaction capabilities
     */
    public function __construct(
        private InspectCheckoutLink $inspectCheckoutLink,
        private CheckoutRepository $checkoutRepository,
        private WorktreeRepository $worktreeRepository,
        private CheckoutLinkAudit $checkoutLinkAudit,
        private TransactionalUnitOfWork $transactionalUnitOfWork,
        private EventDispatcher $eventDispatcher,
        private Clock $clock
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function commandRegistration(): string
    {
        return RelinkCheckout::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        $command = $commandMessage->payload();
        if (!$command instanceof RelinkCheckout) {
            throw new InvalidArgumentException('Unexpected Checkout command.');
        }
        [$project, $replacement, $superseded] = $this->inspectCheckoutLink->confirmRelink($command);
        $this->transactionalUnitOfWork->commitTransactional(function () use (
            $project,
            $replacement,
            $command,
            $superseded
        ): void {
            $this->checkoutRepository->advanceProjectRevision($project);
            $at = $this->clock->now();
            if ($superseded === null) {
                $this->checkoutRepository->relink($replacement->checkout);
                $this->worktreeRepository->relink($replacement);
                $this->checkoutLinkAudit->relinked($replacement, $command->actorId, $at);

                return;
            }
            $this->checkoutRepository->supersede($superseded->checkout);
            $this->worktreeRepository->releaseLocations($superseded->checkout->id);
            $this->checkoutRepository->add($replacement->checkout);
            $this->worktreeRepository->add($replacement);
            $this->checkoutLinkAudit->superseded($superseded, $command->actorId, $at);
            $this->checkoutLinkAudit->linked($replacement, true, $command->actorId, $at);
        });
        $this->eventDispatcher->trigger(new CheckoutRelinked($project->getId(), $replacement->checkout->id));
    }
}
