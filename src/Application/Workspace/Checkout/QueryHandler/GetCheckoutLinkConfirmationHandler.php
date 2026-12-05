<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\QueryHandler;

use App\Application\Workspace\Checkout\ReadCheckoutLinkConfirmation;
use App\Application\Workspace\Checkout\View\CheckoutLinkConfirmationView;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\Query\GetCheckoutLinkConfirmation;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class GetCheckoutLinkConfirmationHandler
 *
 * Retrieves the original human's safe native proposal without changing it
 */
final readonly class GetCheckoutLinkConfirmationHandler implements QueryHandler
{
    /**
     * Constructs GetCheckoutLinkConfirmationHandler
     */
    public function __construct(
        private CheckoutLinkJournal $journal,
        private ReadCheckoutLinkConfirmation $confirmation,
        private Clock $clock
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return GetCheckoutLinkConfirmation::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): CheckoutLinkConfirmationView
    {
        $query = $queryMessage->payload();
        if (!$query instanceof GetCheckoutLinkConfirmation) {
            throw new InvalidArgumentException('Unexpected checkout confirmation query.');
        }
        $proposal = $this->journal->findNativeProposal($query->subject) ?? throw new ResourceNotFound();
        $binding = $this->confirmation->verify($proposal, $this->clock->now());
        $evidence = $binding->evidence;

        return new CheckoutLinkConfirmationView(
            $proposal->request->operationId,
            $proposal->request->hostId,
            $proposal->fingerprint(),
            $proposal->expiresAt,
            $proposal->confirmedAt,
            $evidence->rootLocator,
            $evidence->worktree,
            $evidence->commonDirectory,
            $evidence->headKind,
            $binding->sourceMatch,
            $evidence->availableLinkedWorktrees,
            $evidence->unavailableLinkedWorktrees
        );
    }
}
