<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Class Version20261207170427
 *
 * Enables Project lifecycle and append-only change history without rewriting registrations or links
 */
final class Version20261207170427 extends AbstractMigration
{
    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Enable Project lifecycle transitions and audited source changes';
    }

    /**
     * @inheritDoc
     */
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
ALTER TABLE projects DROP CONSTRAINT ck_project_active_lifecycle,
    ADD CONSTRAINT ck_project_lifecycle CHECK (lifecycle IN ('active', 'archived'))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE workspace_audit DROP CONSTRAINT workspace_audit_action_check,
    DROP CONSTRAINT workspace_audit_predecessor_revision_check,
    DROP CONSTRAINT workspace_audit_result_revision_check,
    DROP CONSTRAINT workspace_audit_result_code_check,
    ADD COLUMN project_change JSONB,
    ADD CONSTRAINT ck_workspace_audit_change CHECK (
        (action IN ('workspace_bootstrapped', 'repository_registered', 'project_registered')
            AND predecessor_revision = 0 AND result_revision = 1 AND result_code = 'created'
            AND project_change IS NULL)
        OR (action IN ('project_archived', 'project_restored', 'project_source_changed')
            AND project_id IS NOT NULL AND predecessor_revision > 0 AND result_revision = predecessor_revision + 1
            AND result_code = 'changed' AND project_change IS NOT NULL)
    )
SQL);
    }

    /**
     * @inheritDoc
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Retain archived registrations and their change history.');
    }
}
