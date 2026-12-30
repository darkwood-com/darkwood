<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230220129 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Grimoire S0';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE album_edition (
 edition smallint NOT NULL, enemy int REFERENCES darkwood_portal_game_enemy(id),
 position int NOT NULL, tier int NOT NULL CHECK(tier between 0 and 5),
 PRIMARY KEY(edition,enemy), UNIQUE(edition,position));
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE album_battle (
 owner varchar(36) REFERENCES darkwood_portal_user(uuid), seq int NOT NULL,
 edition smallint NOT NULL DEFAULT 1, enemy int NOT NULL, won boolean NOT NULL,
 played date NOT NULL, gain int NOT NULL CHECK(gain>=0), xp int NOT NULL CHECK(xp>=0), reason varchar(50) NOT NULL,
 reference varchar(128) UNIQUE REFERENCES darkwood_portal_credit_movement(reference),
 PRIMARY KEY(owner,seq), FOREIGN KEY(edition,enemy) REFERENCES album_edition(edition,enemy));
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE album_card (
 owner varchar(36) REFERENCES darkwood_portal_user(uuid), edition smallint NOT NULL DEFAULT 1, enemy int NOT NULL,
 origin varchar(12) NOT NULL, acquired date NOT NULL, favorite boolean NOT NULL DEFAULT false, finish varchar(20),
 PRIMARY KEY(owner,edition,enemy), FOREIGN KEY(edition,enemy) REFERENCES album_edition(edition,enemy));
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX album_favorite ON album_card(owner) WHERE favorite;
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE album_item (
 owner varchar(36), edition smallint NOT NULL DEFAULT 1, enemy int NOT NULL, finish varchar(20) NOT NULL,
 reference varchar(128) UNIQUE NOT NULL REFERENCES darkwood_portal_credit_movement(reference),
 PRIMARY KEY(owner,edition,enemy,finish), FOREIGN KEY(owner,edition,enemy) REFERENCES album_card(owner,edition,enemy));
SQL);
        $this->addSql(<<<'SQL'
DO $$ BEGIN IF NOT EXISTS (SELECT FROM pg_constraint WHERE conname='album_owned_finish') THEN
 ALTER TABLE album_card ADD CONSTRAINT album_owned_finish FOREIGN KEY(owner,edition,enemy,finish) REFERENCES album_item(owner,edition,enemy,finish);
END IF; END $$;
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO album_edition(edition,enemy,position,tier) VALUES
(1,1,1,0),
(1,2,2,0),
(1,10,3,0),
(1,11,4,0),
(1,3,5,0),
(1,12,6,0),
(1,7,7,0),
(1,13,8,0),
(1,4,9,0),
(1,14,10,0),
(1,15,11,0),
(1,16,12,0),
(1,17,13,0),
(1,18,14,0),
(1,19,15,0),
(1,20,16,0),
(1,21,17,0),
(1,22,18,0),
(1,5,19,0),
(1,23,20,0),
(1,24,21,0),
(1,25,22,0),
(1,26,23,0),
(1,27,24,0),
(1,28,25,0),
(1,29,26,0),
(1,30,27,0),
(1,31,28,0),
(1,32,29,0),
(1,33,30,0),
(1,34,31,0),
(1,35,32,0),
(1,36,33,0),
(1,37,34,0),
(1,38,35,0),
(1,39,36,0),
(1,40,37,0),
(1,41,38,0),
(1,42,39,0),
(1,43,40,0),
(1,44,41,0),
(1,45,42,0),
(1,46,43,0),
(1,8,44,0),
(1,47,45,0),
(1,48,46,0),
(1,49,47,0),
(1,50,48,0),
(1,51,49,0),
(1,52,50,0),
(1,6,51,1),
(1,53,52,1),
(1,54,53,1),
(1,55,54,1),
(1,56,55,1),
(1,57,56,1),
(1,58,57,1),
(1,59,58,1),
(1,60,59,1),
(1,61,60,1),
(1,62,61,1),
(1,63,62,1),
(1,64,63,1),
(1,65,64,1),
(1,66,65,1),
(1,67,66,1),
(1,68,67,1),
(1,69,68,1),
(1,70,69,1),
(1,71,70,1),
(1,72,71,1),
(1,73,72,1),
(1,74,73,1),
(1,75,74,1),
(1,77,75,1),
(1,76,76,1),
(1,79,77,1),
(1,78,78,1),
(1,80,79,1),
(1,81,80,1),
(1,82,81,1),
(1,83,82,2),
(1,84,83,2),
(1,85,84,2),
(1,86,85,2),
(1,87,86,2),
(1,88,87,2),
(1,89,88,2),
(1,90,89,2),
(1,91,90,2),
(1,92,91,2),
(1,93,92,2),
(1,94,93,2),
(1,95,94,2),
(1,96,95,2),
(1,97,96,2),
(1,98,97,2),
(1,99,98,2),
(1,100,99,2),
(1,101,100,2),
(1,102,101,2),
(1,103,102,2),
(1,104,103,2),
(1,105,104,2),
(1,106,105,3),
(1,107,106,3),
(1,108,107,3),
(1,109,108,3),
(1,110,109,3),
(1,111,110,3),
(1,112,111,3),
(1,113,112,3),
(1,114,113,3),
(1,115,114,3),
(1,116,115,3),
(1,117,116,3),
(1,118,117,4),
(1,119,118,4),
(1,120,119,4),
(1,121,120,4),
(1,122,121,4),
(1,123,122,4),
(1,124,123,5),
(1,125,124,5),
(1,9,125,5);
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE darks_pack (
 serial_no bigserial PRIMARY KEY, owner varchar(36) NOT NULL REFERENCES darkwood_portal_user(uuid),
 ref varchar(128) UNIQUE NOT NULL, debit varchar(128) UNIQUE REFERENCES darkwood_portal_credit_movement(reference),
 pack varchar(40) NOT NULL, version varchar(32) NOT NULL, price int NOT NULL, slots int NOT NULL CHECK(slots=5),
 sealed boolean NOT NULL, items jsonb NOT NULL CHECK(jsonb_array_length(items)<=slots),
 created timestamptz NOT NULL DEFAULT now(), opened timestamptz,
 CHECK((pack='Mission' AND price=0 AND debit IS NULL) OR (pack<>'Mission' AND price>0 AND debit IS NOT NULL AND debit=ref)));
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX one_mission ON darks_pack(owner) WHERE pack='Mission';
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX sealed_owner ON darks_pack(owner,sealed);
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Keep collected cards and paid entitlements. Disable the season flags.');
    }
}
