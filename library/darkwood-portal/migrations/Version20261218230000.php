<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218230000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE darkwood_portal_wallet (owner VARCHAR(36) NOT NULL, created TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (owner));
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE darkwood_portal_credit_package (sku VARCHAR(64) NOT NULL, units INT NOT NULL, price INT NOT NULL, enabled BOOLEAN NOT NULL, PRIMARY KEY (sku));
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE darkwood_portal_commerce_order (number VARCHAR(64) NOT NULL, owner VARCHAR(36) NOT NULL, sku VARCHAR(64) NOT NULL, units INT NOT NULL, amount INT NOT NULL, currency VARCHAR(3) NOT NULL, state VARCHAR(24) NOT NULL, refunded INT NOT NULL, created TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (number));
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE darkwood_portal_commerce_record (origin VARCHAR(96) NOT NULL, legacy_key VARCHAR(128) NOT NULL, payload JSONB NOT NULL, checksum VARCHAR(64) NOT NULL, created TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (origin, legacy_key));
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE darkwood_portal_credit_movement (reference VARCHAR(128) NOT NULL, owner VARCHAR(36) NOT NULL, bucket VARCHAR(12) NOT NULL, operation VARCHAR(16) NOT NULL, source VARCHAR(16) NOT NULL, destination VARCHAR(16) NOT NULL, units INT NOT NULL, parent VARCHAR(128) DEFAULT NULL, actor VARCHAR(80) NOT NULL, reason VARCHAR(240) NOT NULL, expires TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (reference));
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE darkwood_portal_commerce_customer (owner VARCHAR(36) NOT NULL, legacy_key VARCHAR(64) NOT NULL, created TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (owner));
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX UNIQ_C41AFA8055573495 ON darkwood_portal_commerce_customer (legacy_key);
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE darkwood_portal_commerce_notification (reference VARCHAR(128) NOT NULL, order_number VARCHAR(64) NOT NULL, outcome VARCHAR(24) NOT NULL, amount INT NOT NULL, processed BOOLEAN NOT NULL, created TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (reference));
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE darkwood_portal_credit_package ADD CHECK (units>0 AND price>0);
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE darkwood_portal_commerce_order ADD CHECK (units>0 AND amount>0 AND refunded BETWEEN 0 AND amount);
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE darkwood_portal_credit_movement ADD CHECK (units>0 AND bucket IN ('paid','promo') AND source<>destination AND source IN ('issuer','available','reserved','spent') AND destination IN ('issuer','available','reserved','spent'));
SQL);
        $this->addSql(<<<'SQL'
CREATE FUNCTION portal_ledger_guard() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'Immutable ledger'; END $$;
SQL);
        $this->addSql(<<<'SQL'
CREATE TRIGGER portal_ledger_guard BEFORE DELETE OR UPDATE OR TRUNCATE ON darkwood_portal_credit_movement FOR EACH STATEMENT EXECUTE FUNCTION portal_ledger_guard();
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Restore a verified backup to preserve credit history.');
    }
}
