<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Repository;

use App\Domain\Authorization\MembershipEvidenceRepository;
use App\Domain\Authorization\OperatorMembershipEvidence;
use App\Domain\Invitation\InvitationAttributionRepository;
use App\Domain\Invitation\InvitationRoleEvidence;
use App\Domain\Invitation\OperatorInvitationAttribution;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidence;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
use InvalidArgumentException;
use LogicException;

/**
 * Class PostgresAuditEvidenceRepository
 *
 * Appends canonical evidence on the same connection as the audited mutation
 */
final readonly class PostgresAuditEvidenceRepository implements
    AuditEvidenceRepository,
    InvitationAttributionRepository,
    MembershipEvidenceRepository
{
    /**
     * Constructs PostgresAuditEvidenceRepository
     */
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @inheritDoc
     */
    public function add(
        AuditEvidence|OperatorMembershipEvidence|InvitationRoleEvidence|OperatorInvitationAttribution $evidence
    ): void {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Audit evidence requires an enclosing transaction.');
        }

        if ($evidence instanceof AuditEvidence) {
            // Retain the complete package record, including explicit actor and subject kinds.
            $payload = $evidence->toArray();
            $actorId = $payload['actor']['id'];
            $action = $payload['action'];
            $subjectType = $payload['subject']['kind'];
            $subjectId = $payload['subject']['id'];
            $context = $payload;
        } elseif ($evidence instanceof InvitationRoleEvidence) {
            $actorId = $evidence->getActorId()->toString();
            $action = 'user.invitation_role_confirmed';
            $subjectType = 'user';
            $subjectId = $evidence->getUserId()->toString();
            $context = [
                'role_id' => $evidence->getRoleId()->toString(),
                'result'  => 'membership_confirmed'
            ];
        } elseif ($evidence instanceof OperatorInvitationAttribution) {
            $actorId = $evidence->actorId();
            $action = 'user.console_invitation_recorded';
            $subjectType = 'user';
            $subjectId = $evidence->userId()->toString();
            $context = ['invocation_id' => $evidence->invocationId()->toString()];
        } else {
            $actorId = $evidence->actorId();
            $action = 'user.console_role_assigned';
            $subjectType = 'user';
            $subjectId = $evidence->userId()->toString();
            $context = [
                'role_id'       => $evidence->roleId()->toString(),
                'result'        => 'membership_confirmed',
                'invocation_id' => $evidence->invocationId()->toString()
            ];
        }

        $json = json_encode($context, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (strlen($json) > 4096) {
            throw new InvalidArgumentException('Audit evidence exceeds its storage bound.');
        }

        $this->connection->insert('audit_evidence', [
            'actor_id'     => $actorId,
            'action'       => $action,
            'subject_type' => $subjectType,
            'subject_id'   => $subjectId,
            'context'      => $json
        ]);
    }
}
