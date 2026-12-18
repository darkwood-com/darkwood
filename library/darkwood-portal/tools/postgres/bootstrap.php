<?php

declare(strict_types=1);
use App\Kernel;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--empty-postgres') {
    throw new LogicException('Explicit empty installation only');
}
$kernel = new Kernel('prod', false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
if (!$db->getDatabasePlatform() instanceof PostgreSQLPlatform) {
    throw new LogicException('PostgreSQL only');
}
$table = getenv('DARKWOOD_PORTAL_MIGRATIONS_TABLE') ?: 'darkwood_portal_doctrine_migration_versions';
if (!preg_match('/^[a-z_][a-z0-9_]*$/D', $table)) {
    throw new LogicException('Unsupported metadata schema');
}
$db->transactional(static function ($db) use ($table): void {
    $db->executeStatement('SELECT pg_advisory_xact_lock(871812)');
    if ($db->fetchOne("SELECT count(*) FROM pg_class WHERE relnamespace=current_schema()::regnamespace AND relkind IN ('r','p','S','v','m')")) {
        throw new LogicException('Existing schema: use doctrine:migrations:migrate');
    }
    foreach (json_decode(file_get_contents(__DIR__ . '/portal-20261218113000.json'), true, 512, JSON_THROW_ON_ERROR) as $statement) {
        $db->executeStatement($statement);
    }
    $db->executeStatement("CREATE TABLE {$table} (version VARCHAR(191) PRIMARY KEY,executed_at TIMESTAMP WITHOUT TIME ZONE DEFAULT NULL,execution_time INT DEFAULT NULL)");
    foreach (file(__DIR__ . '/history.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $version) {
        if (!is_file(dirname(__DIR__, 2) . '/migrations/' . $version . '.php')) {
            throw new LogicException('Missing baseline migration');
        }
        $db->insert($table, ['version' => 'DoctrineMigrations\\' . $version, 'executed_at' => null, 'execution_time' => null]);
    }
});
echo "Schema baseline through 20261218113000 installed. Apply newer migrations and provision reference data separately.\n";
