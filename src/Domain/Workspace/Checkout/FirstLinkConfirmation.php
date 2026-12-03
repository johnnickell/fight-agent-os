<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Worktree\WorktreeId;
use DateInterval;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use InvalidArgumentException;

/**
 * Class FirstLinkConfirmation
 *
 * Binds exact first-link intent in private server state, without granting permission or admitting an effect
 */
final readonly class FirstLinkConfirmation
{
    public DateTimeImmutable $expiresAt;

    private string $binding;

    /**
     * Constructs FirstLinkConfirmation
     *
     * For explicit preparation only. The entry must admit the verified human to the link permission and target.
     * Issuing this value neither persists a proposal nor consumes a confirmation or reserves an operation.
     */
    public function __construct(
        public CheckoutLinkOperationId $operationId,
        public CheckoutId $checkoutId,
        public WorktreeId $worktreeId,
        private string $idempotencyKey,
        UserId $actorId,
        Project $project,
        Host $host,
        CheckoutEvidence $evidence,
        CheckoutSourceMatch $sourceMatch,
        private DateTimeImmutable $issuedAt
    ) {
        if (
            !$host->workspaceId->equals($project->workspaceId) || $evidence->hasMarker
            || $sourceMatch === CheckoutSourceMatch::OTHER_PROJECT
            || !preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $idempotencyKey)
        ) {
            throw new InvalidArgumentException('Invalid first-link confirmation subject.');
        }
        $this->expiresAt = $issuedAt->add(new DateInterval('PT10M'));
        $this->binding = self::binding($actorId, $project, $host, $evidence, $sourceMatch);
    }

    /**
     * Checks the freshly admitted human, scope, revisions and observations without renewing the expiry
     *
     * This is necessary but not sufficient for intent: a future transaction must also check and reserve current
     * claims and consume the retained proposal under the Workspace fence. No physical permission is checked here.
     */
    public function matches(
        UserId $actorId,
        Project $project,
        Host $host,
        CheckoutEvidence $evidence,
        CheckoutSourceMatch $sourceMatch,
        string $idempotencyKey,
        DateTimeImmutable $now
    ): bool {
        return $now >= $this->issuedAt && $now < $this->expiresAt && $idempotencyKey === $this->idempotencyKey
            && self::binding($actorId, $project, $host, $evidence, $sourceMatch) === $this->binding;
    }

    /**
     * Encodes the exact currently supported first-link subject and relevant registered revisions
     */
    private static function binding(
        UserId $actorId,
        Project $project,
        Host $host,
        CheckoutEvidence $evidence,
        CheckoutSourceMatch $sourceMatch
    ): string {
        return serialize([
            'link_checkout', 1, $actorId->toString(), $project->workspaceId->toString(), $project->id->toString(),
            $host->workspaceId->toString(), $host->id->toString(), $host->revision, $project->metadataRevision,
            $project->sourceRevision, $project->lifecycleRevision, $sourceMatch->value, $evidence->canonical(),
            array_map(static fn(SourceDescriptor $source): string => $source->key(), $project->sources->all())
        ]);
    }
}
