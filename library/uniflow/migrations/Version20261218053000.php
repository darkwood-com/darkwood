<?php

declare(strict_types=1);

namespace App;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218053000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep existing order tables writable after removing the Mollie plugin.';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('sylius_order') && $schema->getTable('sylius_order')->hasColumn('abandoned_email')) {
            $this->addSql('ALTER TABLE sylius_order ALTER COLUMN abandoned_email SET DEFAULT false');
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('sylius_order') && $schema->getTable('sylius_order')->hasColumn('abandoned_email')) {
            $this->addSql('ALTER TABLE sylius_order ALTER COLUMN abandoned_email DROP DEFAULT');
        }
    }
}
