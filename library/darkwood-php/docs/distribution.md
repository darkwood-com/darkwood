# Distribution des packages Darkwood PHP

Le code se développe sur `main` du [monorepo Darkwood](https://github.com/darkwood-com/darkwood).
Le manifeste [distribution-cards.json](../../../.github/distribution-cards.json)
définit la source, le dépôt de distribution et les contrôles de chaque package.

| Package Packagist | Source dans `src/Darkwood` | Proxy GitHub | PHP et Symfony |
|---|---|---|---|
| [darkwood/darkwood-bundle](https://packagist.org/packages/darkwood/darkwood-bundle) | `Bundle/DarkwoodBundle` | [darkwood-php-bundle-darkwood-bundle](https://github.com/darkwood-com/darkwood-php-bundle-darkwood-bundle) | PHP ≥ 8.4, Symfony ^7.4 ou ^8.1 |
| [darkwood/ia-exception-bundle](https://packagist.org/packages/darkwood/ia-exception-bundle) | `Bundle/IaExceptionBundle` | [darkwood-php-bundle-darkwood-ia-exception-bundle](https://github.com/darkwood-com/darkwood-php-bundle-darkwood-ia-exception-bundle) | PHP ≥ 8.5, Symfony ^8.1 et Symfony AI ^0.12.0 |
| [darkwood/media-bundle](https://packagist.org/packages/darkwood/media-bundle) | `Bundle/MediaBundle` | [darkwood-php-bundle-darkwood-media-bundle](https://github.com/darkwood-com/darkwood-php-bundle-darkwood-media-bundle) | PHP ≥ 8.5, Symfony ^8.1, Flow ^8.1.6 |
| [darkwood/flow](https://packagist.org/packages/darkwood/flow) | `Component/Flow` | [darkwood-php-component-flow](https://github.com/darkwood-com/darkwood-php-component-flow) | PHP ≥ 8.5 sur `8.1`, PHP ^8.6 sur `dev-main`, Symfony ^8.1 |
| [darkwood/navi](https://packagist.org/packages/darkwood/navi) | `Component/Navi` | [darkwood-php-component-navi](https://github.com/darkwood-com/darkwood-php-component-navi) | PHP ≥ 8.5, Symfony ^8.1 |

## Synchroniser `main`

1. Valider les changements du composant et pousser sur `main` du monorepo.
2. Contrôler le job du composant dans
   [Sync distribution mirrors](https://github.com/darkwood-com/darkwood/actions/workflows/sync-distribution-mirrors.yml).
   Pour relancer un seul package, choisir son identifiant dans `workflow_dispatch`
   et désactiver `dry_run` pour pousser. Le workflow utilise la GitHub App
   existante lors du push.
3. Vérifier que l’arbre Git de `main` du proxy est identique au sous-répertoire
   de la révision source et que Packagist expose la même référence dans
   `dev-main`. Le webhook GitHub actualise Packagist.

## Publier un tag stable

Consulter le [calendrier Symfony](https://symfony.com/releases) ou son
[JSON](https://symfony.com/releases.json). Symfony [8.2.0](https://symfony.com/releases/8.2)
est la version stable utilisée pour la validation du 29 novembre 2026.
Une branche de maintenance Darkwood répond à un besoin de compatibilité identifié.

Valider les packages sur la version choisie. Les manifestes conservent des
contraintes de compatibilité plutôt qu’un patch Symfony exact. Depuis la
racine du monorepo, après la synchronisation et les tests :

```bash
bash .github/release-php-package.sh darkwood/darkwood-bundle v8.2.0 <revision-source-validee>
```

Le script vérifie l’arbre du proxy et pousse uniquement le tag annoté. Il
refuse un tag existant dirigé vers un autre commit. Vérifier le tag et son
apparition sur Packagist. Créer la release GitHub stable depuis le tag et
installer l’archive Packagist dans un projet Composer isolé.
Pour un correctif Darkwood urgent entre deux
versions Symfony, utiliser un quatrième segment numérique, par exemple
`v8.1.12.1`, et documenter le correctif. Les commits ordinaires sur
`main` restent consommables sans tag.

Flow `v8.1.12` a été publié depuis l’ancienne branche `8.1` et le commit
source `ee5c052249a51c0b3ff80024d790f8fa92a8c8c1`. Flow `dev-main`
contient les évolutions PHP 8.6 prévues pour la prochaine majeure et ne satisfait pas la contrainte
`^8.1.6` de MediaBundle. Les proxies distribuent les sources sur `main`.
Flow utilise aussi `gh-pages` pour sa documentation.

## Consommer et déployer

Externe : choisir un tag validé, par exemple
`composer require darkwood/darkwood-bundle:8.2.0`. Dans un produit interne
compatible, déclarer `dev-main` pour le package concerné. Le verrou
Composer reste la référence de déploiement.

Après publication, lancer une mise à jour ciblée du package en local,
contrôler le diff du verrou, puis tester, committer et pousser. Sur VPS-4,
vérifier l’état Git, exécuter `git pull --ff-only` et
`composer install --no-dev --optimize-autoloader`, puis reconstruire les
assets et le cache du produit selon sa procédure. En cas de régression,
rétablir par un commit le manifest et le verrou précédents, puis redéployer
ces dépendances verrouillées.

## Publication du 29 novembre 2026

| Package | Version précédente | Version stable et commit distribué |
|---|---|---|
| DarkwoodBundle | v8.1.12 | [v8.2.0](https://github.com/darkwood-com/darkwood-php-bundle-darkwood-bundle/releases/tag/v8.2.0) · `aa23f617659ecddff4481224fcca5b20a1d8ba61` |
| IA Exception Bundle | v8.1.12 | [v8.2.0](https://github.com/darkwood-com/darkwood-php-bundle-darkwood-ia-exception-bundle/releases/tag/v8.2.0) · `c872239d6efab1ca805091f52d58aa05d1e45cc8` |
| MediaBundle | v8.1.12 | [v8.2.0](https://github.com/darkwood-com/darkwood-php-bundle-darkwood-media-bundle/releases/tag/v8.2.0) · `85f5153217f3fe8d3850bf6df048c6b9c07c4887` |
| Navi | v8.1.12 | [v8.2.0](https://github.com/darkwood-com/darkwood-php-component-navi/releases/tag/v8.2.0) · `d72f9eaf9d2ec24a7e9f39f42fa0e4709df10dce` |
| Flow | v8.1.12 | [v8.1.12](https://packagist.org/packages/darkwood/flow#v8.1.12) · `6ac47fa34c5e1d4428fb5b66d581758ddeecb555` |

Sources de publication `6e0f32362aa707105c74313a5f9dedd28401255d` et
`5b656bedce6229dda0271f6daaa4f8030beebc3d` pour Navi. Les quatre archives 8.2.0 ont été
installées séparément et ensemble depuis Packagist avec PHP 8.5.12 et
Symfony 8.2.0. Composer sélectionne Flow 8.1.12 pour MediaBundle.
`composer validate --strict`, `composer audit` et
`composer check-platform-reqs` ont réussi sur les périmètres vérifiés.
La [matrice PHP](https://github.com/darkwood-com/darkwood/actions/runs/46243670196)
et le [contrôle Navi après correction](https://github.com/darkwood-com/darkwood/actions/runs/46243827200)
sont verts. Le [workflow de distribution](https://github.com/darkwood-com/darkwood/actions/runs/46243670180)
a synchronisé IA Exception Bundle, MediaBundle et Flow. DarkwoodBundle a
été synchronisé par un push normal après le refus du jeton GitHub App.
Le [workflow de distribution Navi](https://github.com/darkwood-com/darkwood/actions/runs/46243827205)
a synchronisé le dernier commit. Les cinq arbres et leurs références
`dev-main` ont été vérifiés.

Pour DarkwoodBundle, la contrainte propre au bundle reste PHP ≥ 8.4.
Avec Symfony 8.2.0, Composer nécessite au moins PHP 8.4.1. La résolution
a été simulée à ce minimum. Utiliser le footer avec `product_keys` ou la
variable Twig `darkwood_identity` si une application incluait le fragment
supprimé `identity-navigation.html.twig`.

Les simulations Composer ont réussi sur les verrous de Darkwood Portal,
Darkwaar, HeroClip, DJ Matyo, Geo, Job, Uniflow et Navi Core. Ces verrous
utilisaient déjà Symfony 8.2.0. La publication ne nécessite pas de
redéploiement applicatif. Flow conserve sa série stable 8.1 et réserve
les changements PHP 8.6 à sa prochaine version majeure.
