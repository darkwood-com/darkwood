# Distribution des packages Darkwood PHP

Le code se développe sur `main` du [monorepo Darkwood](https://github.com/darkwood-com/darkwood).
Le manifeste [distribution-cards.json](../../../.github/distribution-cards.json)
définit la source, le dépôt de distribution et les contrôles de chaque package.

| Package Packagist | Source dans `src/Darkwood` | Proxy GitHub | PHP et Symfony |
|---|---|---|---|
| [darkwood/darkwood-bundle](https://packagist.org/packages/darkwood/darkwood-bundle) | `Bundle/DarkwoodBundle` | [darkwood-php-bundle-darkwood-bundle](https://github.com/darkwood-com/darkwood-php-bundle-darkwood-bundle) | PHP ≥ 8.4, Symfony ^7.4 ou ^8.1 |
| [darkwood/ia-exception-bundle](https://packagist.org/packages/darkwood/ia-exception-bundle) | `Bundle/IaExceptionBundle` | [darkwood-php-bundle-darkwood-ia-exception-bundle](https://github.com/darkwood-com/darkwood-php-bundle-darkwood-ia-exception-bundle) | PHP ≥ 8.5, Symfony ^8.1 et Symfony AI ^0.12.0 |
| [darkwood/media-bundle](https://packagist.org/packages/darkwood/media-bundle) | `Bundle/MediaBundle` | [darkwood-php-bundle-darkwood-media-bundle](https://github.com/darkwood-com/darkwood-php-bundle-darkwood-media-bundle) | PHP ≥ 8.5, Symfony ^8.1, Flow ^8.1.6 |
| [darkwood/flow](https://packagist.org/packages/darkwood/flow) | `Component/Flow` | [darkwood-php-component-flow](https://github.com/darkwood-com/darkwood-php-component-flow) | PHP ≥ 8.5 en stable, PHP ^8.6 sur `dev-main`, Symfony ^8.1 |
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
source `ee5c052249a51c0b3ff80024d790f8fa92a8c8c1`. Flow `v8.2.0`
reprend exactement ce commit de maintenance. Flow `dev-main`
contient les évolutions PHP 8.6 prévues pour la prochaine majeure et ne satisfait pas la contrainte
`^8.1.6` de MediaBundle. Les proxies distribuent les sources sur `main`.
Flow utilise aussi `gh-pages` pour sa documentation.

### Marquer la provenance dans le monorepo

Une fois le tag simple publié sur le proxy, comparer l’arbre complet du
commit tagué avec le sous-répertoire source du commit canonique. Utiliser
le même commit de `origin/main` pour plusieurs packages si tous les arbres
correspondent. Pour une version de maintenance, retrouver le commit
historique exact.

| Package | Préfixe du tag dans le monorepo |
|---|---|
| DarkwoodBundle | `darkwood-php-bundle-darkwood` |
| IA Exception Bundle | `darkwood-php-bundle-ia-exception` |
| MediaBundle | `darkwood-php-bundle-media` |
| Navi | `darkwood-php-component-navi` |
| Flow | `darkwood-php-component-flow` |

Vérifier les tags locaux et distants. Conserver tout tag existant et signaler
les écarts. Créer et pousser explicitement les tags annotés au format
`<préfixe>/vX.Y.Z`. Pour Navi, depuis la racine du monorepo, avec le SHA
canonique et un clone du proxy déjà vérifiés :

```bash
version=v8.2.0
tag="darkwood-php-component-navi/$version"
source=library/darkwood-php/src/Darkwood/Component/Navi
test "$(git rev-parse "$canonical_sha:$source")" = \
  "$(git -C "$proxy_checkout" rev-parse "refs/tags/$version^{tree}")" &&
  git tag -a "$tag" "$canonical_sha" -m "🏷️ Map darkwood/navi $version provenance" &&
  git push origin "refs/tags/$tag"
```

Confirmer la référence du commit via `git ls-remote --tags origin`. Les
workflows de distribution se déclenchent sur les changements de `main`
ou sur demande. Les publications GitHub et la synchronisation Packagist
partent des proxies. Vérifier que Packagist affiche la dernière stable et
que les métadonnées Composer pointent sur le SHA et l’archive attendus.
Vérifier la livraison du webhook proxy avant de demander une mise à jour
manuelle.

### Publier les annonces sur le blog Darkwood

Pour chaque nouvelle stable distribuée, publier un article technique dans
le carnet Joplin Blog. Comparer les tags du proxy afin de documenter les
changements livrés. Vérifier l’absence de doublon par couple package/version.
Utiliser les blocs `release-key` et `article-type` avec la valeur `release`.
Conserver le bloc `article-id` pour les mises à jour.

Préparer les titres et contenus FR, EN et DE avec
`navi:joplin:translate`, vérifier que le code et les liens ont été conservés
et attacher une cover carrée via `cover-path`. Publier avec
`navi:joplin:darkwood-publish <noteId>`, puis contrôler chaque URL, sa cover,
les métadonnées et la liste Release.

Publier les annonces depuis la note liée à l’article avec
`navi:joplin:social-publish`. Vérifier les comptes et la destination
Darkwood, puis relever les confirmations et les liens publics disponibles.
Consigner les versions, les URLs Joplin et publiques, les covers, les
confirmations sociales et les blocages dans le rapport de release.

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
redéploiement applicatif. Lors de cette publication initiale, Flow est resté
en `v8.1.12`. Les changements PHP 8.6 restent réservés à sa prochaine version majeure.

### Vérification Packagist et tags de provenance

Lors du premier contrôle, les quatre versions `v8.2.0` et Flow `v8.1.12` étaient
les dernières stables affichées sur leurs pages publiques. Les cinq packages figurent sur la
[page du vendor](https://packagist.org/packages/darkwood/). Les dates du
29 novembre pour les releases 8.2.0 et du 26 novembre pour Flow concordent
avec les métadonnées de version. Les contraintes PHP et Symfony, les
références source et dist concordent entre les pages, l’index Composer v2,
`composer show --all` et les manifests des proxies. Les cinq archives ZIP
ont été téléchargées et contrôlées. Les webhooks Packagist sont actifs
sur `push` et leurs livraisons récentes ont reçu HTTP 202. DarkwoodBundle
affiche correctement `v8.2.0` en accès direct. Une capture indexée de la
page affichait encore `v8.1.12`. Aucun rafraîchissement manuel n’a été
nécessaire. [Documentation de la synchronisation Packagist](https://packagist.org/about#how-to-update-packages)

| Package | Tag annoté du monorepo | Commit canonique |
|---|---|---|
| DarkwoodBundle | [darkwood-php-bundle-darkwood/v8.2.0](https://github.com/darkwood-com/darkwood/tree/darkwood-php-bundle-darkwood/v8.2.0) | `6abb41e034814bce987a695587844224fdb88abc` |
| IA Exception Bundle | [darkwood-php-bundle-ia-exception/v8.2.0](https://github.com/darkwood-com/darkwood/tree/darkwood-php-bundle-ia-exception/v8.2.0) | `6abb41e034814bce987a695587844224fdb88abc` |
| MediaBundle | [darkwood-php-bundle-media/v8.2.0](https://github.com/darkwood-com/darkwood/tree/darkwood-php-bundle-media/v8.2.0) | `6abb41e034814bce987a695587844224fdb88abc` |
| Navi | [darkwood-php-component-navi/v8.2.0](https://github.com/darkwood-com/darkwood/tree/darkwood-php-component-navi/v8.2.0) | `6abb41e034814bce987a695587844224fdb88abc` |
| Flow | [darkwood-php-component-flow/v8.1.12](https://github.com/darkwood-com/darkwood/tree/darkwood-php-component-flow/v8.1.12) | `ee5c052249a51c0b3ff80024d790f8fa92a8c8c1` |

Les quatre arbres de `6abb41e03` sont identiques aux arbres de leurs tags
proxies. Le commit historique de Flow est cité par le commit proxy publié
et son arbre est identique. Pour DarkwoodBundle, le préfixe demandé suit
le modèle des bundles historiques. Les cinq tags sont publics et les
références préexistantes ont été vérifiées après le push. Le push de tags
n’a déclenché aucun workflow de distribution. Les releases et tags
simples des proxies restent les références Packagist.

### Alignement de Flow sur la série v8.2.0

Flow [v8.2.0](https://github.com/darkwood-com/darkwood-php-component-flow/releases/tag/v8.2.0)
pointe sur le même commit proxy que `v8.1.12`, soit
`6ac47fa34c5e1d4428fb5b66d581758ddeecb555`. Le tag de provenance
[darkwood-php-component-flow/v8.2.0](https://github.com/darkwood-com/darkwood/tree/darkwood-php-component-flow/v8.2.0)
pointe sur `ee5c052249a51c0b3ff80024d790f8fa92a8c8c1`.
Les contraintes du manifeste et les fichiers distribués sont identiques
à ceux de `v8.1.12`. Les évolutions PHP 8.6 de `main` restent destinées à
la prochaine version majeure.

[Packagist](https://packagist.org/packages/darkwood/flow#v8.2.0) affiche
`v8.2.0` comme dernière version stable. Une installation neuve de
MediaBundle `v8.2.0` sous PHP 8.5.12 avec Symfony 8.2.0 sélectionne
Flow `v8.2.0` via la contrainte existante `^8.1.6`.
