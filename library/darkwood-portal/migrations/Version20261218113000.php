<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218113000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE darkwood_portal_commerce_offer (product_code VARCHAR(255) NOT NULL, variant_code VARCHAR(255) NOT NULL, channel_code VARCHAR(255) NOT NULL, currency VARCHAR(3) NOT NULL, price INT NOT NULL CHECK (price >= 0), PRIMARY KEY (variant_code, channel_code))');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT FROM darkwood_portal_commerce_offer)'), 'Preserve the catalog first.');
        $this->addSql('DROP TABLE darkwood_portal_commerce_offer');
    }
}
