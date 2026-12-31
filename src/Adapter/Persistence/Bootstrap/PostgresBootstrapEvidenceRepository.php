<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Bootstrap;

use App\Adapter\Persistence\Locking\AuthorizationReferenceFences;
use App\Application\Bootstrap\BootstrapEvidenceLookup;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEligibility;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEvidence;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEvidenceRepository;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use LogicException;

/**
 * Class PostgresBootstrapEvidenceRepository
 *
 * Keeps permanent installation evidence on the guarded account transaction
 */
final readonly class PostgresBootstrapEvidenceRepository implements
    BootstrapEvidenceLookup,
    BootstrapEvidenceRepository
{
    /**
     * Constructs PostgresBootstrapEvidenceRepository
     */
    public function __construct(
        private Connection $connection,
        private AuthorizationReferenceFences $referenceFences,
        private RoleId $superAdminRoleId
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getEligibilityUnderGuard(): BootstrapEligibility
    {
        $this->holdGuard();
        if ($this->connection->fetchOne('SELECT 1 FROM super_admin_bootstrap') !== false) {
            return BootstrapEligibility::COMMITTED;
        }
        if ($this->connection->fetchOne('SELECT 1 FROM activation_grants WHERE bootstrap LIMIT 1') !== false) {
            return BootstrapEligibility::PENDING;
        }

        $occupied = $this->connection->fetchOne(
            <<<'SQL'
SELECT 1 FROM user_role_assignments a JOIN roles r ON r.id = a.role_id
WHERE a.role_id = ? OR r.name = ?
LIMIT 1
SQL,
            [$this->superAdminRoleId->toString(), Role::SUPER_ADMIN_NAME]
        );

        if ($occupied !== false) {
            return BootstrapEligibility::OCCUPIED;
        }

        // Restoring into the existing target without --create preserves the database fence.
        $restoreFenced = $this->connection->fetchOne(<<<'SQL'
SELECT 1 FROM pg_catalog.pg_db_role_setting
WHERE setdatabase = (SELECT oid FROM pg_catalog.pg_database WHERE datname = current_database())
  AND setrole = 0 AND 'fight.bootstrap_restore=blocked' = ANY(setconfig)
SQL);

        return $restoreFenced === false ? BootstrapEligibility::ELIGIBLE : BootstrapEligibility::UNKNOWN;
    }

    /**
     * @inheritDoc
     */
    public function add(BootstrapEvidence $evidence): void
    {
        $this->holdGuard();
        $this->connection->insert('super_admin_bootstrap', [
            'singleton'              => 'true',
            'system_id'              => $evidence->systemId->toString(),
            'user_id'                => $evidence->userId->toString(),
            'activation_delivery_id' => $evidence->activationDeliveryId->toString(),
            'occurred_at'            => $evidence->occurredAt
                ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.uP')
        ]);
    }

    /**
     * @inheritDoc
     */
    public function findOriginalDelivery(UserId $userId): ?ActivationDeliveryId
    {
        return $this->connection->transactional(function () use ($userId): ?ActivationDeliveryId {
            $this->holdGuard();
            $stored = $this->connection->fetchOne(
                'SELECT activation_delivery_id FROM super_admin_bootstrap WHERE user_id = ?',
                [$userId->toString()]
            );
            if ($stored === false) {
                return null;
            }
            if (!is_string($stored)) {
                throw new LogicException('Invalid bootstrap evidence.');
            }

            return ActivationDeliveryId::fromString($stored);
        });
    }

    /**
     * Acquires the existing catalog and membership write fences in their normal order
     */
    private function holdGuard(): void
    {
        $this->referenceFences->holdPermissionReferences();
        $this->referenceFences->holdRoleReferences();
    }
}
