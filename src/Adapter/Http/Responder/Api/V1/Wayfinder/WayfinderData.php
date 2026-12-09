<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Wayfinder;

use Fight\Common\Domain\Type\Arrayable;

/**
 * Class WayfinderData
 */
final readonly class WayfinderData implements Arrayable
{
    /**
     * Constructs WayfinderData
     *
     * @phpstan-param array<string, mixed> $data
     */
    public function __construct(private array $data)
    {
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return $this->data;
    }
}
