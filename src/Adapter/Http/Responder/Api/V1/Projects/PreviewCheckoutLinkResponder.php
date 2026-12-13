<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Projects;

use App\Application\Workspace\Checkout\View\CheckoutLinkPreview;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use Psr\Http\Message\ResponseInterface;

/**
 * Class PreviewCheckoutLinkResponder
 */
final readonly class PreviewCheckoutLinkResponder
{
    /**
     * Constructs PreviewCheckoutLinkResponder
     */
    public function __construct(private JSendResponseFactory $responseFactory)
    {
    }

    /**
     * Returns only the advisory evidence and refuses caching
     */
    public function respond(CheckoutLinkPreview $preview): ResponseInterface
    {
        return $this->responseFactory->fromEnvelope(
            JSendEnvelope::success(new CheckoutLinkPreviewData($preview)),
            200,
            ['Cache-Control' => 'no-store']
        );
    }
}
