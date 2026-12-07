<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Worktree\WorktreeId;

/**
 * Class CheckoutMatchView
 *
 * Explains the safe outcome and next step without exposing raw Git or filesystem evidence
 *
 * @phpstan-type ReplacementImpact list<array{worktree_id: string, root_locator: string, relative_path: string,
 *     availability_after: 'unavailable', designated: bool}>
 */
final readonly class CheckoutMatchView
{
    /**
     * Constructs CheckoutMatchView
     *
     * Reports only the selected Project's identities and approved relative locators
     *
     * @param 'automatic'|'confirmation_required'|'refused' $outcome
     *
     * @phpstan-param ReplacementImpact $replacementImpact
     */
    public function __construct(
        public string $outcome,
        public string $reason,
        public string $nextAction,
        public int $revision,
        public ?CheckoutId $checkoutId = null,
        public ?WorktreeId $worktreeId = null,
        public ?string $previousRoot = null,
        public ?string $previousPath = null,
        public ?string $candidateRoot = null,
        public ?string $candidatePath = null,
        public ?string $confirmation = null,
        public array $replacementImpact = []
    ) {
    }
}
