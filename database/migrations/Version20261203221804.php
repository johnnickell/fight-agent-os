<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Class Version20261203221804
 */
final class Version20261203221804 extends AbstractMigration
{
    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Persist explicit initial Host identity and enrollment audit';
    }

    /**
     * @inheritDoc
     */
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE hosts (
    id UUID PRIMARY KEY,
    workspace_id UUID NOT NULL CONSTRAINT fk_host_workspace REFERENCES workspaces (id),
    installation_slot TEXT NOT NULL CONSTRAINT uq_hosts_installation_slot UNIQUE,
    enrolled_at TIMESTAMPTZ NOT NULL,
    revision INTEGER NOT NULL CONSTRAINT ck_host_positive_revision CHECK (revision > 0),
    CONSTRAINT ck_host_initial_slot CHECK (installation_slot = 'initial'),
    CONSTRAINT uq_host_workspace_identity UNIQUE (workspace_id, id)
)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE host_enrollment_audit (
    id UUID PRIMARY KEY,
    workspace_id UUID NOT NULL,
    host_id UUID NOT NULL CONSTRAINT uq_host_enrollment_audit_host UNIQUE,
    actor_type TEXT NOT NULL CONSTRAINT ck_host_enrollment_actor_type CHECK (actor_type = 'installation_operator'),
    actor_id UUID NOT NULL,
    action TEXT NOT NULL CONSTRAINT ck_host_enrollment_action CHECK (action = 'host_enrolled'),
    predecessor_revision INTEGER NOT NULL,
    result_revision INTEGER NOT NULL,
    result_code TEXT NOT NULL CONSTRAINT ck_host_enrollment_result CHECK (result_code = 'created'),
    created_at TIMESTAMPTZ NOT NULL,
    CONSTRAINT ck_host_enrollment_revision CHECK (predecessor_revision = 0 AND result_revision = 1),
    CONSTRAINT fk_host_enrollment_scope FOREIGN KEY (workspace_id, host_id) REFERENCES hosts (workspace_id, id)
)
SQL);
    }

    /**
     * @inheritDoc
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Removing enrolled Host identities and audit loses needed data.');
    }
}
