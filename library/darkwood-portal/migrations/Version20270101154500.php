<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101154500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Track payment reversals separately from recurring contract status';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE darks_reversal (
    ref varchar(32) NOT NULL REFERENCES darks_checkout(ref),
    invoice varchar(64) NOT NULL,
    refunded integer NOT NULL CHECK (refunded >= 0),
    charged_back integer NOT NULL CHECK (charged_back >= 0),
    observed timestamptz NOT NULL DEFAULT clock_timestamp(),
    CHECK (refunded > 0 OR charged_back > 0),
    PRIMARY KEY (invoice, refunded, charged_back)
)
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS(SELECT FROM darks_reversal)'), 'Preserve payment reversals');
        $this->addSql('DROP TABLE darks_reversal');
    }
}
