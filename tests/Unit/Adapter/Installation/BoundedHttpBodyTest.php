<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Installation;

use App\Adapter\Installation\BoundedHttpBody;
use PHPUnit\Framework\TestCase;

/**
 * Checks the reader with small in-memory chunks and no network traffic
 */
final class BoundedHttpBodyTest extends TestCase
{
    /**
     * Stops an undeclared-length response before retaining the first chunk that exceeds the limit
     */
    public function testStopsReadingWithoutADeclaredLength(): void
    {
        $body = new BoundedHttpBody(retain: true, limit: 5);
        $seen = [];
        foreach (['ab', 'cd', 'ef', 'gh'] as $chunk) {
            $seen[] = $chunk;
            if ($body->write($chunk) !== strlen($chunk)) {
                break;
            }
        }

        self::assertSame(['ab', 'cd', 'ef'], $seen);
        self::assertTrue($body->exceededLimit());
        self::assertSame('abcd', $body->contents());
    }

    /**
     * Accepts an exact-limit body without treating it as truncated
     */
    public function testAcceptsTheExactLimit(): void
    {
        $body = new BoundedHttpBody(retain: true, limit: 5);
        self::assertSame(2, $body->write('ab'));
        self::assertSame(3, $body->write('cde'));
        self::assertFalse($body->exceededLimit());
        self::assertSame('abcde', $body->contents());
    }

    /**
     * Enforces the same limit even when the caller does not need the body
     */
    public function testCountsBytesWithoutRetainingThem(): void
    {
        $body = new BoundedHttpBody(retain: false, limit: 5);
        self::assertSame(5, $body->write('abcde'));
        self::assertSame(0, $body->write('f'));
        self::assertTrue($body->exceededLimit());
        self::assertSame('', $body->contents());
    }
}
