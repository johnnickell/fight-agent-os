<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Class Version20261204154205
 *
 * Stores finalized first links, original operation results and initial locator history
 */
final class Version20261204154205 extends AbstractMigration
{
    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Store first Checkout and Worktree links with exact original results and audit';
    }

    /**
     * @inheritDoc
     */
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
ALTER TABLE checkout_link_intents
    ADD CONSTRAINT uq_checkout_reserved_identity UNIQUE (operation_id, host_id, checkout_id, generation),
    ADD CONSTRAINT uq_worktree_reserved_identity UNIQUE (operation_id, checkout_id, worktree_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE checkouts (
    id UUID CONSTRAINT pk_checkouts PRIMARY KEY,
    workspace_id UUID NOT NULL,
    project_id UUID NOT NULL,
    host_id UUID NOT NULL,
    operation_id UUID NOT NULL,
    root_locator VARCHAR(37) NOT NULL,
    common_directory TEXT COLLATE "C" NOT NULL CHECK (octet_length(common_directory) BETWEEN 1 AND 2048),
    generation INTEGER NOT NULL CHECK (generation > 0),
    revision INTEGER NOT NULL CHECK (revision > 0),
    CONSTRAINT fk_checkout_project FOREIGN KEY (workspace_id, project_id) REFERENCES projects (workspace_id, id),
    CONSTRAINT fk_checkout_host FOREIGN KEY (workspace_id, host_id) REFERENCES hosts (workspace_id, id),
    CONSTRAINT fk_checkout_reserved_identity FOREIGN KEY (operation_id, host_id, id, generation)
        REFERENCES checkout_link_intents (operation_id, host_id, checkout_id, generation)
)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE worktrees (
    id UUID CONSTRAINT pk_worktrees PRIMARY KEY,
    checkout_id UUID NOT NULL REFERENCES checkouts (id),
    operation_id UUID NOT NULL,
    worktree_path TEXT COLLATE "C" NOT NULL CHECK (octet_length(worktree_path) BETWEEN 1 AND 2048),
    admin_directory TEXT COLLATE "C" NOT NULL CHECK (octet_length(admin_directory) BETWEEN 1 AND 4096),
    revision INTEGER NOT NULL CHECK (revision > 0),
    CONSTRAINT fk_worktree_reserved_identity FOREIGN KEY (operation_id, checkout_id, id)
        REFERENCES checkout_link_intents (operation_id, checkout_id, worktree_id)
)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE checkout_link_results (
    operation_id UUID CONSTRAINT pk_checkout_link_results PRIMARY KEY,
    project_id UUID NOT NULL REFERENCES projects (id),
    host_id UUID NOT NULL,
    checkout_id UUID NOT NULL REFERENCES checkouts (id),
    worktree_id UUID NOT NULL REFERENCES worktrees (id),
    generation INTEGER NOT NULL,
    CONSTRAINT fk_result_checkout_reservation FOREIGN KEY (operation_id, host_id, checkout_id, generation)
        REFERENCES checkout_link_intents (operation_id, host_id, checkout_id, generation),
    CONSTRAINT fk_result_worktree_reservation FOREIGN KEY (operation_id, checkout_id, worktree_id)
        REFERENCES checkout_link_intents (operation_id, checkout_id, worktree_id)
)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE checkout_link_completion_audit (
    operation_id UUID PRIMARY KEY REFERENCES checkout_link_results (operation_id),
    actor_id UUID NOT NULL,
    executor_id UUID NOT NULL,
    recorded_at TIMESTAMPTZ NOT NULL,
    root_locator VARCHAR(37) NOT NULL,
    common_directory TEXT COLLATE "C" NOT NULL CHECK (octet_length(common_directory) BETWEEN 1 AND 2048),
    worktree_path TEXT COLLATE "C" NOT NULL CHECK (octet_length(worktree_path) BETWEEN 1 AND 2048),
    admin_directory TEXT COLLATE "C" NOT NULL CHECK (octet_length(admin_directory) BETWEEN 1 AND 4096),
    checkout_revision INTEGER NOT NULL CHECK (checkout_revision = 1),
    worktree_revision INTEGER NOT NULL CHECK (worktree_revision = 1)
)
SQL);
    }

    /**
     * @inheritDoc
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Removing links would lose original results and history.');
    }
}
