<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

use function sprintf;
use function str_starts_with;
use function strlen;
use function substr;

final class Version20261212170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename Portal-owned tables to use the darkwood_portal prefix.';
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

        $from = $reverse ? 'darkwood_portal_' : 'darkwood_';
        $to = $reverse ? 'darkwood_' : 'darkwood_portal_';
        $sourceHistory = $from . 'doctrine_migration_versions';
        $targetHistory = $to . 'doctrine_migration_versions';
        $existing = array_fill_keys($this->connection->fetchFirstColumn(
            "SELECT tablename FROM pg_catalog.pg_tables WHERE schemaname = 'public' ORDER BY tablename",
        ), true);
        $renameHistory = isset($existing[$sourceHistory]);
        $this->abortIf($renameHistory === isset($existing[$targetHistory]), 'Expected exactly one Portal migration history table.');
        $this->abortIf(!isset($existing[$from . 'user']) || !isset($existing[$from . 'article']), 'The expected Portal schema was not found.');
        $this->addSql("SET LOCAL lock_timeout = '10s'");

        foreach (array_keys($existing) as $old) {
            if (!str_starts_with($old, $from)
                || (!$reverse && str_starts_with($old, 'darkwood_portal_'))
                || str_starts_with($old, 'darkwood_bundle_')
                || $old === $sourceHistory
            ) {
                continue;
            }

            $new = $to . substr($old, strlen($from));
            $this->abortIf(isset($existing[$new]), sprintf('Cannot rename %s to %s because the target table already exists.', $old, $new));
            $this->renameTable($old, $new);
        }

        if ($renameHistory) {
            $this->renameTable($sourceHistory, $targetHistory);
            // Doctrine records the result using the configured name for the current connection.
            $this->addSql(sprintf('CREATE TEMP VIEW %s AS SELECT version, executed_at, execution_time FROM public.%s', $sourceHistory, $targetHistory));
        }
    }

    private function renameTable(string $old, string $new): void
    {
        $this->addSql(sprintf(
            'ALTER TABLE public.%s RENAME TO %s',
            $this->connection->quoteSingleIdentifier($old),
            $this->connection->quoteSingleIdentifier($new),
        ));
    }
}
