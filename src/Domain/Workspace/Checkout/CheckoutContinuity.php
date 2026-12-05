<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Project\ProjectInputRejected;

/**
 * Class CheckoutContinuity
 *
 * Identifies observed objects at exact locators through a qualified mount
 *
 * The observer must prove continuity against same-path replacement. Neither an inode alone,
 * matching bytes nor a path qualifies. A different approval or mount must give different evidence.
 */
final readonly class CheckoutContinuity
{
    /**
     * Constructs CheckoutContinuity
     *
     * Holds private comparison facts, not registration IDs
     */
    public function __construct(
        public string $commonPath,
        public string $worktreePath,
        public string $commonIdentity,
        public string $worktreeIdentity
    ) {
        foreach ([$commonPath, $worktreePath] as $path) {
            if (!str_starts_with($path, '/') || strlen($path) > 4096 || preg_match('/[\p{C}]/u', $path) !== 0) {
                throw new ProjectInputRejected();
            }
        }
        foreach ([$commonIdentity, $worktreeIdentity] as $identity) {
            if (preg_match('/\A[a-f0-9]{64}\z/', $identity) !== 1) {
                throw new ProjectInputRejected();
            }
        }
    }
}
