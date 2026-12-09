<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Class Version20261207175234
 *
 * Keeps superseded Checkout and Worktree rows without their live location claims
 */
final class Version20261207175234 extends AbstractMigration
{
    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Retain superseded physical identities and release their location claims';
    }

    /**
     * @inheritDoc
     */
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE checkouts ALTER COLUMN common_path_key DROP NOT NULL');
        $this->addSql('ALTER TABLE worktrees ALTER COLUMN worktree_path_key DROP NOT NULL');
        $this->addSql(<<<'SQL'
ALTER TABLE checkout_link_history DROP CONSTRAINT ck_checkout_link_history_action,
    ADD CONSTRAINT ck_checkout_link_history_action CHECK (action IN (
        'checkout_linked', 'worktree_linked', 'worktree_designated', 'checkout_relinked', 'worktree_relinked',
        'checkout_superseded'
    ))
SQL);
    }

    /**
     * @inheritDoc
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Retain superseded physical identities and history.');
    }
}
