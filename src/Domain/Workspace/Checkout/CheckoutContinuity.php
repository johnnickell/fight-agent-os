<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Project\ProjectInputRejected;

/**
 * Class CheckoutContinuity
 *
 * Holds canonical Host location claims separately from the verified mount's directory observations
 *
 * Equal observations are not proof of durable object identity: filesystem IDs can be reused.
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
        public string $worktreeIdentity,
        public ?string $directoryIdentity = null,
        public ?string $commonDirectoryIdentity = null
    ) {
        foreach ([$commonPath, $worktreePath] as $path) {
            if (!str_starts_with($path, '/') || strlen($path) > 4096 || preg_match('/[\p{C}]/u', $path) !== 0) {
                throw new ProjectInputRejected();
            }
        }
        foreach ([$commonIdentity, $worktreeIdentity, $directoryIdentity, $commonDirectoryIdentity] as $identity) {
            if ($identity !== null && preg_match('/\A[a-f0-9]{64}\z/', $identity) !== 1) {
                throw new ProjectInputRejected();
            }
        }
    }
}
