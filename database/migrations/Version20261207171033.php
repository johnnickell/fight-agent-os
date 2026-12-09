<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Class Version20261207171033
 *
 * Preserves the directional upstream descriptor without giving it an active source claim
 */
final class Version20261207171033 extends AbstractMigration
{
    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Distinguish explicit upstream relationships from claimed equivalent sources';
    }

    /**
     * @inheritDoc
     */
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
ALTER TABLE project_sources DROP CONSTRAINT project_sources_source_role_check,
    ADD CONSTRAINT ck_project_source_role CHECK (
        source_role IN ('primary', 'equivalent') OR (source_role = 'upstream' AND NOT active)
    )
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uq_project_upstream ON project_sources (project_id) WHERE source_role = 'upstream'
SQL);
    }

    /**
     * @inheritDoc
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Retain explicit upstream relationships.');
    }
}
