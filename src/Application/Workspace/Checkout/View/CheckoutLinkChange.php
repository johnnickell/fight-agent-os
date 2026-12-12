<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\View;

use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Worktree\WorktreeId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class CheckoutLinkChange
 *
 * Presents safe physical history without Host paths, fingerprints or marker evidence
 */
final readonly class CheckoutLinkChange
{
    /**
     * Constructs CheckoutLinkChange
     */
    public function __construct(
        private CheckoutId $checkoutId,
        private WorktreeId $worktreeId,
        private UserId $actorId,
        private string $action,
        private DateTimeImmutable $occurredAt,
        private ?string $rootLocator,
        private ?string $relativePath
    ) {
    }

    /**
     * Returns the checkout id
     */
    public function getCheckoutId(): CheckoutId
    {
        return $this->checkoutId;
    }

    /**
     * Returns the worktree id
     */
    public function getWorktreeId(): WorktreeId
    {
        return $this->worktreeId;
    }

    /**
     * Returns the actor id
     */
    public function getActorId(): UserId
    {
        return $this->actorId;
    }

    /**
     * Returns the action
     */
    public function getAction(): string
    {
        return $this->action;
    }

    /**
     * Returns the occurred at
     */
    public function getOccurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    /**
     * Returns the root locator
     */
    public function getRootLocator(): ?string
    {
        return $this->rootLocator;
    }

    /**
     * Returns the relative path
     */
    public function getRelativePath(): ?string
    {
        return $this->relativePath;
    }
}
