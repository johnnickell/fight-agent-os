<?php

declare(strict_types=1);

namespace App\Application\Security\Session\QueryHandler;

use App\Domain\Security\Session\Query\GetSessionOwner;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;

/**
 * Class GetSessionOwnerHandler
 *
 * Resolves the owner without exposing session or credential material
 */
final readonly class GetSessionOwnerHandler implements QueryHandler
{
    /**
     * Constructs GetSessionOwnerHandler
     */
    public function __construct(private RefreshSessionRepository $refreshSessionRepository)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return GetSessionOwner::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): ?UserId
    {
        /** @var GetSessionOwner $query */
        $query = $queryMessage->payload();
        $session = $this->refreshSessionRepository->getById($query->sessionId());

        return $session !== null && $session->getId()->equals($query->sessionId()) ? $session->getUserId() : null;
    }
}
