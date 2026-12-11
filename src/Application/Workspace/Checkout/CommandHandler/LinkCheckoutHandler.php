<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\CommandHandler;

use App\Application\Workspace\Checkout\CheckoutLinkAudit;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Checkout\Event\CheckoutLinked;
use App\Domain\Workspace\Worktree\Event\WorktreeLinked;
use App\Domain\Workspace\Worktree\Worktree;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use InvalidArgumentException;

/**
 * Class LinkCheckoutHandler
 *
 * Creates the confirmed database link and audit without changing the observed repository
 */
final readonly class LinkCheckoutHandler implements CommandHandler
{
    /**
     * Constructs LinkCheckoutHandler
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
        return LinkCheckout::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        $command = $commandMessage->payload();
        if (!$command instanceof LinkCheckout) {
            throw new InvalidArgumentException('Unexpected Checkout command.');
        }
        [$project, $host, $evidence] = $this->inspectCheckoutLink->confirm($command);
        $continuity = $evidence->continuity;
        assert($continuity !== null);
        [$checkout, $isNew] = $this->transactionalUnitOfWork->commitTransactional(function () use (
            $project,
            $host,
            $command,
            $continuity,
            $evidence
        ): array {
            $this->checkoutRepository->advanceProjectRevision($project);
            $checkout = $this->checkoutRepository->at($host->id, $continuity->commonPath);
            $isNew = $checkout === null;
            if ($checkout === null) {
                $checkout = new Checkout(
                    $command->checkoutId,
                    $project->getWorkspaceId(),
                    $project->getId(),
                    $host->id,
                    $continuity->commonPath,
                    $continuity->commonIdentity,
                    commonDirectoryIdentity: $continuity->commonDirectoryIdentity
                );
                $this->checkoutRepository->add($checkout);
            } else {
                $checkout->requireMatches($project->getId(), $continuity);
            }
            $worktree = new Worktree(
                $command->worktreeId,
                $checkout,
                $command->rootLocator,
                $command->relativePath,
                $continuity->worktreePath,
                $continuity->worktreeIdentity,
                $evidence->approvalIdentity,
                directoryIdentity: $continuity->directoryIdentity
            );
            $this->worktreeRepository->add($worktree);
            $this->checkoutLinkAudit->linked($worktree, $isNew, $command->actorId, $this->clock->now());

            return [$checkout, $isNew];
        });
        if ($isNew) {
            $this->eventDispatcher->trigger(new CheckoutLinked($project->getId(), $checkout->id));
        }
        $this->eventDispatcher->trigger(new WorktreeLinked($checkout->id, $command->worktreeId));
    }
}
