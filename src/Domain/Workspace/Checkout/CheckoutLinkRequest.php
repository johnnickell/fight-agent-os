<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\WorktreeId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class CheckoutLinkRequest
 *
 * Carries the server-issued subject shared by preparation and confirmation
 */
final readonly class CheckoutLinkRequest
{
    /**
     * Constructs CheckoutLinkRequest
     *
     * Constructs the exact request from separately admitted scope and server-owned identities
     */
    public function __construct(
        public WorkspaceId $workspaceId,
        public ProjectId $projectId,
        public HostId $hostId,
        public UserId $actorId,
        public string $rootLocator,
        public string $relativePath,
        public string $idempotencyKey,
        public CheckoutLinkProposalId $proposalId,
        public CheckoutLinkOperationId $operationId,
        public CheckoutId $checkoutId,
        public WorktreeId $worktreeId,
        public DateTimeImmutable $issuedAt,
        public ?NativeCheckoutObservation $native = null
    ) {
        if (!preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $idempotencyKey)) {
            throw new CheckoutLinkConflict();
        }
    }

    /**
     * Restores the internal message subject, never an admission decision
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            WorkspaceId::fromString($data['workspace_id']),
            ProjectId::fromString($data['project_id']),
            HostId::fromString($data['host_id']),
            UserId::fromString($data['actor_id']),
            $data['root_locator'],
            $data['relative_path'],
            $data['idempotency_key'],
            CheckoutLinkProposalId::fromString($data['proposal_id']),
            CheckoutLinkOperationId::fromString($data['operation_id']),
            CheckoutId::fromString($data['checkout_id']),
            WorktreeId::fromString($data['worktree_id']),
            new DateTimeImmutable($data['issued_at']),
            isset($data['native']) ? NativeCheckoutObservation::decode($data['root_locator'], $data['native']) : null
        );
    }

    /**
     * Encodes the canonical internal request, not a client or audit representation
     *
     * @return array<string, string|list<mixed>>
     */
    public function toArray(): array
    {
        return [
            'workspace_id'    => $this->workspaceId->toString(),
            'project_id'      => $this->projectId->toString(),
            'host_id'         => $this->hostId->toString(),
            'actor_id'        => $this->actorId->toString(),
            'root_locator'    => $this->rootLocator,
            'relative_path'   => $this->relativePath,
            'idempotency_key' => $this->idempotencyKey,
            'proposal_id'     => $this->proposalId->toString(),
            'operation_id'    => $this->operationId->toString(),
            'checkout_id'     => $this->checkoutId->toString(),
            'worktree_id'     => $this->worktreeId->toString(),
            'issued_at'       => $this->issuedAt->format('Y-m-d\TH:i:s.uP')
        ] + ($this->native === null ? [] : ['native' => $this->native->facts()]);
    }
}
