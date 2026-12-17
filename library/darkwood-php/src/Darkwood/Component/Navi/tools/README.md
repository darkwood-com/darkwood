# Outils PHP Navi

Le shell qualité sous `env/` fournit PHP 8.6 et les outils communs. Les
applications peuvent exécuter les binaires de ce shell avec leurs propres
configurations. Les extensions d’analyse qui dépendent de Doctrine, Twig
ou d’API Platform restent dans le projet qui les utilise.

Les tâches Castor de chaque outil restent sous `tools/<outil>/`. Le profil
qualité expose PHPStan, PHPUnit, PHP CS Fixer et Psalm. Les versions et les
empreintes SHA-256 sont dans `env/quality.json`. Les commandes `nix run` de
ce flake et les shells consomment ce même fichier. PHPStan peut charger
PHPUnit via `%env.NAVI_PHPUNIT_PHAR%` pour analyser les tests sans installer
un second graphe Composer. Rector conserve ses dépendances et ses règles
dans `tools/rector`. Les contrôles de style en CI sont en lecture seule.

## Inventaire

Depuis la racine du monorepo, avec PHP et Git disponibles

```sh
navi=library/darkwood-php/src/Darkwood/Component/Navi
matrix=$(mktemp)
php .github/scripts/php-quality-matrix.php > "$matrix"
php "$navi/tools/inventory.php" . "$matrix"
rm "$matrix"
```

Ajouter `--json` en dernier argument pour les automatisations. La commande
croise le catalogue `tags.json`, les chemins suivis et la matrice des
contrôles PHP. Elle peut aussi lire un autre checkout et sa propre matrice.
Une entrée dans `tools` indique un chemin présent, y compris les ressources
et outils spécialisés. Seule la section `ci` indique les contrôles prévus
par projet. Aucun outil de la card inspectée n’est exécuté.

Le profil Rector et la détection des dépréciations partagent une installation
Composer isolée. Depuis une card installée, utiliser les commandes du
[guide qualité](quality/README.md#rector-and-deprecations). Les propositions
sont disponibles en simulation par défaut. Toute écriture reste locale et
explicite, projet par projet.

Le [contrôle Twig](quality/README.md#twig-cs-fixer) est bloquant. Depuis
une card, après installation de l’outil partagé, lancer
`castor --castor-file="$NAVI/tools/castor.php" twig-cs-fixer`.
Ajouter `--apply` seulement pour corriger les fichiers locaux.
