<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231053454 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Independent payment orders and permitted uses for credit lots';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE darks_checkout (
 ref varchar(32) PRIMARY KEY,
 owner varchar(36) NOT NULL REFERENCES darkwood_portal_user(uuid),
 provider varchar(20) NOT NULL, environment varchar(4) NOT NULL CHECK(environment IN ('test','live')),
 locale varchar(2) NOT NULL, version varchar(32) NOT NULL, plan int NOT NULL CHECK(plan>0), cents int NOT NULL CHECK(cents>0),
 monthly smallint NOT NULL CHECK(monthly IN (0,1)), purpose varchar(24) NOT NULL,
 customer varchar(64), payment varchar(64), subscription varchar(64), deadline timestamptz, attempted timestamptz,
 state varchar(16) NOT NULL DEFAULT 'new', created timestamptz NOT NULL DEFAULT now(),
 UNIQUE(provider,environment,payment), UNIQUE(provider,environment,subscription)
)
SQL);
        $this->addSql("CREATE UNIQUE INDEX darks_contract ON darks_checkout(owner) WHERE monthly=1 AND state IN ('new','open','active','review')");
        $this->addSql("ALTER TABLE darks_receipt ADD provider varchar(20) NOT NULL DEFAULT 'bonzai', ADD purpose varchar(24) NOT NULL DEFAULT 'creator', ADD grant_ref varchar(128) UNIQUE REFERENCES darkwood_portal_credit_movement(reference)");
        $this->addSql(<<<'SQL'
UPDATE darks_receipt r SET grant_ref=m.reference
FROM darkwood_portal_credit_movement m
WHERE m.owner=r.owner AND m.operation='grant' AND m.units=r.initial AND r.state<>'refused'
AND ((r.ends IS NOT NULL AND m.reference='cycle:'||r.invoice)
 OR (r.ends IS NULL AND m.reference IN ('bonzai:2168:'||r.purchase,'bonzai:9424:'||r.purchase)))
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne("SELECT EXISTS(SELECT FROM darks_checkout) OR EXISTS(SELECT FROM darks_receipt WHERE provider<>'bonzai')"), 'Preserve external payments');
        $this->addSql('DROP TABLE darks_checkout');
        $this->addSql('ALTER TABLE darks_receipt DROP COLUMN provider, DROP COLUMN purpose, DROP COLUMN grant_ref');
    }
}
