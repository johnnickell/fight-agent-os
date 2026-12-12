<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout\View;

use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Worktree\WorktreeId;

/**
 * Class CheckoutMatchView
 *
 * Explains the safe outcome and next step without exposing raw Git or filesystem evidence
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
     * @phpstan-param list<CheckoutLinkImpact> $replacementImpact
     * @phpstan-param list<CheckoutLinkImpact> $relinkImpact
     */
    public function __construct(
        private string $outcome,
        private string $reason,
        private string $nextAction,
        private int $revision,
        private ?CheckoutId $checkoutId = null,
        private ?WorktreeId $worktreeId = null,
        private ?string $previousRoot = null,
        private ?string $previousPath = null,
        private ?string $candidateRoot = null,
        private ?string $candidatePath = null,
        private ?string $confirmation = null,
        private array $replacementImpact = [],
        private array $relinkImpact = []
    ) {
    }

    /**
     * Returns the outcome
     */
    public function getOutcome(): string
    {
        return $this->outcome;
    }

    /**
     * Returns the reason
     */
    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * Returns the next action
     */
    public function getNextAction(): string
    {
        return $this->nextAction;
    }

    /**
     * Returns the revision
     */
    public function getRevision(): int
    {
        return $this->revision;
    }

    /**
     * Returns the checkout id
     */
    public function getCheckoutId(): ?CheckoutId
    {
        return $this->checkoutId;
    }

    /**
     * Returns the worktree id
     */
    public function getWorktreeId(): ?WorktreeId
    {
        return $this->worktreeId;
    }

    /**
     * Returns the previous root
     */
    public function getPreviousRoot(): ?string
    {
        return $this->previousRoot;
    }

    /**
     * Returns the previous path
     */
    public function getPreviousPath(): ?string
    {
        return $this->previousPath;
    }

    /**
     * Returns the candidate root
     */
    public function getCandidateRoot(): ?string
    {
        return $this->candidateRoot;
    }

    /**
     * Returns the candidate path
     */
    public function getCandidatePath(): ?string
    {
        return $this->candidatePath;
    }

    /**
     * Returns the confirmation
     */
    public function getConfirmation(): ?string
    {
        return $this->confirmation;
    }

    /**
     * Returns the replacement impact
     *
     * @return list<CheckoutLinkImpact>
     */
    public function getReplacementImpact(): array
    {
        return $this->replacementImpact;
    }

    /**
     * Returns the relink impact
     *
     * @return list<CheckoutLinkImpact>
     */
    public function getRelinkImpact(): array
    {
        return $this->relinkImpact;
    }
}
