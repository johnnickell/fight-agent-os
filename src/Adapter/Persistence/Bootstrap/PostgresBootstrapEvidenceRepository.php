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
        private AuthorizationReferenceFences $referenceFences
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getEligibilityUnderGuard(): BootstrapEligibility
    {
        $this->referenceFences->holdBootstrapEligibility();
        if ($this->connection->fetchOne('SELECT 1 FROM super_admin_bootstrap') !== false) {
            return BootstrapEligibility::COMMITTED;
        }
        if ($this->connection->fetchOne('SELECT 1 FROM activation_grants WHERE bootstrap LIMIT 1') !== false) {
            return BootstrapEligibility::PENDING;
        }

        if ($this->connection->fetchOne('SELECT 1 FROM users LIMIT 1') !== false) {
            return BootstrapEligibility::OCCUPIED;
        }

        // Restoring into the existing target without --create preserves the database fence.
        $restoreFenced = $this->connection->fetchOne(<<<'SQL'
SELECT 1 FROM pg_catalog.pg_database
WHERE datname = current_database()
  AND pg_catalog.shobj_description(oid, 'pg_database') = 'Fight Agent OS: bootstrap blocked by restore'
SQL);

        return $restoreFenced === false ? BootstrapEligibility::ELIGIBLE : BootstrapEligibility::UNKNOWN;
    }

    /**
     * @inheritDoc
     */
    public function add(BootstrapEvidence $evidence): void
    {
        $this->referenceFences->holdBootstrapEligibility();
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
            $this->referenceFences->holdBootstrapEligibility();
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
}
