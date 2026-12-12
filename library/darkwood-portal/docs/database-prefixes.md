# Prefixing existing PostgreSQL tables

On an existing Portal installation, run the one-time upgrade with the original
Doctrine history table selected. This keeps Doctrine from discovering an empty
history under the new name before the upgrade.

```sh
DARKWOOD_PORTAL_MIGRATIONS_TABLE=doctrine_migration_versions \
  php bin/console --env=prod doctrine:migrations:execute \
  'DoctrineMigrations\Version20261212103000' --up --no-interaction
php bin/console --env=prod doctrine:migrations:status
```

The migration renames the history table and creates a session-local view so the
running Doctrine command can record the migration. Subsequent commands use the
new name by default. Keep the environment override limited to the upgrade command.

Upgrade the Portal database first, then apply Darkwaar's migration
`DoctrineMigrations\Version20261212103000` to its own database before opening
either application to traffic. Darkwaar resolves customer UIDs through the
separate Portal connection. PostgreSQL table renames preserve rows, foreign
keys and existing sequence ownership and grants.

To reverse the upgrade, run each migration with `--down` using the current
default history table, in reverse application order. Use the previous versions
of both applications and the bundle after reverting the database names.
