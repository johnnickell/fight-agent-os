<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Adapter\Http\Attribute\JsonBody;
use Fight\Common\Application\Attribute\Validation;

/**
 * Class PublishedInput
 *
 * Declares a test-owned input contract for the real middleware and publication boundary
 */
final class PublishedInput
{
    /**
     * Handles checked input in the middleware contract test
     */
    #[JsonBody]
    #[Validation(formName: 'sample_form', rules: [
        [
            'field'  => 'display_name',
            'label'  => 'Name',
            'rules'  => 'min_length[2]',
            'errors' => ['min_length' => 'Use two characters.']
        ], [
            'field'      => 'display_name',
            'label'      => 'Name',
            'rules'      => 'starts_with[Z]',
            'errors'     => ['starts_with' => 'Private rule secret.'],
            'serverOnly' => true
        ]
    ])]
    public function handle(): void
    {
    }
}
