<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Use Customer UIDs for the verified and pending email references of Portal accounts.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'PostgreSQL is required.');

        $this->addSql("SET LOCAL lock_timeout = '10s'");
        $this->addSql('LOCK TABLE darkwood_user, darkwood_bundle_customer IN ACCESS EXCLUSIVE MODE');
        $this->addSql('ALTER TABLE darkwood_user ADD COLUMN customer_uid VARCHAR(36), ADD COLUMN pending_customer_uid VARCHAR(36)');
        $this->addSql(<<<'SQL'
            UPDATE darkwood_user AS account
            SET customer_uid = CASE WHEN account.customer_id IS NOT NULL THEN customer.uid END,
                pending_customer_uid = CASE WHEN account.pending_customer_id IS NOT NULL THEN customer.uid END
            FROM darkwood_bundle_customer AS customer
            WHERE customer.id = COALESCE(account.customer_id, account.pending_customer_id)
            SQL);
        $this->addSql('ALTER TABLE darkwood_user ADD CONSTRAINT chk_user_has_one_customer_uid CHECK (num_nonnulls(customer_uid, pending_customer_uid) = 1)');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_customer_uid ON darkwood_user (customer_uid)');
        $this->addSql('CREATE INDEX idx_user_pending_customer_uid ON darkwood_user (pending_customer_uid)');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_email_customer_uid ON darkwood_user ((COALESCE(customer_uid, pending_customer_uid)))');
        $this->addSql('ALTER TABLE darkwood_user DROP COLUMN customer_id, DROP COLUMN pending_customer_id');
        $this->addSql('CREATE UNIQUE INDEX uniq_darkwood_customer_id ON darkwood_bundle_customer (id)');
        $this->addSql('ALTER TABLE darkwood_bundle_customer DROP CONSTRAINT darkwood_customer_pkey, ADD CONSTRAINT darkwood_customer_pkey PRIMARY KEY (uid)');
        $this->addSql('ALTER TABLE darkwood_user ADD CONSTRAINT fk_user_customer_uid FOREIGN KEY (customer_uid) REFERENCES darkwood_bundle_customer (uid)');
        $this->addSql('ALTER TABLE darkwood_user ADD CONSTRAINT fk_user_pending_customer_uid FOREIGN KEY (pending_customer_uid) REFERENCES darkwood_bundle_customer (uid)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'PostgreSQL is required.');

        $this->addSql("SET LOCAL lock_timeout = '10s'");
        $this->addSql('LOCK TABLE darkwood_user, darkwood_bundle_customer IN ACCESS EXCLUSIVE MODE');
        $this->addSql('ALTER TABLE darkwood_user ADD COLUMN customer_id INT, ADD COLUMN pending_customer_id INT');
        $this->addSql(<<<'SQL'
            UPDATE darkwood_user AS account
            SET customer_id = CASE WHEN account.customer_uid IS NOT NULL THEN customer.id END,
                pending_customer_id = CASE WHEN account.pending_customer_uid IS NOT NULL THEN customer.id END
            FROM darkwood_bundle_customer AS customer
            WHERE customer.uid = COALESCE(account.customer_uid, account.pending_customer_uid)
            SQL);
        $this->addSql('ALTER TABLE darkwood_user ADD CONSTRAINT chk_user_has_one_customer CHECK (num_nonnulls(customer_id, pending_customer_id) = 1)');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_customer ON darkwood_user (customer_id)');
        $this->addSql('CREATE INDEX idx_user_pending_customer ON darkwood_user (pending_customer_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_email_customer ON darkwood_user ((COALESCE(customer_id, pending_customer_id)))');
        $this->addSql('ALTER TABLE darkwood_user DROP COLUMN customer_uid, DROP COLUMN pending_customer_uid');
        $this->addSql('ALTER TABLE darkwood_bundle_customer DROP CONSTRAINT darkwood_customer_pkey, ADD CONSTRAINT darkwood_customer_pkey PRIMARY KEY USING INDEX uniq_darkwood_customer_id');
        $this->addSql('ALTER TABLE darkwood_user ADD CONSTRAINT fk_user_customer FOREIGN KEY (customer_id) REFERENCES darkwood_bundle_customer (id)');
        $this->addSql('ALTER TABLE darkwood_user ADD CONSTRAINT fk_user_pending_customer FOREIGN KEY (pending_customer_id) REFERENCES darkwood_bundle_customer (id)');
    }
}
