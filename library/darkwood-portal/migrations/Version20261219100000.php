<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219100000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE darkwood_portal_commerce_payment (order_number VARCHAR(64) NOT NULL, currency VARCHAR(3) NOT NULL, amount INT NOT NULL, state VARCHAR(24) NOT NULL, refunded INT NOT NULL, PRIMARY KEY (order_number));
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE darkwood_portal_commerce_product (code VARCHAR(255) NOT NULL, enabled BOOLEAN NOT NULL, translations_json JSON NOT NULL, media JSON NOT NULL, PRIMARY KEY (code));
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE darkwood_portal_commerce_payment ADD CHECK (amount>0 AND refunded BETWEEN 0 AND amount)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO darkwood_portal_commerce_payment SELECT number,currency,amount,CASE state WHEN 'paid' THEN 'completed' WHEN 'partial' THEN 'completed' WHEN 'refused' THEN 'failed' WHEN 'pending' THEN 'new' ELSE state END,refunded FROM darkwood_portal_commerce_order
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO darkwood_portal_commerce_product VALUES ('credit',false,'{"fr":"Darks","en":"Darks","de":"Darks"}','[]')
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Restore a verified backup to preserve credit history.');
    }
}
