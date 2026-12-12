<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212181000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename the public Darkwood Podcast hostname.';
    }

    public function up(Schema $schema): void
    {
        $this->renameHost('podcasts.darkwood.com', 'podcast.darkwood.com');
    }

    public function down(Schema $schema): void
    {
        $this->renameHost('podcast.darkwood.com', 'podcasts.darkwood.com');
    }

    private function renameHost(string $oldHost, string $newHost): void
    {
        $this->addSql(
            "UPDATE darkwood_portal_site SET host = :new WHERE ref = 'podcasts' AND host = :old",
            ['old' => $oldHost, 'new' => $newHost],
        );
    }
}
