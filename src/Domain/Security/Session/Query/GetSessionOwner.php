<?php

declare(strict_types=1);

namespace App\Domain\Security\Session\Query;

use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\Common\Domain\Messaging\Query\Query;
use InvalidArgumentException;

/**
 * Class GetSessionOwner
 *
 * Reads the immutable owner of an exact session, including inactive sessions
 */
final readonly class GetSessionOwner implements Query
{
    /**
     * Constructs GetSessionOwner
     */
    public function __construct(private RefreshSessionId $sessionId)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        if (count($data) !== 1 || !is_string($data['session_id'] ?? null)) {
            throw new InvalidArgumentException('Invalid session-owner query input.');
        }

        return new self(RefreshSessionId::fromString($data['session_id']));
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['session_id' => $this->sessionId->toString()];
    }

    /**
     * Returns the session to inspect
     */
    public function sessionId(): RefreshSessionId
    {
        return $this->sessionId;
    }
}
