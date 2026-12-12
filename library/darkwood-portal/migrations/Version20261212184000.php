<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212184000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Align Portal display names and home metadata with Darkwood App and Darkwood Photo.';
    }

    public function up(Schema $schema): void
    {
        $brands = [
            'apps' => ['Darkwood App', [
                'fr' => 'Explorez les projets et applications du catalogue Darkwood.',
                'en' => 'Explore the projects and applications in the Darkwood catalogue.',
                'de' => 'Entdecken Sie die Projekte und Anwendungen im Darkwood-Katalog.',
            ]],
            'photos' => ['Darkwood Photo', [
                'fr' => 'Retrouvez le projet de galerie photo Darkwood et son diaporama historique.',
                'en' => 'Explore the Darkwood photo gallery project and its original slideshow.',
                'de' => 'Entdecken Sie die Darkwood-Fotogalerie und ihre ursprüngliche Diashow.',
            ]],
        ];

        foreach ($brands as $ref => [$name, $descriptions]) {
            $this->addSql('UPDATE darkwood_portal_site SET name = :name WHERE ref = :ref', ['name' => $name, 'ref' => $ref]);

            foreach ($descriptions as $locale => $description) {
                $this->addSql(<<<'SQL'
                    UPDATE darkwood_portal_page_translation AS translation
                    SET title = :name, seo_title = :name, og_title = :name, twitter_title = :name,
                        description = COALESCE(NULLIF(translation.description, ''), :description)
                    FROM darkwood_portal_page AS page
                    JOIN darkwood_portal_site AS site ON site.id = page.site_id
                    WHERE translation.page_id = page.id AND site.ref = :ref
                      AND page.ref = 'home' AND translation.locale = :locale
                    SQL, ['name' => $name, 'description' => $description, 'ref' => $ref, 'locale' => $locale]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The localized Portal metadata is editable independently of this migration.');
    }
}
