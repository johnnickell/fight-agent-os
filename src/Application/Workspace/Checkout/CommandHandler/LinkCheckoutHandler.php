<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\CommandHandler;

use App\Application\Workspace\Checkout\CheckoutLinkIntentAudit;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\CheckoutLinkMarker;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use InvalidArgumentException;

/**
 * Class LinkCheckoutHandler
 *
 * Admits first-link intent only; never attempts marker publication or reports a link
 */
final readonly class LinkCheckoutHandler implements CommandHandler
{
    /**
     * Constructs LinkCheckoutHandler
     */
    public function __construct(
        private InspectCheckoutLink $inspectCheckoutLink,
        private CheckoutLinkJournal $checkoutLinkJournal,
        private CheckoutLinkIntentAudit $checkoutLinkIntentAudit,
        private TransactionalUnitOfWork $transactionalUnitOfWork,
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
            throw new InvalidArgumentException('Unexpected checkout link command.');
        }
        $request = $command->request;
        if ($request->native !== null) {
            // Retained native evidence is not a fresh observation under the writer lock.
            throw new CheckoutLinkConflict();
        }
        $retained = $this->checkoutLinkJournal->find($request) ?? throw new CheckoutLinkConflict();
        $retained->requireSameRequest($request);
        if ($retained->admitted()) {
            return;
        }
        $observed = $this->inspectCheckoutLink->observeRequest($request);
        if ($observed === null || $observed->evidence->nativeWriteObservation === null) {
            throw new CheckoutLinkConflict();
        }
        $this->transactionalUnitOfWork->commitTransactional(function () use ($request, $observed): void {
            $this->checkoutLinkJournal->lockSubjects($request);
            $current = $this->checkoutLinkJournal->find($request) ?? throw new CheckoutLinkConflict();
            $current->requireSameRequest($request);
            if ($current->admitted()) {
                return;
            }
            $now = $this->clock->now();
            if (
                !$current->accepts($observed, $now)
                || !$this->inspectCheckoutLink->matchesRegistration($request, $observed)
            ) {
                throw new CheckoutLinkConflict();
            }
            $marker = new CheckoutLinkMarker(
                $request->workspaceId,
                $request->projectId,
                $request->hostId,
                $request->checkoutId,
                1,
                $request->operationId
            );
            $this->checkoutLinkJournal->addIntent($request, $observed->evidence, $marker, $now);
            $this->checkoutLinkIntentAudit->recordIntentAudit($request, $now);
        });
    }
}
