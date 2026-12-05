<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\CommandHandler;

use App\Application\Workspace\Checkout\ReadCheckoutLinkConfirmation;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\Command\ConfirmCheckoutLink;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use InvalidArgumentException;

/**
 * Class ConfirmCheckoutLinkHandler
 *
 * Records consent under the existing registration fence, without admitting transaction A
 */
final readonly class ConfirmCheckoutLinkHandler implements CommandHandler
{
    /**
     * Constructs ConfirmCheckoutLinkHandler
     */
    public function __construct(
        private CheckoutLinkJournal $journal,
        private ReadCheckoutLinkConfirmation $confirmation,
        private TransactionalUnitOfWork $unitOfWork,
        private Clock $clock
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function commandRegistration(): string
    {
        return ConfirmCheckoutLink::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(CommandMessage $commandMessage): void
    {
        $command = $commandMessage->payload();
        if (!$command instanceof ConfirmCheckoutLink) {
            throw new InvalidArgumentException('Unexpected checkout confirmation command.');
        }
        $proposal = $this->journal->findNativeProposal($command->subject) ?? throw new ResourceNotFound();
        $this->unitOfWork->commitTransactional(function () use ($command, $proposal): void {
            $this->journal->lockSubjects($proposal->request);
            $current = $this->journal->findNativeProposal($command->subject) ?? throw new CheckoutLinkConflict();
            if (!hash_equals($current->fingerprint(), $command->fingerprint)) {
                throw new CheckoutLinkConflict();
            }
            $now = $this->clock->now();
            $this->confirmation->verify($current, $now);
            if ($current->confirmedAt === null) {
                $this->journal->recordConfirmation($current->request->proposalId, $now);
            }
        });
    }
}
