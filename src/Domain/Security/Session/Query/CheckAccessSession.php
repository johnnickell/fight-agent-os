<?php

declare(strict_types=1);

namespace App\Domain\Security\Session\Query;

use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Query\Query;
use InvalidArgumentException;

/**
 * Class CheckAccessSession
 *
 * Checks whether a verified token's non-secret claims still match live account and session state
 */
final readonly class CheckAccessSession implements Query
{
    /**
     * Constructs CheckAccessSession
     */
    public function __construct(
        private UserId $userId,
        private RefreshSessionId $sessionId,
        private int $authenticationVersion,
        private int $issuedAt,
        private int $expiresAt
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        if (
            count($data) !== 5
            || !is_string($data['user_id'] ?? null)
            || !is_string($data['session_id'] ?? null)
            || !is_int($data['authentication_version'] ?? null)
            || !is_int($data['issued_at'] ?? null)
            || !is_int($data['expires_at'] ?? null)
        ) {
            throw new InvalidArgumentException('Invalid access-session query input.');
        }

        return new self(
            UserId::fromString($data['user_id']),
            RefreshSessionId::fromString($data['session_id']),
            $data['authentication_version'],
            $data['issued_at'],
            $data['expires_at']
        );
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'user_id'                => $this->userId->toString(),
            'session_id'             => $this->sessionId->toString(),
            'authentication_version' => $this->authenticationVersion,
            'issued_at'              => $this->issuedAt,
            'expires_at'             => $this->expiresAt
        ];
    }

    /**
     * Returns the claimed user identity
     */
    public function userId(): UserId
    {
        return $this->userId;
    }

    /**
     * Returns the claimed session identity
     */
    public function sessionId(): RefreshSessionId
    {
        return $this->sessionId;
    }

    /**
     * Returns the claimed authentication version
     */
    public function authenticationVersion(): int
    {
        return $this->authenticationVersion;
    }

    /**
     * Returns the claimed issuance time as Unix seconds
     */
    public function issuedAt(): int
    {
        return $this->issuedAt;
    }

    /**
     * Returns the claimed expiration time as Unix seconds
     */
    public function expiresAt(): int
    {
        return $this->expiresAt;
    }
}
