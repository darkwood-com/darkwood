<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212183000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename the public Darkwood Photo hostname.';
    }

    public function up(Schema $schema): void
    {
        $this->renameHost('photos.darkwood.com', 'photo.darkwood.com');
    }

    public function down(Schema $schema): void
    {
        $this->renameHost('photo.darkwood.com', 'photos.darkwood.com');
    }

    private function renameHost(string $oldHost, string $newHost): void
    {
        $this->addSql(
            "UPDATE darkwood_portal_site SET host = :new WHERE ref = 'photos' AND host = :old",
            ['old' => $oldHost, 'new' => $newHost],
        );
    }
}
