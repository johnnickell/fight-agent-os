<?php

declare(strict_types=1);

namespace Tests\Unit\Invitation;

use App\Application\Invitation\QueryHandler\IsInvitationEmailInUseHandler;
use App\Domain\Invitation\Query\IsInvitationEmailInUse;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verifies that occupancy admission receives only an address and returns only a yes or no
 */
final class InvitationEmailLookupTest extends TestCase
{
    /**
     * Distinguishes eligible and occupied addresses without returning User data
     */
    #[DataProvider('occupancy')]
    public function testReturnsOnlyOccupancy(bool $occupied): void
    {
        $data = ['email' => 'invitee@example.test'];
        $query = IsInvitationEmailInUse::fromArray($data);
        self::assertSame($data, $query->toArray());
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->expects(self::once())->method('getByEmail')->with(EmailAddress::fromString($data['email']))
            ->willReturn($occupied ? User::invite(
                UserId::generate(),
                $query->getEmail(),
                new DateTimeImmutable()
            ) : null);

        self::assertSame(
            $occupied,
            (new IsInvitationEmailInUseHandler($userRepository))->handle(QueryMessage::create($query))
        );
    }

    /**
     * Supplies both outcomes of the occupancy read
     *
     * @return iterable<array{bool}>
     */
    public static function occupancy(): iterable
    {
        yield [false];
        yield [true];
    }

    /**
     * Rejects unrelated queries without reading a User
     */
    public function testRejectsOtherQueries(): void
    {
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->expects(self::never())->method('getByEmail');
        $this->expectException(InvalidArgumentException::class);
        (new IsInvitationEmailInUseHandler(
            $userRepository
        ))->handle(QueryMessage::create(new GetUserById(UserId::generate())));
    }

    /**
     * Rejects malformed serialized input
     */
    public function testRejectsMalformedInput(): void
    {
        $this->expectException(InvalidArgumentException::class);
        IsInvitationEmailInUse::fromArray(['email' => 42]);
    }
}
