<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231002250 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Grimoire V2: preserve legacy ownership and receipts';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS album_variant (
 edition smallint NOT NULL, enemy int NOT NULL, tier smallint NOT NULL CHECK(tier BETWEEN 0 AND 5),
 card_id int GENERATED ALWAYS AS (enemy*6+tier) STORED,
 PRIMARY KEY(edition,enemy,tier), UNIQUE(edition,card_id),
 FOREIGN KEY(edition,enemy) REFERENCES album_edition(edition,enemy))
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO album_variant(edition,enemy,tier)
SELECT edition,enemy,n FROM album_edition CROSS JOIN generate_series(0,5) n WHERE edition=1
ON CONFLICT DO NOTHING
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS album_acquisition (
 owner varchar(36) REFERENCES darkwood_portal_user(uuid), edition smallint NOT NULL DEFAULT 1,
 enemy int NOT NULL, tier smallint NOT NULL, origin varchar(12) NOT NULL,
 acquired date NOT NULL, favorite boolean NOT NULL DEFAULT false,
 PRIMARY KEY(owner,edition,enemy,tier), FOREIGN KEY(edition,enemy,tier) REFERENCES album_variant(edition,enemy,tier))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX IF NOT EXISTS variant_favorite ON album_acquisition(owner) WHERE favorite
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO album_acquisition(owner,edition,enemy,tier,origin,acquired,favorite)
SELECT owner,edition,enemy,d.tier,origin,acquired,favorite FROM album_card JOIN album_edition d USING(edition,enemy)
ON CONFLICT DO NOTHING
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE darks_pack ADD COLUMN IF NOT EXISTS variant_items jsonb NOT NULL DEFAULT '[]'
 CHECK(jsonb_typeof(variant_items)='array' AND jsonb_array_length(variant_items)<=slots)
SQL);
        $this->addSql(<<<'SQL'
UPDATE darks_pack p SET variant_items=(
 SELECT jsonb_agg(v.card_id ORDER BY i.ord) FROM jsonb_array_elements_text(p.items) WITH ORDINALITY i(enemy,ord)
 JOIN album_edition d ON d.edition=1 AND d.enemy=i.enemy::int
 JOIN album_variant v USING(edition,tier)
 WHERE v.enemy=d.enemy)
 WHERE items<>'[]' AND variant_items='[]'
SQL);
        $this->addSql(<<<'SQL'
DO $$ BEGIN
 IF (SELECT count(*) FROM album_variant WHERE edition=1)<>750 OR EXISTS (
 SELECT FROM darks_pack WHERE jsonb_array_length(items)>jsonb_array_length(variant_items)
 OR (NOT sealed AND jsonb_array_length(variant_items)<>slots))
 THEN RAISE EXCEPTION 'Incomplete edition or receipt'; END IF;
END $$
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
DO $$ BEGIN
 IF EXISTS (SELECT owner,edition,enemy,tier,origin,acquired,favorite FROM album_acquisition EXCEPT
 SELECT owner,edition,enemy,tier,origin,acquired,favorite FROM album_card JOIN album_edition USING(edition,enemy))
 OR EXISTS (SELECT FROM darks_pack WHERE version='s0.2' OR jsonb_array_length(items)<>jsonb_array_length(variant_items))
 THEN RAISE EXCEPTION 'Keep V2 progress. Disable access instead.'; END IF;
END $$
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE darks_pack DROP COLUMN variant_items
SQL);
        $this->addSql(<<<'SQL'
DROP TABLE album_acquisition
SQL);
        $this->addSql(<<<'SQL'
DROP TABLE album_variant
SQL);
    }
}
