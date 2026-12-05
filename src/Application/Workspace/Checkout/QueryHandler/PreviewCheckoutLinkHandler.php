<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\QueryHandler;

use App\Application\Workspace\Checkout\CheckoutLinkPreview;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Domain\Workspace\Checkout\Query\PreviewCheckoutLink;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class PreviewCheckoutLinkHandler
 */
final readonly class PreviewCheckoutLinkHandler implements QueryHandler
{
    /**
     * Constructs PreviewCheckoutLinkHandler
     */
    public function __construct(private InspectCheckoutLink $inspectCheckoutLink)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return PreviewCheckoutLink::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): CheckoutLinkPreview
    {
        $query = $queryMessage->payload();
        if (!$query instanceof PreviewCheckoutLink) {
            throw new InvalidArgumentException('Unexpected checkout preview query.');
        }

        return $this->inspectCheckoutLink->preview(
            $query->workspaceId,
            $query->projectId,
            $query->hostId,
            $query->rootLocator,
            $query->relativePath,
            $query->actorId
        );
    }
}
