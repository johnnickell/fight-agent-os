<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Worktree;

use App\Domain\Workspace\Checkout\CheckoutId;

/**
 * Class Worktree
 *
 * Owns one linked working tree and its Git administrative location
 */
final readonly class Worktree
{
    public const int INITIAL_REVISION = 1;

    /**
     * Constructs Worktree
     *
     * Establishes only the confirmed working tree, not its observed Git siblings
     */
    public function __construct(
        public WorktreeId $id,
        public CheckoutId $checkoutId,
        public string $canonicalPath,
        public string $adminDirectory
    ) {
    }
}
