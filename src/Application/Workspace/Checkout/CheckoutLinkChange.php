<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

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
        public CheckoutId $checkoutId,
        public WorktreeId $worktreeId,
        public UserId $actorId,
        public string $action,
        public DateTimeImmutable $occurredAt,
        public ?string $rootLocator,
        public ?string $relativePath
    ) {
    }
}
