<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

use function sprintf;

final class Version20261212103000 extends AbstractMigration
{
    /** @var list<string> */
    private const array PORTAL_TABLES = [
        'api_key', 'api_key_usage', 'app', 'app_content', 'article', 'article_reaction', 'article_tag',
        'article_translation', 'comment', 'contact', 'entitlement', 'entitlement_definition', 'external_purchase',
        'game_archive', 'game_armor', 'game_classe', 'game_daily_battle', 'game_enemy', 'game_gem',
        'game_level_up', 'game_player', 'game_potion', 'game_sword',
        'oauth2_access_token', 'oauth2_authorization_code', 'oauth2_client', 'oauth2_refresh_token',
        'openid_connect_relying_party', 'page', 'page_translation', 'site', 'tag', 'tag_translation',
        'user', 'user_entitlement',
    ];

    public function getDescription(): string
    {
        return 'Prefix Portal tables and use the distinct Darkwood Bundle customer table.';
    }

    public function up(Schema $schema): void
    {
        $this->rename(false);
    }

    public function down(Schema $schema): void
    {
        $this->rename(true);
    }

    private function rename(bool $reverse): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'PostgreSQL is required.');

        $tables = array_combine(self::PORTAL_TABLES, array_map(static fn (string $table): string => 'darkwood_' . $table, self::PORTAL_TABLES));
        $tables['darkwood_customer'] = 'darkwood_bundle_customer';
        if ($this->exists($reverse ? 'darkwood_oauth2_device_code' : 'oauth2_device_code')) {
            $tables['oauth2_device_code'] = 'darkwood_oauth2_device_code';
        }
        if ($reverse) {
            $tables = array_flip($tables);
        }

        $historyFrom = $reverse ? 'darkwood_doctrine_migration_versions' : 'doctrine_migration_versions';
        $historyTo = $reverse ? 'doctrine_migration_versions' : 'darkwood_doctrine_migration_versions';
        $this->abortIf($this->exists($historyFrom) === $this->exists($historyTo), 'Expected exactly one Portal migration history table.');
        if ($this->exists($historyFrom)) {
            $tables[$historyFrom] = $historyTo;
        }

        $this->addSql("SET LOCAL lock_timeout = '10s'");
        foreach ($tables as $old => $new) {
            $this->abortIf(!$this->exists($old) || $this->exists($new), sprintf('Cannot rename %s to %s. Check the Portal schema first.', $old, $new));
            $this->addSql(sprintf('ALTER TABLE public.%s RENAME TO %s', $this->connection->quoteSingleIdentifier($old), $this->connection->quoteSingleIdentifier($new)));
        }

        if (isset($tables[$historyFrom])) {
            // The executing Doctrine session still writes its version through the previous table name.
            $this->addSql(sprintf('CREATE TEMP VIEW %s AS SELECT version, executed_at, execution_time FROM public.%s', $historyFrom, $historyTo));
        }
    }

    private function exists(string $table): bool
    {
        return (bool) $this->connection->fetchOne('SELECT to_regclass(?) IS NOT NULL', ['public.' . $this->connection->quoteSingleIdentifier($table)]);
    }
}
