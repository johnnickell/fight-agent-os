<?php

declare(strict_types=1);

namespace App\Domain\Authorization\Permission\Query;

use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\Common\Domain\Messaging\Query\Query;
use InvalidArgumentException;

/**
 * Class GetPermissionByName
 *
 * Reads the permission with an exact installed name
 */
final readonly class GetPermissionByName implements Query
{
    /**
     * Constructs GetPermissionByName
     */
    public function __construct(private PermissionName $name)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        if (count($data) !== 1 || !is_string($data['name'] ?? null)) {
            throw new InvalidArgumentException('Invalid permission-name query input.');
        }

        return new self(PermissionName::fromString($data['name']));
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['name' => $this->name->toString()];
    }

    /**
     * Returns the requested permission name
     */
    public function name(): PermissionName
    {
        return $this->name;
    }
}
