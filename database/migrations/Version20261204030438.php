<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Class Version20261204030438
 *
 * Persists first-link proposals and transaction A state without enabling marker writes
 */
final class Version20261204030438 extends AbstractMigration
{
    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Retain exact checkout confirmation and reserve first-link intent';
    }

    /**
     * @inheritDoc
     */
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE checkout_link_proposals (
    id UUID CONSTRAINT pk_checkout_link_proposal PRIMARY KEY,
    workspace_id UUID NOT NULL,
    project_id UUID NOT NULL,
    host_id UUID NOT NULL,
    actor_id UUID NOT NULL,
    idempotency_key TEXT COLLATE "C" NOT NULL CHECK (idempotency_key ~ '^[A-Za-z0-9_-]{1,128}$'),
    request TEXT NOT NULL CHECK (octet_length(request) <= 32768),
    binding TEXT NOT NULL CHECK (octet_length(binding) <= 550000),
    request_digest VARCHAR(64) NOT NULL,
    issued_at TIMESTAMPTZ NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    CONSTRAINT ck_checkout_proposal_expiry CHECK (expires_at = issued_at + INTERVAL '10 minutes'),
    CONSTRAINT uq_checkout_link_human_key UNIQUE (workspace_id, actor_id, idempotency_key),
    CONSTRAINT uq_checkout_proposal_subject UNIQUE (id, host_id),
    CONSTRAINT fk_checkout_proposal_project FOREIGN KEY (workspace_id, project_id)
        REFERENCES projects (workspace_id, id),
    CONSTRAINT fk_checkout_proposal_host FOREIGN KEY (workspace_id, host_id) REFERENCES hosts (workspace_id, id)
)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE checkout_link_intents (
    operation_id UUID CONSTRAINT pk_checkout_link_intent PRIMARY KEY,
    proposal_id UUID NOT NULL CONSTRAINT uq_checkout_link_confirmation_consumption UNIQUE,
    host_id UUID NOT NULL,
    checkout_id UUID NOT NULL CONSTRAINT uq_checkout_link_checkout_id UNIQUE,
    worktree_id UUID NOT NULL CONSTRAINT uq_checkout_link_worktree_id UNIQUE,
    common_directory TEXT COLLATE "C" NOT NULL CHECK (octet_length(common_directory) BETWEEN 1 AND 2048),
    worktree_path TEXT COLLATE "C" NOT NULL CHECK (octet_length(worktree_path) BETWEEN 1 AND 2048),
    generation INTEGER NOT NULL CHECK (generation = 1),
    intended_marker TEXT NOT NULL CHECK (octet_length(intended_marker) <= 512),
    admitted_at TIMESTAMPTZ NOT NULL,
    CONSTRAINT uq_checkout_link_common_directory UNIQUE (host_id, common_directory),
    CONSTRAINT uq_checkout_link_worktree_path UNIQUE (host_id, worktree_path),
    CONSTRAINT fk_checkout_link_intent_subject FOREIGN KEY (proposal_id, host_id)
        REFERENCES checkout_link_proposals (id, host_id)
)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE checkout_link_intent_audit (
    operation_id UUID PRIMARY KEY REFERENCES checkout_link_intents (operation_id),
    action TEXT NOT NULL CHECK (action = 'checkout_link_intent_admitted'),
    recorded_at TIMESTAMPTZ NOT NULL
)
SQL);
    }

    /**
     * @inheritDoc
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Removing checkout operations and audit loses needed data.');
    }
}
