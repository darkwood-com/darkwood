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

## Renommage en `darkwood_portal`

La migration `Version20261212170000` applique le préfixe `darkwood_portal_` aux tables du Portail, y compris OAuth/OIDC et l’historique Doctrine. Les tables du bundle gardent leur préfixe `darkwood_bundle_`.

En maintenance, déployer les mappings, vider le cache et exécuter la migration avec le nom actuel de la table d’historique.

```sh
APP_ENV=prod DARKWOOD_PORTAL_MIGRATIONS_TABLE=darkwood_doctrine_migration_versions php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20261212170000' --up --no-interaction
```

Renommer la base en `darkwood_portal` depuis une connexion PostgreSQL à une autre base, après avoir empêché les connexions au Portail et fermé les sessions résiduelles. Mettre à jour `DATABASE_URL` du Portail et `DARKWOOD_CUSTOMER_DATABASE_URL` de Darkwaar. Après la bascule, utiliser le nom de table d’historique configuré par défaut. La migration `--down` s’exécute avec cette configuration avant de restaurer les anciens mappings.
