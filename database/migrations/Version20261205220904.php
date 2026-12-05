<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Class Version20261205220904
 *
 * Persists database-only Checkout and Worktree links
 */
final class Version20261205220904 extends AbstractMigration
{
    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Create confirmed physical links, locator history and Dashboard designation';
    }

    /**
     * @inheritDoc
     */
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
ALTER TABLE projects ADD checkout_revision INTEGER NOT NULL DEFAULT 1 CHECK (checkout_revision > 0)
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE checkouts (
    id UUID PRIMARY KEY,
    workspace_id UUID NOT NULL,
    project_id UUID NOT NULL,
    host_id UUID NOT NULL,
    common_path TEXT NOT NULL,
    common_path_key CHAR(64) NOT NULL,
    common_identity CHAR(64) NOT NULL,
    CONSTRAINT uq_checkout_host_location UNIQUE (host_id, common_path_key),
    UNIQUE (project_id, host_id, id),
    FOREIGN KEY (workspace_id, project_id) REFERENCES projects (workspace_id, id),
    FOREIGN KEY (workspace_id, host_id) REFERENCES hosts (workspace_id, id)
)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE worktrees (
    id UUID PRIMARY KEY,
    project_id UUID NOT NULL,
    host_id UUID NOT NULL,
    checkout_id UUID NOT NULL,
    root_locator TEXT NOT NULL,
    relative_path TEXT NOT NULL,
    worktree_path TEXT NOT NULL,
    worktree_path_key CHAR(64) NOT NULL,
    worktree_identity CHAR(64) NOT NULL,
    approval_identity CHAR(64) NOT NULL,
    designated BOOLEAN NOT NULL DEFAULT FALSE,
    CONSTRAINT uq_worktree_host_location UNIQUE (host_id, worktree_path_key),
    FOREIGN KEY (project_id, host_id, checkout_id) REFERENCES checkouts (project_id, host_id, id)
)
SQL);
        $this->addSql('CREATE UNIQUE INDEX uq_project_designated_worktree ON worktrees (project_id) WHERE designated');
        $this->addSql('CREATE INDEX ix_project_worktrees ON worktrees (project_id, id)');
        $this->addSql(<<<'SQL'
CREATE TABLE checkout_link_history (
    revision_id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    worktree_id UUID NOT NULL REFERENCES worktrees (id),
    actor_id UUID NOT NULL,
    action TEXT NOT NULL CHECK (action IN ('checkout_linked', 'worktree_linked', 'worktree_designated')),
    locator TEXT NOT NULL,
    evidence_digest CHAR(64) NOT NULL,
    occurred_at TIMESTAMPTZ NOT NULL
)
SQL);
    }

    /**
     * @inheritDoc
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Removing confirmed links and history loses needed data.');
    }
}
