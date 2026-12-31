<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Class Version20261229223503
 */
final class Version20261229223503 extends AbstractMigration
{
    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Stores the atomic bootstrap marker and permanent installation record';
    }

    /**
     * @inheritDoc
     */
    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'This migration requires PostgreSQL.'
        );
        $this->addSql('ALTER TABLE activation_grants ADD bootstrap BOOLEAN NOT NULL DEFAULT FALSE');
        $this->addSql('ALTER TABLE activation_grants ALTER COLUMN bootstrap DROP DEFAULT');
        $this->addSql(<<<'SQL'
ALTER TABLE activation_grants ADD CONSTRAINT ck_activation_grant_bootstrap_origin
    CHECK (NOT bootstrap OR origin = 'private_invitation')
SQL);
        // No lifecycle foreign keys: the installation remains closed after User or grant removal.
        $this->addSql(<<<'SQL'
CREATE TABLE super_admin_bootstrap (
    singleton BOOLEAN PRIMARY KEY DEFAULT TRUE CHECK (singleton),
    system_id UUID NOT NULL,
    user_id UUID NOT NULL,
    activation_delivery_id UUID NOT NULL,
    occurred_at TIMESTAMP(6) WITH TIME ZONE NOT NULL
)
SQL);
        // Reuse the immutable-claim trigger function retained by the historical migration.
        $this->addSql(<<<'SQL'
CREATE TRIGGER immutable_super_admin_bootstrap BEFORE UPDATE OR DELETE ON super_admin_bootstrap
FOR EACH ROW EXECUTE FUNCTION prevent_bootstrap_claim_change()
SQL);
    }

    /**
     * @inheritDoc
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Bootstrap evidence must survive rollback.');
    }
}
