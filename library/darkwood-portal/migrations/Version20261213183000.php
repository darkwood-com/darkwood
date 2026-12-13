<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213183000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store an optional language preference on Portal accounts.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE darkwood_portal_user ADD locale VARCHAR(5) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE darkwood_portal_user DROP COLUMN locale');
    }
}
