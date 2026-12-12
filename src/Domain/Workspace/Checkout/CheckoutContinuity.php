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
        private string $commonPath,
        private string $worktreePath,
        private string $commonIdentity,
        private string $worktreeIdentity,
        private ?string $directoryIdentity = null,
        private ?string $commonDirectoryIdentity = null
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

    /**
     * Returns the common path
     */
    public function getCommonPath(): string
    {
        return $this->commonPath;
    }

    /**
     * Returns the worktree path
     */
    public function getWorktreePath(): string
    {
        return $this->worktreePath;
    }

    /**
     * Returns the common identity
     */
    public function getCommonIdentity(): string
    {
        return $this->commonIdentity;
    }

    /**
     * Returns the worktree identity
     */
    public function getWorktreeIdentity(): string
    {
        return $this->worktreeIdentity;
    }

    /**
     * Returns the directory identity
     */
    public function getDirectoryIdentity(): ?string
    {
        return $this->directoryIdentity;
    }

    /**
     * Returns the common directory identity
     */
    public function getCommonDirectoryIdentity(): ?string
    {
        return $this->commonDirectoryIdentity;
    }

    /**
     * Returns the ordered observation facts used in v1 confirmation signatures
     *
     * @return array<string, ?string>
     */
    public function __serialize(): array
    {
        return [
            'commonPath'              => $this->commonPath,
            'worktreePath'            => $this->worktreePath,
            'commonIdentity'          => $this->commonIdentity,
            'worktreeIdentity'        => $this->worktreeIdentity,
            'directoryIdentity'       => $this->directoryIdentity,
            'commonDirectoryIdentity' => $this->commonDirectoryIdentity
        ];
    }
}
