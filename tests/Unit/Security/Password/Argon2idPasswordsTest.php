<?php

declare(strict_types=1);

namespace Tests\Unit\Security\Password;

use App\Adapter\Security\Password\Argon2idPasswords;
use PHPUnit\Framework\TestCase;

/**
 * Proves explicit hashing, random salts, exact-byte verification and rehash policy
 */
final class Argon2idPasswordsTest extends TestCase
{
    /**
     * Uses the selected parameters with fresh platform salts for every password
     */
    public function test_hashing_and_verification(): void
    {
        $passwordHasher = new Argon2idPasswords();
        $candidate = " Distinct-Ωé42!e\u{0301} ";
        $first = $passwordHasher->hash($candidate);
        $second = $passwordHasher->hash($candidate);
        self::assertNotSame($first, $second);
        self::assertSame('argon2id', password_get_info($first)['algoName']);
        self::assertSame(Argon2idPasswords::OPTIONS, password_get_info($first)['options']);
        self::assertTrue($passwordHasher->validate($candidate, $first));
        self::assertTrue($passwordHasher->validate($candidate, $second));
        self::assertFalse($passwordHasher->validate($candidate.'x', $first));
        self::assertFalse($passwordHasher->validate(trim($candidate), $first));
        self::assertFalse($passwordHasher->validate(" Distinct-Ωé42!é ", $first));
        self::assertFalse($passwordHasher->needsRehash($first));
        self::assertFalse($passwordHasher->validate($candidate, 'malformed'));
        self::assertTrue($passwordHasher->needsRehash('malformed'));
    }

    /**
     * Requests migration for older parameters and algorithms without enforcing setting policy on verification
     */
    public function test_rehash_migration(): void
    {
        $passwordHasher = new Argon2idPasswords();
        $oldArgon = password_hash('legacy', PASSWORD_ARGON2ID, [
            'memory_cost' => 8192,
            'time_cost'   => 1,
            'threads'     => 1
        ]);
        $oldBcrypt = password_hash('legacy', PASSWORD_BCRYPT, ['cost' => 4]);
        self::assertTrue($passwordHasher->validate('legacy', $oldArgon));
        self::assertTrue($passwordHasher->needsRehash($oldArgon));
        self::assertTrue($passwordHasher->validate('legacy', $oldBcrypt));
        self::assertTrue($passwordHasher->needsRehash($oldBcrypt));
        $current = $passwordHasher->hash('legacy');
        self::assertTrue($passwordHasher->validate('legacy', $current));
        self::assertFalse($passwordHasher->needsRehash($current));
    }

    /**
     * Preserves null bytes rather than truncating valid Unicode input
     */
    public function test_null_byte_is_not_truncated(): void
    {
        $passwordHasher = new Argon2idPasswords();
        $candidate = "Distinct42!\0suffix";
        $hash = $passwordHasher->hash($candidate);
        self::assertTrue($passwordHasher->validate($candidate, $hash));
        self::assertFalse($passwordHasher->validate('Distinct42!', $hash));
    }
}
