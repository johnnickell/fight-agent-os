<?php

declare(strict_types=1);

namespace App\Application\Invitation\QueryHandler;

use App\Domain\Invitation\Query\IsInvitationEmailInUse;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class IsInvitationEmailInUseHandler
 *
 * Reads only whether an invitation address is already in use
 */
final readonly class IsInvitationEmailInUseHandler implements QueryHandler
{
    /**
     * Constructs IsInvitationEmailInUseHandler
     */
    public function __construct(private UserRepository $userRepository)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return IsInvitationEmailInUse::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): bool
    {
        /** @var IsInvitationEmailInUse $query */
        $query = $queryMessage->payload();
        if ($queryMessage->payloadType()->toClassName() !== IsInvitationEmailInUse::class) {
            throw new InvalidArgumentException('Unexpected invitation email query.');
        }

        return $this->userRepository->getByEmail($query->getEmail()) !== null;
    }
}
