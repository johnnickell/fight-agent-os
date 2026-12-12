<?php

declare(strict_types=1);

namespace App\Application\Security\Session\QueryHandler;

use App\Domain\Security\Session\Query\CheckAccessSession;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;

/**
 * Class CheckAccessSessionHandler
 *
 * Compares verified access claims with current package account and session state
 */
final readonly class CheckAccessSessionHandler implements QueryHandler
{
    /**
     * Constructs CheckAccessSessionHandler
     */
    public function __construct(
        private UserRepository $userRepository,
        private RefreshSessionRepository $refreshSessionRepository,
        private Clock $clock
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return CheckAccessSession::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): bool
    {
        /** @var CheckAccessSession $query */
        $query = $queryMessage->payload();
        $session = $this->refreshSessionRepository->getById($query->sessionId());
        $user = $this->userRepository->getById($query->userId());
        $now = $this->clock->now();

        return $user !== null
            && $session !== null
            && $user->getId()->equals($query->userId())
            && $session->getId()->equals($query->sessionId())
            && $session->getUserId()->equals($query->userId())
            && $user->getState() === UserState::ACTIVE
            && $session->isUsableAt($now)
            && $user->getAuthenticationVersion() === $query->authenticationVersion()
            && $session->getAuthenticationVersion() === $query->authenticationVersion()
            && $query->issuedAt() >= $session->getCreatedAt()->getTimestamp()
            && $now->getTimestamp() < $query->expiresAt();
    }
}
