<?php

/** Local only. Build the ORM schema preceding the wallet, then run its real migration. */
declare(strict_types=1);
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\Tools\SchemaTool;
use DoctrineMigrations\Version20261218230000;
use Psr\Log\NullLogger;

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../../migrations/Version20261218230000.php';
if ($db->fetchOne("SELECT count(*) FROM pg_tables WHERE schemaname='public'")) {
    throw new LogicException('Empty portal_demo required');
}
$em = $kernel->getContainer()->get('doctrine')->getManager();
$metadata = array_filter($em->getMetadataFactory()->getAllMetadata(), static fn ($m) => !str_starts_with($m->getName(), 'App\Entity\Commerce\\'));
$db->transactional(static function ($db) use ($em, $metadata): void {
    (new SchemaTool($em))->createSchema(array_values($metadata));
    $migration = new Version20261218230000($db, new NullLogger());
    $migration->up(new Schema());
    foreach ($migration->getSql() as $q) {
        $db->executeStatement($q->getStatement());
    }
    $db->executeStatement("INSERT INTO darkwood_portal_user(uuid,username,roles,is_verified,created,updated) SELECT md5('demo'||i)::uuid,'fixture-'||i,'[]',false,now(),now() FROM generate_series(1,626) i");
});
