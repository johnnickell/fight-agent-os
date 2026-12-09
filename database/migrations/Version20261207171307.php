<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Class Version20261207171307
 *
 * Retains reconfirmed locators alongside initial link and designation history
 */
final class Version20261207171307 extends AbstractMigration
{
    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Retain audit history for confirmed checkout moves and remounts';
    }

    /**
     * @inheritDoc
     */
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
ALTER TABLE checkout_link_history DROP CONSTRAINT checkout_link_history_action_check,
    ADD CONSTRAINT ck_checkout_link_history_action CHECK (action IN (
        'checkout_linked', 'worktree_linked', 'worktree_designated', 'checkout_relinked', 'worktree_relinked'
    ))
SQL);
    }

    /**
     * @inheritDoc
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Retain confirmed locator history.');
    }
}
