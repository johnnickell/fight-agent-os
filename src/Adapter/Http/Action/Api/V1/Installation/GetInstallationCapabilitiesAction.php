<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Api\V1\Installation;

use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Installation\InstallationCapabilitiesResponder;
use App\Application\Installation\Query\GetInstallationCapabilities;
use App\Application\Installation\View\InstallationCapabilitiesView;
use Fight\Common\Application\Messaging\Query\QueryBus;
use LogicException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class GetInstallationCapabilitiesAction
 *
 * Reads the current installation diagnostics after authoritative permission admission
 */
#[RequiresPermission('READ_INSTALLATION_INFORMATION')]
final readonly class GetInstallationCapabilitiesAction
{
    /**
     * Constructs GetInstallationCapabilitiesAction
     */
    public function __construct(private QueryBus $queryBus, private InstallationCapabilitiesResponder $responder)
    {
    }

    /**
     * Returns one safe view as JSend or, with Accept: text/plain, as copyable text
     */
    #[OA\Get(
        path: '/api/v1/installation/capabilities',
        operationId: 'getInstallationCapabilities',
        summary: 'Read Planning installation capabilities',
        description: <<<'TEXT'
            Requires current READ_INSTALLATION_INFORMATION. The request cannot select targets or change settings.
            Use Accept: text/plain for copyable diagnostics; other values default to JSend JSON.
            Errors remain JSend JSON. Observations are read-only and do not authorize operations.
            TEXT,
        security: [['AccessBearer' => []]],
        responses: [
            new OA\Response(ref: '#/components/responses/InstallationCapabilities', response: 200),
            new OA\Response(ref: '#/components/responses/PublicValidationBadRequest', response: 400),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/Forbidden', response: 403),
            new OA\Response(ref: '#/components/responses/InternalError', response: 500)
        ]
    )]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->queryBus->fetch(new GetInstallationCapabilities());
        if (!$view instanceof InstallationCapabilitiesView) {
            throw new LogicException('Installation diagnostics are unavailable.');
        }

        return $this->responder->respond($view, strtolower(trim($request->getHeaderLine('Accept'))) === 'text/plain');
    }
}
