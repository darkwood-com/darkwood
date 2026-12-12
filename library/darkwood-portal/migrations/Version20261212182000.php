<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

use function sprintf;

final class Version20261212182000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add Darkwood Podcast to the multilingual Apps catalogue.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            INSERT INTO darkwood_portal_page (id, ref, site_id, type, created, updated)
            SELECT nextval(pg_get_serial_sequence('darkwood_portal_page', 'id')), 'podcast', id, 'app', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            FROM darkwood_portal_site WHERE ref = 'apps'
            ON CONFLICT (ref, site_id) DO NOTHING
            SQL);

        $this->addSql(<<<'SQL'
            INSERT INTO darkwood_portal_app (id)
            SELECT page.id FROM darkwood_portal_page page
            JOIN darkwood_portal_site site ON site.id = page.site_id
            WHERE site.ref = 'apps' AND page.ref = 'podcast' AND page.type = 'app'
            ON CONFLICT (id) DO NOTHING
            SQL);

        $cover = 'https://d3t3ozftmdmh3i.cloudfront.net/staging/podcast_uploaded_nologo/43024876/43024876-1739202516738-8015743dd02f1.jpg';
        $copy = [
            'fr' => ['Podcast en français sur l’actualité technologique et l’intelligence artificielle. Retrouvez les épisodes publiés et le flux RSS.', 'Écouter sur Podcast Darkwood', 'fr'],
            'en' => ['A French-language podcast about technology and artificial intelligence. Listen to published episodes and subscribe via RSS.', 'Listen to Darkwood Podcast', ''],
            'de' => ['Ein französischsprachiger Podcast über Technologie und künstliche Intelligenz. Die veröffentlichten Folgen stehen zum Anhören und als RSS-Feed bereit.', 'Darkwood Podcast anhören', 'de'],
        ];
        foreach ($copy as $locale => [$description, $action, $path]) {
            $content = sprintf("![Darkwood Podcast](%s)\n\n%s\n\n[%s](https://podcast.darkwood.com/%s)", $cover, $description, $action, $path);
            $this->addSql(<<<'SQL'
                INSERT INTO darkwood_portal_page_translation (id, page_id, locale, title, description, content, active, created, updated)
                SELECT nextval(pg_get_serial_sequence('darkwood_portal_page_translation', 'id')), page.id, :locale,
                       'Darkwood Podcast', :description, :content, true, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                FROM darkwood_portal_page page
                JOIN darkwood_portal_site site ON site.id = page.site_id
                WHERE site.ref = 'apps' AND page.ref = 'podcast' AND page.type = 'app'
                ON CONFLICT (locale, page_id) DO NOTHING
                SQL, ['locale' => $locale, 'description' => $description, 'content' => $content]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The published catalogue page can be edited independently of this migration.');
    }
}
