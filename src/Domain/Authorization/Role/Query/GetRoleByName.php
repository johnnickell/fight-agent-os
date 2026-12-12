<?php

declare(strict_types=1);

namespace App\Domain\Authorization\Role\Query;

use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\Common\Domain\Messaging\Query\Query;
use InvalidArgumentException;

/**
 * Class GetRoleByName
 *
 * Reads the role with an exact installed name
 */
final readonly class GetRoleByName implements Query
{
    /**
     * Constructs GetRoleByName
     */
    public function __construct(private RoleName $name)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        if (count($data) !== 1 || !is_string($data['name'] ?? null)) {
            throw new InvalidArgumentException('Invalid role-name query input.');
        }

        return new self(RoleName::fromString($data['name']));
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['name' => $this->name->toString()];
    }

    /**
     * Returns the requested role name
     */
    public function name(): RoleName
    {
        return $this->name;
    }
}
