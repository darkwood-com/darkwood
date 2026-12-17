<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$folder = dirname(__DIR__) . '/var/fixture';
if (!is_dir($folder)) {
    mkdir($folder, 0o700, true);
}
$db = new PDO('sqlite:' . $folder . '/api.sqlite');
$db->beginTransaction();
$db->exec('DROP TABLE IF EXISTS darkwood_portal_article;
DROP TABLE IF EXISTS darkwood_portal_article_translation;
DROP TABLE IF EXISTS darkwood_portal_article_tag;
CREATE TABLE darkwood_portal_article(id INTEGER PRIMARY KEY, created TEXT, updated TEXT, type TEXT, is_premium INTEGER);
CREATE TABLE darkwood_portal_article_translation(article_id INTEGER,locale TEXT,title TEXT,content TEXT,slug TEXT,active INTEGER,image_name TEXT,updated TEXT,premium_content TEXT);
CREATE TABLE darkwood_portal_article_tag(article_id INTEGER, tag_id INTEGER);
INSERT INTO darkwood_portal_article_tag VALUES (8,1)');
$titles = [
    'fr' => ['Des articles à emporter', 'Les chemins de Darkwaar', 'La carte et le territoire', 'Une bibliothèque de poche', 'Sous les arbres', 'Les couleurs du soir', 'Le rythme des mises à jour', 'Explorer Darkwood hors connexion'],
    'en' => ['Reading on the go', 'The paths of Darkwaar', 'The map and the territory', 'A pocket library', 'Under the trees', 'Evening colours', 'A cadence for updates', 'Exploring Darkwood offline'],
    'de' => ['Unterwegs lesen', 'Die Wege von Darkwaar', 'Karte und Gebiet', 'Eine Bibliothek für die Tasche', 'Unter den Bäumen', 'Abendfarben', 'Zeit für Updates', 'Darkwood offline entdecken'],
];
$stories = [
    'fr' => "Je commence ma lecture sur le quai. Quand le train entre dans le tunnel, le réseau disparaît. La page reste ouverte. Mais que se passe-t-il si je ferme complètement l’application ?\n\n## Une seconde ouverture\nLe texte et sa couverture sont enregistrés ensemble dans SQLite. Au prochain lancement, je retrouve la dernière édition téléchargée. Dès que la connexion revient, une nouvelle lecture du catalogue permet de vérifier ce qui a changé.",
    'en' => "I start reading on the platform. As the train enters a tunnel, the network disappears. The page stays open. What if I close the app entirely?\n\n## Opening it again\nSQLite stores the text and cover locally. When I reopen the app I can read the last downloaded edition. Once I reconnect, I can check the catalogue for changes.",
    'de' => "Ich beginne auf dem Bahnsteig zu lesen. Im Tunnel bricht die Verbindung ab. Die Seite bleibt offen. Was passiert, wenn ich die App schließe?\n\n## Erneut öffnen\nSQLite speichert Text und Titelbild lokal. Beim nächsten Start kann ich die zuletzt geladene Ausgabe lesen. Sobald die Verbindung wieder da ist, lässt sich der Katalog aktualisieren.",
];
for ($id = 1; $id <= 11; $id++) {
    $time = $id === 11 ? '2099-01-01 10:00:00' : '2026-01-' . sprintf('%02d', $id) . ' 10:00:00';
    $db->prepare('INSERT INTO darkwood_portal_article VALUES(?,?,?,?,?)')->execute([$id, $time, $time, $id === 7 ? 'watch' : 'manual', (int) ($id === 10)]);
    foreach ($titles as $locale => $list) {
        $body = $stories[$locale] . "\n\n![Darkwood](/media/articles/forest.webp)\n\n" . str_repeat(chr(96), 3) . "darkwood-embed\n" . json_encode(['type' => 'blog-article', 'id' => $id === 8 ? 7 : 8]) . "\n" . str_repeat(chr(96), 3);
        $db->prepare('INSERT INTO darkwood_portal_article_translation VALUES(?,?,?,?,?,?,?,?,?)')
            ->execute([$id, $locale, $list[$id - 1] ?? 'NOT_PUBLIC', $body, 'example-' . $id, (int) ($id !== 9), 'forest.webp', $time, 'PRIVATE_SENTINEL'])
        ;
    }
}
$db->commit();
