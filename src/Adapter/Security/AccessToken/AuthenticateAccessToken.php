<?php

declare(strict_types=1);

namespace App\Adapter\Security\AccessToken;

use App\Domain\Security\Session\Query\CheckAccessSession;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthenticationContext;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Auth\Security\TokenDecoder;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Messaging\Query\QueryBus;
use SensitiveParameter;
use Throwable;

/**
 * Class AuthenticateAccessToken
 *
 * Resolves validated access claims against current package-owned authentication state
 */
final readonly class AuthenticateAccessToken
{
    /**
     * Constructs AuthenticateAccessToken
     */
    public function __construct(
        private TokenDecoder $tokenDecoder,
        private QueryBus $queryBus
    ) {
    }

    /**
     * Creates request authentication without resolving roles or permissions
     */
    public function authenticate(#[SensitiveParameter] string $token): AuthenticationContext
    {
        try {
            $claims = $this->tokenDecoder->decode($token);
            $userId = UserId::fromString($claims['sub']);
            $sessionId = RefreshSessionId::fromString($claims['sid']);
            $matches = $this->queryBus->fetch(new CheckAccessSession(
                $userId,
                $sessionId,
                $claims['auth_version'],
                $claims['iat'],
                $claims['exp']
            ));
            if ($matches !== true) {
                throw new AuthenticationRequired();
            }

            return new AuthenticationContext($userId, $sessionId, $claims['auth_version']);
        } catch (Throwable) {
            // Store outages and package failures are fail-closed, without an exception chain.
            throw new AuthenticationRequired('Unauthorized.');
        }
    }
}
