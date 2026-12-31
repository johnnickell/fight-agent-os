<?php

declare(strict_types=1);

namespace App\Domain\Bootstrap\Query;

use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Query\Query;
use InvalidArgumentException;

/**
 * Class FindBootstrapRecord
 *
 * Reads permanent bootstrap evidence for a retained User ID
 */
final readonly class FindBootstrapRecord implements Query
{
    /**
     * Constructs FindBootstrapRecord
     */
    public function __construct(private UserId $userId)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        if (count($data) !== 1 || !is_string($data['user_id'] ?? null)) {
            throw new InvalidArgumentException('Invalid bootstrap record query input.');
        }

        return new self(UserId::fromString($data['user_id']));
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['user_id' => $this->userId->toString()];
    }

    /**
     * Returns the retained User ID
     */
    public function getUserId(): UserId
    {
        return $this->userId;
    }
}
