<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Projects;

use App\Application\Workspace\Checkout\View\CheckoutLinkConfirmationView;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Class CheckoutLinkConfirmationResponder
 *
 * Responds without allowing a cache to store private confirmation evidence
 */
final readonly class CheckoutLinkConfirmationResponder
{
    /**
     * Constructs CheckoutLinkConfirmationResponder
     */
    public function __construct(private JSendResponseFactory $jsend, private ResponseFactoryInterface $responses)
    {
    }

    /**
     * Returns only the safe confirmation View
     */
    public function show(CheckoutLinkConfirmationView $view): ResponseInterface
    {
        return $this->jsend->fromEnvelope(
            JSendEnvelope::success(new CheckoutLinkConfirmationData($view)),
            200,
            ['Cache-Control' => 'no-store']
        );
    }

    /**
     * Returns acknowledgement of recorded consent and no physical effect
     */
    public function confirmed(): ResponseInterface
    {
        return $this->responses->createResponse(204)->withHeader('Cache-Control', 'no-store');
    }
}
