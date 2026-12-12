<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use App\Domain\Authorization\Permission\Query\GetPermissionByName;
use App\Domain\Authorization\Role\Query\GetRoleByName;
use App\Domain\Security\Session\Query\CheckAccessSession;
use App\Domain\Security\Session\Query\GetSessionOwner;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Query\Query;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class AuthorityQueryTest
 */
final class AuthorityQueryTest extends TestCase
{
    /**
     * Preserves only the exact safe fields that identify an authority read
     *
     * @param string $type
     * @param array<string, int|string> $fields
     *
     * @phpstan-param class-string<Query> $type
     */
    #[DataProvider('authorityReads')]
    public function testExactMessageFields(string $type, array $fields): void
    {
        self::assertSame($fields, $type::fromArray($fields)->toArray());
        $this->expectException(InvalidArgumentException::class);
        $type::fromArray($fields + ['unexpected' => 'not part of the message']);
    }

    /**
     * Supplies safe message fields for each authority query
     *
     * @return iterable<array{class-string<Query>, array<string, int|string>}>
     */
    public static function authorityReads(): iterable
    {
        $session = RefreshSessionId::generate();
        yield [CheckAccessSession::class, [
            'user_id'                => UserId::generate()->toString(),
            'session_id'             => $session->toString(),
            'authentication_version' => 2,
            'issued_at'              => 10,
            'expires_at'             => 20
        ]];
        yield [GetSessionOwner::class, ['session_id' => $session->toString()]];
        yield [GetPermissionByName::class, ['name' => 'READ_USERS']];
        yield [GetRoleByName::class, ['name' => 'ROLE_SUPER_ADMIN']];
    }
}
