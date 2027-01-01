<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101153000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record Mollie cancellation and withdrawal declarations and durable acknowledgements';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE darks_notice (
    ref varchar(32) NOT NULL REFERENCES darks_checkout(ref),
    kind varchar(10) NOT NULL CHECK(kind IN ('cancel','withdraw')),
    received timestamptz NOT NULL DEFAULT clock_timestamp(),
    locale varchar(2) NOT NULL,
    recipient varchar(254),
    body text NOT NULL,
    confirmed timestamptz,
    sent timestamptz,
    attempts integer NOT NULL DEFAULT 0,
    retry_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (ref,kind)
)
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS(SELECT FROM darks_notice)'), 'Preserve customer declarations');
        $this->addSql('DROP TABLE darks_notice');
    }
}
