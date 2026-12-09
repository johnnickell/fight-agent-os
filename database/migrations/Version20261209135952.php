<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Class Version20261209135952
 *
 * Adds the Common event log and transactionally current Wayfinder state
 */
final class Version20261209135952 extends AbstractMigration
{
    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Store authoritative Wayfinder events, payloads, reference allocation, current state and required audit';
    }

    /**
     * @inheritDoc
     */
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE event_store_events (
    global_position BIGINT PRIMARY KEY CHECK (global_position > 0),
    aggregate_name VARCHAR(255) NOT NULL,
    aggregate_identifier VARCHAR(255) NOT NULL,
    stream_version INTEGER NOT NULL CHECK (stream_version > 0),
    event_name VARCHAR(255) NOT NULL,
    schema_version INTEGER NOT NULL CHECK (schema_version > 0),
    payload TEXT NOT NULL,
    message_id VARCHAR(36) NOT NULL,
    message_timestamp VARCHAR(32) NOT NULL,
    message_meta TEXT NOT NULL,
    CONSTRAINT event_store_stream_version_unique UNIQUE (aggregate_name, aggregate_identifier, stream_version),
    CONSTRAINT event_store_message_id_unique UNIQUE (message_id)
)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE event_store_global_position (
    singleton SMALLINT PRIMARY KEY CHECK (singleton = 1),
    position BIGINT NOT NULL CHECK (position >= 0)
)
SQL);
        $this->addSql('INSERT INTO event_store_global_position (singleton, position) VALUES (1, 0)');
        $this->addSql(<<<'SQL'
CREATE TABLE wayfinder_payloads (
    content_key TEXT PRIMARY KEY,
    payload JSONB NOT NULL
)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE wayfinder_maps (
    id UUID CONSTRAINT pk_wayfinder_maps PRIMARY KEY,
    project_id UUID NOT NULL REFERENCES projects(id),
    slug VARCHAR(80) COLLATE "C" NOT NULL CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
    destination TEXT NOT NULL,
    done_condition TEXT NOT NULL,
    stream_version INTEGER NOT NULL CHECK (stream_version > 0),
    active BOOLEAN NOT NULL,
    CONSTRAINT uq_wayfinder_map_project_identity UNIQUE (project_id, id),
    CONSTRAINT uq_wayfinder_map_project_slug UNIQUE (project_id, slug)
)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE wayfinder_ticket_counters (
    project_id UUID PRIMARY KEY REFERENCES projects(id),
    allocated BIGINT NOT NULL CHECK (allocated > 0)
)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE wayfinder_tickets (
    id UUID CONSTRAINT pk_wayfinder_tickets PRIMARY KEY,
    project_id UUID NOT NULL,
    map_id UUID NOT NULL,
    reference_number BIGINT NOT NULL CHECK (reference_number > 0),
    question TEXT NOT NULL,
    boundary TEXT NOT NULL,
    stream_version INTEGER NOT NULL CHECK (stream_version > 0),
    CONSTRAINT fk_wayfinder_ticket_parent FOREIGN KEY (project_id, map_id) REFERENCES wayfinder_maps(project_id, id),
    CONSTRAINT uq_wayfinder_ticket_project_reference UNIQUE (project_id, reference_number)
)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX ix_wayfinder_ticket_map_reference ON wayfinder_tickets (project_id, map_id, reference_number)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE wayfinder_creation_audit (
    event_id VARCHAR(36) PRIMARY KEY REFERENCES event_store_events(message_id),
    workspace_id UUID NOT NULL,
    project_id UUID NOT NULL,
    action VARCHAR(32) NOT NULL CHECK (action IN ('wayfinder_map_created', 'wayfinder_ticket_created')),
    aggregate_id UUID NOT NULL,
    command_id UUID NOT NULL,
    actor_type VARCHAR(8) NOT NULL CHECK (actor_type IN ('user', 'agent', 'system')),
    actor_id UUID NOT NULL,
    created_at TIMESTAMPTZ(6) NOT NULL,
    CONSTRAINT fk_wayfinder_creation_audit_scope FOREIGN KEY (workspace_id, project_id)
        REFERENCES projects(workspace_id, id)
)
SQL);
    }

    /**
     * @inheritDoc
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Retain authoritative Wayfinder history, references and audit.');
    }
}
