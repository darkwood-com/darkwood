<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231040000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bonzai receipts, billed periods, consumption and permanent reading rights';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS darks_receipt (
 invoice varchar(64) PRIMARY KEY, purchase varchar(32) NOT NULL, owner varchar(36) NOT NULL REFERENCES darkwood_portal_user(uuid),
 plan int NOT NULL, cents int NOT NULL CHECK(cents>0), price_id varchar(64) NOT NULL,
 initial int NOT NULL CHECK(initial>0), remaining int NOT NULL CHECK(remaining BETWEEN 0 AND initial),
 starts timestamptz, ends timestamptz, state varchar(16) NOT NULL CHECK(state IN ('paid','expired','refunded','dispute','refused')),
 created timestamptz NOT NULL DEFAULT now(),
 CHECK((starts IS NULL AND ends IS NULL) OR (starts IS NOT NULL AND ends IS NOT NULL AND ends>starts)))
SQL);
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS darks_once ON darks_receipt(purchase) WHERE ends IS NULL');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS darks_cycle ON darks_receipt(purchase,starts) WHERE ends IS NOT NULL');
        $this->addSql('CREATE INDEX IF NOT EXISTS darks_owner ON darks_receipt(owner,ends)');
        $this->addSql('CREATE TABLE IF NOT EXISTS darks_decision (invoice varchar(64) REFERENCES darks_receipt(invoice), action varchar(16), reviewer varchar(36) NOT NULL, created timestamptz NOT NULL DEFAULT now(), PRIMARY KEY(invoice,action))');
        $this->addSql('CREATE TABLE IF NOT EXISTS darks_read (owner varchar(36) REFERENCES darkwood_portal_user(uuid), article int NOT NULL, units int NOT NULL CHECK(units>0), created timestamptz NOT NULL DEFAULT now(), PRIMARY KEY(owner,article))');
        $this->addSql('CREATE TABLE IF NOT EXISTS darks_allocation (movement varchar(128) PRIMARY KEY REFERENCES darkwood_portal_credit_movement(reference), invoice varchar(64) REFERENCES darks_receipt(invoice), owner varchar(36) NOT NULL, article int NOT NULL, FOREIGN KEY(owner,article) REFERENCES darks_read(owner,article))');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS(SELECT FROM darks_read UNION ALL SELECT FROM darks_receipt)'), 'Keep recorded rights and invoices');
        $this->addSql('DROP TABLE darks_allocation,darks_read,darks_decision,darks_receipt');
    }
}
