<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Update published links to the canonical Darkwood App hostname.';
    }

    public function up(Schema $schema): void
    {
        $urls = ['old' => 'https://apps.darkwood.com/', 'new' => 'https://app.darkwood.com/'];

        $this->addSql(
            'UPDATE darkwood_portal_article_translation
             SET content = REPLACE(content, :old, :new), premium_content = REPLACE(premium_content, :old, :new)
             WHERE STRPOS(content, :old) > 0 OR STRPOS(premium_content, :old) > 0',
            $urls,
        );
        $this->addSql(
            'UPDATE darkwood_portal_app_content
             SET content = REPLACE(content, :old, :new)
             WHERE STRPOS(content, :old) > 0',
            $urls,
        );
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Reversing the hostname would also rewrite links that were already canonical.');
    }
}
