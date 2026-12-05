<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Workspace\Checkout;

use App\Application\Workspace\Checkout\CheckoutLinkIntentAudit;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutLinkConfirmationSubject;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\CheckoutLinkMarker;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\CheckoutLinkProposalId;
use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use App\Domain\Workspace\Checkout\CheckoutLinkReservation;
use App\Domain\Workspace\Checkout\CheckoutLinkResult;
use App\Domain\Workspace\Checkout\FirstLinkConfirmation;
use App\Domain\Workspace\Checkout\RetainedCheckoutLink;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\WorktreeId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use LogicException;

/**
 * Class PostgresCheckoutLinkJournal
 *
 * Stores exact retained checkout-link state on the owning PostgreSQL connection
 */
final readonly class PostgresCheckoutLinkJournal implements CheckoutLinkJournal, CheckoutLinkIntentAudit
{
    private const string TIMESTAMP = 'Y-m-d H:i:s.uP';
    private const int MAX_OPEN_PROPOSALS = 32;

    /**
     * Constructs PostgresCheckoutLinkJournal
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function find(CheckoutLinkRequest $request): ?RetainedCheckoutLink
    {
        return $this->read(
            'p.idempotency_key = ?',
            $request->workspaceId,
            $request->actorId,
            $request->idempotencyKey
        );
    }

    /**
     * @inheritDoc
     */
    public function findAdmittedOperation(
        WorkspaceId $workspaceId,
        UserId $actorId,
        CheckoutLinkOperationId $operationId
    ): ?RetainedCheckoutLink {
        return $this->read('i.operation_id = ?', $workspaceId, $actorId, $operationId->toString());
    }

    /**
     * @inheritDoc
     */
    public function findNativeProposal(CheckoutLinkConfirmationSubject $subject): ?RetainedCheckoutLink
    {
        $proposal = $this->read(
            'p.idempotency_key = ?',
            $subject->workspace,
            $subject->actor,
            $subject->operation->toString()
        );
        if (
            $proposal?->request->native === null || !$proposal->request->projectId->equals($subject->project)
            || !$proposal->request->operationId->equals($subject->operation)
        ) {
            return null;
        }

        return $proposal;
    }

    /**
     * @inheritDoc
     */
    public function recordConfirmation(CheckoutLinkProposalId $proposalId, DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE checkout_link_proposals SET confirmed_at = ? WHERE id = ? AND confirmed_at IS NULL',
            [$now->format(self::TIMESTAMP), $proposalId->toString()]
        );
    }

    /**
     * @inheritDoc
     */
    public function lockSubjects(CheckoutLinkRequest $request): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Checkout admission requires a transaction.');
        }
        $workspace = $request->workspaceId->toString();
        // FOR UPDATE also excludes new Project registrations via their Workspace foreign key.
        if (
            $this->connection->fetchOne('SELECT id FROM workspaces WHERE id = ? FOR UPDATE', [$workspace]) === false
            || $this->connection->fetchOne('SELECT id FROM hosts WHERE workspace_id = ? AND id = ? FOR UPDATE', [
                $workspace, $request->hostId->toString()
            ]) === false
            || $this->connection->fetchOne('SELECT id FROM projects WHERE workspace_id = ? AND id = ? FOR UPDATE', [
                $workspace, $request->projectId->toString()
            ]) === false
        ) {
            throw new CheckoutLinkConflict();
        }
    }

    /**
     * @inheritDoc
     */
    public function addProposal(
        CheckoutLinkRequest $request,
        FirstLinkConfirmation $confirmation,
        DateTimeImmutable $now
    ): void {
        $workspace = $request->workspaceId->toString();
        $this->connection->executeStatement(<<<'SQL'
DELETE FROM checkout_link_proposals p
WHERE p.workspace_id = ? AND p.expires_at <= ?
AND NOT EXISTS (SELECT 1 FROM checkout_link_intents i WHERE i.proposal_id = p.id)
SQL, [$workspace, $now->format(self::TIMESTAMP)]);
        if (
            (int) $this->connection->fetchOne(<<<'SQL'
SELECT COUNT(*) FROM checkout_link_proposals p WHERE p.workspace_id = ?
AND NOT EXISTS (SELECT 1 FROM checkout_link_intents i WHERE i.proposal_id = p.id)
SQL, [$workspace]) >= self::MAX_OPEN_PROPOSALS
        ) {
            throw new CheckoutLinkConflict();
        }
        $canonicalRequest = json_encode($request->toArray(), JSON_THROW_ON_ERROR);
        $this->insert('checkout_link_proposals', [
            'id'              => $request->proposalId->toString(),
            'workspace_id'    => $workspace,
            'project_id'      => $request->projectId->toString(),
            'host_id'         => $request->hostId->toString(),
            'actor_id'        => $request->actorId->toString(),
            'idempotency_key' => $request->idempotencyKey,
            'request'         => $canonicalRequest,
            'binding'         => base64_encode($confirmation->canonical()),
            'request_digest'  => self::digest($canonicalRequest, $confirmation->canonical(), $confirmation->expiresAt),
            'issued_at'       => $confirmation->issuedAt->format(self::TIMESTAMP),
            'expires_at'      => $confirmation->expiresAt->format(self::TIMESTAMP)
        ]);
    }

    /**
     * @inheritDoc
     */
    public function addIntent(
        CheckoutLinkRequest $request,
        CheckoutEvidence $evidence,
        CheckoutLinkMarker $marker,
        DateTimeImmutable $now
    ): void {
        $this->insert('checkout_link_intents', [
            'operation_id'     => $request->operationId->toString(),
            'proposal_id'      => $request->proposalId->toString(),
            'host_id'          => $request->hostId->toString(),
            'checkout_id'      => $request->checkoutId->toString(),
            'worktree_id'      => $request->worktreeId->toString(),
            'common_directory' => $evidence->canonicalCommonDirectory,
            'worktree_path'    => $evidence->canonicalWorktree,
            'generation'       => 1,
            'intended_marker'  => $marker->value(),
            'admitted_at'      => $now->format(self::TIMESTAMP)
        ]);
    }

    /**
     * @inheritDoc
     */
    public function recordIntentAudit(CheckoutLinkRequest $request, DateTimeImmutable $now): void
    {
        $this->connection->insert('checkout_link_intent_audit', [
            'operation_id' => $request->operationId->toString(),
            'action'       => 'checkout_link_intent_admitted',
            'recorded_at'  => $now->format(self::TIMESTAMP)
        ]);
    }

    /**
     * @inheritDoc
     */
    public function recordResult(CheckoutLinkResult $result): void
    {
        $this->connection->insert('checkout_link_results', [
            'operation_id' => $result->operationId->toString(),
            'project_id'   => $result->projectId->toString(),
            'host_id'      => $result->hostId->toString(),
            'checkout_id'  => $result->checkoutId->toString(),
            'worktree_id'  => $result->worktreeId->toString(),
            'generation'   => $result->generation
        ]);
    }

    /**
     * Computes the immutable request digest while keeping exact binding bytes for equality checks
     */
    private static function digest(string $request, string $binding, DateTimeImmutable $expiry): string
    {
        return hash('sha256', serialize(['human', 'link_checkout', 1, $request, $binding, $expiry->format('U.u')]));
    }

    /**
     * Reads an exact subject using one of the fixed internal predicates above
     */
    private function read(
        string $predicate,
        WorkspaceId $workspaceId,
        UserId $actorId,
        string $selector
    ): ?RetainedCheckoutLink {
        $sql = <<<'SQL'
SELECT p.request, p.binding, p.request_digest, p.issued_at, p.expires_at, p.confirmed_at, i.operation_id,
       i.checkout_id, i.worktree_id, i.common_directory, i.worktree_path, i.generation, i.intended_marker,
       r.operation_id AS result_id, r.project_id AS result_project, r.host_id AS result_host,
       r.checkout_id AS result_checkout, r.worktree_id AS result_worktree, r.generation AS result_generation
FROM checkout_link_proposals p LEFT JOIN checkout_link_intents i ON i.proposal_id = p.id
LEFT JOIN checkout_link_results r ON r.operation_id = i.operation_id
WHERE p.workspace_id = ? AND p.actor_id = ?
SQL;
        $row = $this->connection->fetchAssociative($sql.' AND '.$predicate, [
            $workspaceId->toString(), $actorId->toString(), $selector
        ]);
        if ($row === false) {
            return null;
        }
        $issuedAt = new DateTimeImmutable($row['issued_at']);
        $expiresAt = new DateTimeImmutable($row['expires_at']);
        $binding = base64_decode($row['binding'], true);
        if ($binding === false || $row['request_digest'] !== self::digest($row['request'], $binding, $expiresAt)) {
            throw new LogicException('Invalid retained checkout proposal.');
        }

        return new RetainedCheckoutLink(
            CheckoutLinkRequest::fromArray(json_decode($row['request'], true, 16, JSON_THROW_ON_ERROR)),
            $issuedAt,
            $expiresAt,
            $binding,
            $row['operation_id'] !== null && $row['result_id'] === null,
            $row['operation_id'] === null ? null : new CheckoutLinkReservation(
                CheckoutLinkOperationId::fromString($row['operation_id']),
                CheckoutId::fromString($row['checkout_id']),
                WorktreeId::fromString($row['worktree_id']),
                $row['common_directory'],
                $row['worktree_path'],
                (int) $row['generation'],
                $row['intended_marker']
            ),
            $row['result_id'] === null ? null : new CheckoutLinkResult(
                CheckoutLinkOperationId::fromString($row['result_id']),
                ProjectId::fromString($row['result_project']),
                HostId::fromString($row['result_host']),
                CheckoutId::fromString($row['result_checkout']),
                WorktreeId::fromString($row['result_worktree']),
                (int) $row['result_generation']
            ),
            isset($row['confirmed_at']) ? new DateTimeImmutable($row['confirmed_at']) : null
        );
    }

    /**
     * Maps only known checkout claim collisions to safe conflict
     *
     * @param string                    $table
     * @param array<string, int|string> $row
     */
    private function insert(string $table, array $row): void
    {
        try {
            $this->connection->insert($table, $row);
        } catch (UniqueConstraintViolationException $failure) {
            foreach (
                [
                'pk_checkout_link_proposal', 'uq_checkout_link_human_key', 'pk_checkout_link_intent',
                'uq_checkout_link_confirmation_consumption', 'uq_checkout_link_checkout_id',
                'uq_checkout_link_worktree_id', 'uq_checkout_link_common_directory', 'uq_checkout_link_worktree_path'
                ] as $constraint
            ) {
                if (str_contains($failure->getMessage(), 'unique constraint "'.$constraint.'"')) {
                    throw new CheckoutLinkConflict();
                }
            }
            throw $failure;
        }
    }
}
