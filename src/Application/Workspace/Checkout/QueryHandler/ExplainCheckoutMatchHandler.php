<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\QueryHandler;

use App\Application\Workspace\Checkout\CheckoutMatchView;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Domain\Workspace\Checkout\Query\ExplainCheckoutMatch;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class ExplainCheckoutMatchHandler
 */
final readonly class ExplainCheckoutMatchHandler implements QueryHandler
{
    /**
     * Constructs ExplainCheckoutMatchHandler
     */
    public function __construct(private InspectCheckoutLink $inspectCheckoutLink)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return ExplainCheckoutMatch::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): CheckoutMatchView
    {
        $query = $queryMessage->payload();
        if (!$query instanceof ExplainCheckoutMatch) {
            throw new InvalidArgumentException('Unexpected checkout preview query.');
        }

        return $this->inspectCheckoutLink->explain($query);
    }
}
