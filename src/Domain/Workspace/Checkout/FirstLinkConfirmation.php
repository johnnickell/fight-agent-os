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
        private Project $project,
        private Host $host,
        public CheckoutEvidence $evidence,
        public CheckoutSourceMatch $sourceMatch,
        public DateTimeImmutable $issuedAt
    ) {
        if (
            !$host->workspaceId->equals($project->workspaceId) || $evidence->hasMarker
            || $sourceMatch === CheckoutSourceMatch::OTHER_PROJECT
            || !preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $idempotencyKey)
        ) {
            throw new InvalidArgumentException('Invalid first-link confirmation subject.');
        }
        $this->expiresAt = $issuedAt->add(new DateInterval('PT10M'));
        $this->binding = self::binding($actorId, $project, $host, $evidence->canonical(), $sourceMatch);
    }

    /**
     * Encodes the exact currently supported first-link subject and relevant registered revisions
     */
    public static function binding(
        UserId $actorId,
        Project $project,
        Host $host,
        string $evidence,
        CheckoutSourceMatch $sourceMatch
    ): string {
        return serialize([
            'link_checkout', 1, $actorId->toString(), $project->workspaceId->toString(), $project->id->toString(),
            $host->workspaceId->toString(), $host->id->toString(), $host->revision, $project->metadataRevision,
            $project->sourceRevision, $project->lifecycleRevision, $sourceMatch->value, $evidence,
            array_map(static fn(SourceDescriptor $source): string => $source->key(), $project->sources->all())
        ]);
    }

    /**
     * Checks the freshly admitted human, scope, revisions and observations without renewing the expiry
     *
     * This comparison does not consume a proposal, reserve paths or grant physical permission.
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
            && self::binding($actorId, $project, $host, $evidence->canonical(), $sourceMatch) === $this->binding;
    }

    /**
     * Returns exact private binding bytes for durable comparison, not transport or audit
     */
    public function canonical(): string
    {
        return $this->binding;
    }

    /**
     * Checks whether the observed registration revisions still authorize the same business decision
     */
    public function matchesRegistration(Project $project, Host $host): bool
    {
        return $host->id->equals($this->host->id) && $host->workspaceId->equals($this->host->workspaceId)
            && $host->revision === $this->host->revision && $project->id->equals($this->project->id)
            && $project->workspaceId->equals($this->project->workspaceId)
            && $project->metadataRevision === $this->project->metadataRevision
            && $project->sourceRevision === $this->project->sourceRevision
            && $project->lifecycleRevision === $this->project->lifecycleRevision;
    }
}
