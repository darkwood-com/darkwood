<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

use function is_string;
use function sprintf;

final class Version20261212150000 extends AbstractMigration
{
    /** @var array<string, array{string, bool, string, list<string>}> */
    private const array RELATIONS = [
        'darkwood_article_reaction' => ['fk_f13ff39ca76ed395', false, 'CASCADE', ['article_reaction_unique', 'idx_f13ff39ca76ed395']],
        'darkwood_comment' => ['fk_9474526ca76ed395', true, 'NO ACTION', ['idx_9474526ca76ed395']],
        'darkwood_contact' => ['fk_4c62e638a76ed395', true, 'NO ACTION', ['idx_4c62e638a76ed395']],
        'darkwood_entitlement' => ['fk_fa448021a76ed395', false, 'CASCADE', ['idx_fa448021a76ed395']],
        'darkwood_external_purchase' => ['fk_8e1b63c8a76ed395', true, 'SET NULL', ['idx_8e1b63c8a76ed395']],
        'darkwood_game_player' => ['fk_e52cd7ada76ed395', true, 'CASCADE', ['uniq_e52cd7ada76ed395']],
        'darkwood_user_entitlement' => ['fk_535f49b4a76ed395', false, 'CASCADE', ['uniq_user_entitlement_source', 'idx_535f49b4a76ed395']],
    ];

    public function getDescription(): string
    {
        return 'Use the existing public User UUID for Portal relationships to User.';
    }

    public function up(Schema $schema): void
    {
        $this->convert(false);
    }

    public function down(Schema $schema): void
    {
        $this->convert(true);
    }

    private function convert(bool $reverse): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'PostgreSQL is required.');

        $oldColumn = $reverse ? 'user_uid' : 'user_id';
        $newColumn = $reverse ? 'user_id' : 'user_uid';
        $oldKey = $reverse ? 'uuid' : 'id';
        $newKey = $reverse ? 'id' : 'uuid';
        $type = $reverse ? 'INT' : 'VARCHAR(36)';

        $this->addSql("SET LOCAL lock_timeout = '10s'");
        $this->addSql('LOCK TABLE darkwood_user, ' . implode(', ', array_keys(self::RELATIONS)) . ' IN ACCESS EXCLUSIVE MODE');

        foreach (self::RELATIONS as $table => [$constraint, $nullable, , $indexes]) {
            $this->addSql(sprintf('ALTER TABLE %s ADD COLUMN %s %s', $table, $newColumn, $type));
            $this->addSql(sprintf('UPDATE %s AS child SET %s = account.%s FROM darkwood_user AS account WHERE child.%s = account.%s', $table, $newColumn, $newKey, $oldColumn, $oldKey));
            $this->addSql(sprintf(
                "DO $$ BEGIN IF EXISTS (SELECT 1 FROM %s WHERE (%s IS NULL) <> (%s IS NULL)) THEN RAISE EXCEPTION 'User relationship backfill failed for %s'; END IF; END $$",
                $table,
                $oldColumn,
                $newColumn,
                $table,
            ));
            if (!$nullable) {
                $this->addSql(sprintf('ALTER TABLE %s ALTER COLUMN %s SET NOT NULL', $table, $newColumn));
            }

            $replacementIndexes = [];
            foreach ($indexes as $index) {
                $definition = $this->connection->fetchOne('SELECT pg_get_indexdef(to_regclass(?))', ['public.' . $index]);
                if (!is_string($definition) || !str_contains($definition, $oldColumn)) {
                    $this->abortIf(true, 'Missing User relationship index ' . $index . '.');
                }
                $replacementIndexes[] = str_replace($oldColumn, $newColumn, $definition);
            }

            $this->addSql(sprintf('ALTER TABLE %s DROP CONSTRAINT %s, DROP COLUMN %s', $table, $constraint, $oldColumn));
            foreach ($replacementIndexes as $definition) {
                $this->addSql($definition);
            }
        }

        if ($reverse) {
            $this->addSql('ALTER TABLE darkwood_user DROP CONSTRAINT user_pkey, ADD CONSTRAINT user_pkey PRIMARY KEY USING INDEX uniq_darkwood_user_id');
        } else {
            $this->addSql('CREATE UNIQUE INDEX uniq_darkwood_user_id ON darkwood_user (id)');
            $this->addSql('ALTER TABLE darkwood_user DROP CONSTRAINT user_pkey, ADD CONSTRAINT user_pkey PRIMARY KEY (uuid)');
        }

        foreach (self::RELATIONS as $table => [$constraint, , $onDelete]) {
            $this->addSql(sprintf('ALTER TABLE %s ADD CONSTRAINT %s FOREIGN KEY (%s) REFERENCES darkwood_user (%s) ON DELETE %s', $table, $constraint, $newColumn, $newKey, $onDelete));
        }
    }
}
