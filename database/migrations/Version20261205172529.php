<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Class Version20261205172529
 *
 * Retains explicit human confirmation separately from physical admission
 */
final class Version20261205172529 extends AbstractMigration
{
    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Record human confirmation of a retained native checkout proposal';
    }

    /**
     * @inheritDoc
     */
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE checkout_link_proposals ADD COLUMN confirmed_at TIMESTAMPTZ(6) DEFAULT NULL');
    }

    /**
     * @inheritDoc
     */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE checkout_link_proposals DROP COLUMN confirmed_at');
    }
}
