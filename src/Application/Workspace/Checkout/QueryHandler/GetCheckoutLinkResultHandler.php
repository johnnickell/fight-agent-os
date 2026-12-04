<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\QueryHandler;

use App\Application\Workspace\Checkout\View\CheckoutLinkStatus;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\Query\GetCheckoutLinkResult;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class GetCheckoutLinkResultHandler
 *
 * Retrieves an exact admitted operation without reopening Git or reapplying any effect
 */
final readonly class GetCheckoutLinkResultHandler implements QueryHandler
{
    /**
     * Constructs GetCheckoutLinkResultHandler
     */
    public function __construct(private CheckoutLinkJournal $checkoutLinkJournal)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return GetCheckoutLinkResult::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): CheckoutLinkStatus
    {
        $query = $queryMessage->payload();
        if (!$query instanceof GetCheckoutLinkResult) {
            throw new InvalidArgumentException('Unexpected checkout link status query.');
        }
        $request = $query->request;
        $retained = $this->checkoutLinkJournal->find($request) ?? throw new CheckoutLinkConflict();
        $retained->requireSameRequest($request);
        if (!$retained->admitted()) {
            throw new CheckoutLinkConflict();
        }

        return new CheckoutLinkStatus($request->operationId, $retained->result);
    }
}
