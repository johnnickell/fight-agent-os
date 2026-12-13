<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Installation;

use App\Application\Installation\Capability;
use App\Application\Installation\CapabilityReason;
use App\Application\Installation\View\InstallationCapabilitiesView;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Class InstallationCapabilitiesResponder
 *
 * Presents the approved diagnostic data without granting any operational authority
 */
#[OA\Schema(
    schema: 'InstallationApprovedRoot',
    required: ['locator', 'configured', 'mounted', 'readable', 'write_granted', 'writable', 'reason_code'],
    properties: [
        new OA\Property(property: 'locator', type: 'string', pattern: '^root:[a-z][a-z0-9-]{0,31}$'),
        new OA\Property(property: 'configured', type: 'boolean', enum: [true]),
        new OA\Property(property: 'mounted', type: 'boolean'),
        new OA\Property(property: 'readable', type: 'boolean'),
        new OA\Property(property: 'write_granted', type: 'boolean'),
        new OA\Property(property: 'writable', type: 'boolean'),
        new OA\Property(property: 'reason_code', type: 'string', enum: CapabilityReason::class)
    ],
    type: 'object',
    additionalProperties: false
)]
#[OA\Schema(
    schema: 'InstallationCapability',
    required: ['key', 'support_state', 'observed_state', 'version', 'observed_at', 'freshness', 'reason_code',
        'explanation', 'approved_roots'],
    properties: [
        new OA\Property(property: 'key', type: 'string', enum: Capability::class),
        new OA\Property(property: 'support_state', type: 'string', enum: ['supported', 'unsupported']),
        new OA\Property(property: 'observed_state', type: 'string', enum: [
            'healthy', 'degraded', 'unavailable', 'stale', 'unsupported', 'not_checkable'
        ]),
        new OA\Property(
            property: 'version',
            description: 'PHP version for application, database server release for postgresql; null if not observed.',
            type: 'string',
            pattern: '^[0-9]{1,4}(\.[0-9]{1,4}){1,2}$',
            maxLength: 14,
            nullable: true
        ),
        new OA\Property(property: 'observed_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'freshness', type: 'string', enum: ['fresh', 'stale']),
        new OA\Property(property: 'reason_code', type: 'string', enum: CapabilityReason::class),
        new OA\Property(property: 'explanation', type: 'string'),
        new OA\Property(
            property: 'approved_roots',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/InstallationApprovedRoot'),
            maxItems: 16
        )
    ],
    type: 'object',
    additionalProperties: false
)]
#[OA\Schema(
    schema: 'InstallationCapabilitiesSuccess',
    required: ['status', 'data'],
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['success']),
        new OA\Property(
            property: 'data',
            required: ['schema_version', 'reported_at', 'capabilities'],
            properties: [
                new OA\Property(
                    property: 'schema_version',
                    type: 'integer',
                    enum: [InstallationCapabilitiesView::VERSION]
                ),
                new OA\Property(property: 'reported_at', type: 'string', format: 'date-time'),
                new OA\Property(
                    property: 'capabilities',
                    description: 'One entry for each declared capability, in inventory order.',
                    type: 'array',
                    items: new OA\Items(ref: '#/components/schemas/InstallationCapability'),
                    maxItems: 8,
                    minItems: 8
                )
            ],
            type: 'object',
            additionalProperties: false
        )
    ],
    type: 'object',
    additionalProperties: false
)]
#[OA\Response(
    response: 'InstallationCapabilities',
    description: 'Safe installation observations; unavailable items do not fail the whole request.',
    headers: [
        new OA\Header(ref: '#/components/headers/NoStore', header: 'Cache-Control'),
        new OA\Header(ref: '#/components/headers/CorrelationId', header: 'X-Correlation-ID'),
        new OA\Header(header: 'Vary', schema: new OA\Schema(type: 'string', enum: ['Accept']))
    ],
    content: [
        new OA\JsonContent(ref: '#/components/schemas/InstallationCapabilitiesSuccess'),
        new OA\MediaType(mediaType: 'text/plain', schema: new OA\Schema(type: 'string'))
    ]
)]
final readonly class InstallationCapabilitiesResponder
{
    /**
     * Constructs InstallationCapabilitiesResponder
     */
    public function __construct(
        private JSendResponseFactory $jsonResponseFactory,
        private ResponseFactoryInterface $plainTextResponseFactory
    ) {
    }

    /**
     * Returns the same versioned allowlist in JSON and copyable text
     */
    public function respond(InstallationCapabilitiesView $view, bool $plainText): ResponseInterface
    {
        $data = new InstallationCapabilitiesData($view);
        if (!$plainText) {
            return $this->jsonResponseFactory->fromEnvelope(JSendEnvelope::success($data), 200, [
                'Cache-Control' => 'no-store',
                'Vary'          => 'Accept'
            ]);
        }
        $report = $data->toArray();
        $lines = ['Installation capabilities v'.$report['schema_version'].' — '.$report['reported_at'],
            'Read-only observations; not permission to change the installation.'];
        foreach ($report['capabilities'] as $reading) {
            $lines[] = sprintf(
                '%s: %s [%s; %s] at %s — %s (%s). %s',
                $reading['key'],
                $reading['observed_state'],
                $reading['support_state'],
                $reading['freshness'],
                $reading['observed_at'],
                $reading['reason_code'],
                $reading['version'] ?? 'version not observed',
                $reading['explanation']
            );
            foreach ($reading['approved_roots'] as $root) {
                $lines[] = sprintf(
                    '  %s: configured, mounted=%s, readable=%s, write_granted=%s, writable=%s (%s)',
                    $root['locator'],
                    $root['mounted'] ? 'yes' : 'no',
                    $root['readable'] ? 'yes' : 'no',
                    $root['write_granted'] ? 'yes' : 'no',
                    $root['writable'] ? 'yes' : 'no',
                    $root['reason_code']
                );
            }
        }
        $response = $this->plainTextResponseFactory->createResponse(200)
            ->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Vary', 'Accept');
        $response->getBody()->write(implode("\n", $lines)."\n");

        return $response;
    }
}
