<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\CommandHandler;

use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\Command\PrepareCheckoutLink;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use InvalidArgumentException;

/**
 * Class PrepareCheckoutLinkHandler
 *
 * Retains exact private evidence only after explicit, admitted preparation
 */
final readonly class PrepareCheckoutLinkHandler implements CommandHandler
{
    /**
     * Constructs PrepareCheckoutLinkHandler
     */
    public function __construct(
        private InspectCheckoutLink $inspectCheckoutLink,
        private CheckoutLinkJournal $checkoutLinkJournal,
        private TransactionalUnitOfWork $transactionalUnitOfWork,
        private Clock $clock
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function commandRegistration(): string
    {
        return PrepareCheckoutLink::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        $command = $commandMessage->payload();
        if (!$command instanceof PrepareCheckoutLink) {
            throw new InvalidArgumentException('Unexpected checkout link command.');
        }
        $request = $command->request;
        $observed = $this->inspectCheckoutLink->observeRequest($request);
        if (
            $observed === null || $observed->evidence->nativeWriteObservation === null
            || strlen($observed->evidence->canonicalWorktree) > 2048
            || strlen($observed->evidence->canonicalCommonDirectory) > 2048
        ) {
            throw new CheckoutLinkConflict();
        }
        $this->transactionalUnitOfWork->commitTransactional(function () use ($request, $observed): void {
            $this->checkoutLinkJournal->lockSubjects($request);
            $now = $this->clock->now();
            $retained = $this->checkoutLinkJournal->find($request);
            if ($retained !== null) {
                $retained->requireSameRequest($request);
                if (!$retained->accepts($observed, $now)) {
                    throw new CheckoutLinkConflict();
                }

                return;
            }
            if (
                $now < $observed->issuedAt || $now >= $observed->expiresAt
                || !$this->inspectCheckoutLink->matchesRegistration($request, $observed)
            ) {
                throw new CheckoutLinkConflict();
            }
            $this->checkoutLinkJournal->addProposal($request, $observed, $now);
        });
    }
}
