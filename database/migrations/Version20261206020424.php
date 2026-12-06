<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Class Version20261206020424
 *
 * Prevents a second Checkout claim for the same observed Git common directory on a Host
 */
final class Version20261206020424 extends AbstractMigration
{
    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Claim an activation-bound Git common-directory observation once per Host';
    }

    /**
     * @inheritDoc
     */
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
ALTER TABLE checkouts ADD CONSTRAINT uq_checkout_host_observation UNIQUE (host_id, common_identity)
SQL);
    }

    /**
     * @inheritDoc
     */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE checkouts DROP CONSTRAINT uq_checkout_host_observation');
    }
}
