<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\CommandHandler;

use App\Application\Workspace\Checkout\CheckoutLinkCompletionAudit;
use App\Application\Workspace\Checkout\CheckoutLinkWriterBoundary;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkExecutorId;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use App\Domain\Workspace\Checkout\CheckoutLinkReservation;
use App\Domain\Workspace\Checkout\CheckoutLinkResult;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\Command\FinalizeCheckoutLink;
use App\Domain\Workspace\Checkout\Event\CheckoutLinked;
use App\Domain\Workspace\Checkout\RetainedCheckoutLink;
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
 * Class FinalizeCheckoutLinkHandler
 *
 * Establishes exact linked state only after current admission and intended marker readback under Host exclusion
 */
final readonly class FinalizeCheckoutLinkHandler implements CommandHandler
{
    /**
     * Constructs FinalizeCheckoutLinkHandler
     */
    public function __construct(
        private CheckoutLinkJournal $checkoutLinkJournal,
        private CheckoutLinkWriterBoundary $checkoutLinkWriterBoundary,
        private InspectCheckoutLink $inspectCheckoutLink,
        private CheckoutRepository $checkoutRepository,
        private WorktreeRepository $worktreeRepository,
        private CheckoutLinkCompletionAudit $checkoutLinkCompletionAudit,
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
        return FinalizeCheckoutLink::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        $command = $commandMessage->payload();
        if (!$command instanceof FinalizeCheckoutLink) {
            throw new InvalidArgumentException('Unexpected checkout finalization command.');
        }
        $request = $command->request;
        $retained = $this->exactOperation($request);
        if ($retained->result !== null) {
            return;
        }
        $reservation = $retained->reservation ?? throw new CheckoutLinkConflict();
        $this->checkoutLinkWriterBoundary->withReadback($request, $reservation->commonDirectory, function (
            CheckoutLinkExecutorId $executorId,
            CheckoutEvidence $evidence,
            array $commonValues,
            array $worktreeValues
        ) use (
            $request,
            $reservation
): void {
            if (!$reservation->matches($request, $evidence, $commonValues, $worktreeValues)) {
                throw new CheckoutLinkConflict();
            }
            $result = $this->transactionalUnitOfWork->commitTransactional(
                fn(): ?CheckoutLinkResult => $this->finalize($request, $reservation, $executorId, $evidence)
            );
            if ($result !== null) {
                $this->eventDispatcher->trigger(new CheckoutLinked(
                    $request->workspaceId,
                    $result->projectId,
                    $result->hostId,
                    $result->checkoutId,
                    $result->operationId
                ));
                $this->eventDispatcher->trigger(new WorktreeLinked(
                    $request->workspaceId,
                    $result->checkoutId,
                    $result->worktreeId,
                    $result->operationId
                ));
            }
        });
    }

    /**
     * Checks the original reservation and current registration under the database fence, without Host I/O
     */
    private function finalize(
        CheckoutLinkRequest $request,
        CheckoutLinkReservation $reservation,
        CheckoutLinkExecutorId $executorId,
        CheckoutEvidence $evidence
    ): ?CheckoutLinkResult {
        $this->checkoutLinkJournal->lockSubjects($request);
        $retained = $this->exactOperation($request);
        if ($retained->result !== null) {
            return null;
        }
        if (
            !$retained->pending || $retained->reservation != $reservation
            || !$this->inspectCheckoutLink->matchesReadback($retained, $evidence)
        ) {
            throw new CheckoutLinkConflict();
        }
        $checkout = new Checkout(
            $request->checkoutId,
            $request->workspaceId,
            $request->projectId,
            $request->hostId,
            $evidence->rootLocator,
            $reservation->commonDirectory
        );
        $worktree = new Worktree(
            $request->worktreeId,
            $checkout->id,
            $reservation->worktreePath,
            $evidence->adminDirectory
        );
        $result = new CheckoutLinkResult(
            $request->operationId,
            $checkout->projectId,
            $checkout->hostId,
            $checkout->id,
            $worktree->id,
            $reservation->generation
        );
        $this->checkoutRepository->addCheckout($checkout, $result->operationId, $result->generation);
        $this->worktreeRepository->addWorktree($worktree, $result->operationId);
        $this->checkoutLinkJournal->recordResult($result);
        $this->checkoutLinkCompletionAudit->recordCompletion(
            $result,
            $request->actorId,
            $executorId,
            $checkout,
            $worktree,
            $this->clock->now()
        );

        return $result;
    }

    /**
     * Loads the unchanged original operation and rejects another human or request sharing a caller key
     */
    private function exactOperation(CheckoutLinkRequest $request): RetainedCheckoutLink
    {
        $retained = $this->checkoutLinkJournal->find($request) ?? throw new CheckoutLinkConflict();
        $retained->requireSameRequest($request);

        return $retained;
    }
}
