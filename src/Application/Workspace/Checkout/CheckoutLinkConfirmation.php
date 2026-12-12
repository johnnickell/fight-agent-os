<?php

declare(strict_types=1);

namespace App\Application\Workspace\Checkout;

use App\Application\Workspace\Checkout\View\CheckoutLinkImpact;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Worktree\Worktree;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use InvalidArgumentException;

/**
 * Class CheckoutLinkConfirmation
 *
 * Binds short-lived consent without retaining a proposal or exposing private observation facts
 */
final readonly class CheckoutLinkConfirmation
{
    private const LIFETIME = 600;

    /**
     * Constructs CheckoutLinkConfirmation
     *
     * Receives a purpose-specific signing key
     */
    public function __construct(private Clock $clock, private string $key)
    {
        if (strlen($key) < 32) {
            throw new InvalidArgumentException('Invalid checkout confirmation key.');
        }
    }

    /**
     * Issues an opaque proof that expires ten minutes after inspection
     *
     * @phpstan-param list<CheckoutLinkImpact> $impact
     */
    public function issue(
        UserId $actorId,
        Project $project,
        Host $host,
        CheckoutEvidence $evidence,
        ?Worktree $existing = null,
        array $impact = []
    ): string {
        $expires = $this->clock->now()->getTimestamp() + self::LIFETIME;

        return $expires.'.'.$this->mac($expires, $actorId, $project, $host, $evidence, $existing, $impact);
    }

    /**
     * Rejects an expired or changed proposal before any link is persisted
     *
     * @phpstan-param list<CheckoutLinkImpact> $impact
     */
    public function require(
        string $confirmation,
        UserId $actorId,
        Project $project,
        Host $host,
        CheckoutEvidence $evidence,
        ?Worktree $existing = null,
        array $impact = []
    ): void {
        if (!preg_match('/\A([0-9]{1,11})\.([a-f0-9]{64})\z/', $confirmation, $parts)) {
            throw new ProjectConflict('checkout_confirmation');
        }
        $expires = (int) $parts[1];
        $now = $this->clock->now()->getTimestamp();
        if (
            $expires <= $now || $expires > $now + self::LIFETIME
            || !hash_equals(
                $this->mac($expires, $actorId, $project, $host, $evidence, $existing, $impact),
                $parts[2]
            )
        ) {
            throw new ProjectConflict('checkout_confirmation');
        }
    }

    /**
     * Computes the signature for server-owned confirmation facts and operation scope
     *
     * @phpstan-param list<CheckoutLinkImpact> $impact
     */
    private function mac(
        int $expires,
        UserId $actorId,
        Project $project,
        Host $host,
        CheckoutEvidence $evidence,
        ?Worktree $existing,
        array $impact
    ): string {
        return hash_hmac('sha256', serialize([
            $existing === null ? 'LINK_PROJECT_CHECKOUTS' : 'RELINK_PROJECT_CHECKOUTS',
            $expires, $actorId->toString(), $project->getWorkspaceId()->toString(),
            $project->getId()->toString(), $project->getMetadataRevision(), $project->getSourceRevision(),
            $project->getLifecycleRevision(), $project->getCheckoutRevision(),
            $host->getId()->toString(), $host->getRevision(),
            $evidence->canonical(), $existing, array_map(static fn(CheckoutLinkImpact $link): array => [
                $link->getWorktreeId()->toString(), $link->getRootLocator(), $link->getRelativePath(),
                $link->getAvailabilityAfter(), $link->isDesignated()
            ], $impact)
        ]), $this->key);
    }
}
