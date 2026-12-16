# DarkwoodBundle

Shared Darkwood Identity links, assets and Twig templates for Symfony. The
development source is in the [Darkwood monorepo](https://github.com/darkwood-com/darkwood/tree/main/library/darkwood-php/src/Darkwood/Bundle/DarkwoodBundle).
The distribution repository contains the released package at its root.

```sh
composer require darkwood/darkwood-bundle:^8.2
APP_ENV=prod php bin/console asset-map:compile
```

Register `Darkwood\Bundle\DarkwoodBundle\DarkwoodBundle::class => ['all' => true]`
in `config/bundles.php` if Symfony Flex has not registered it. Enable the
Symfony translator to use the bundled locale labels.

```twig
<link rel="stylesheet" href="{{ asset('darkwood/styles/identity.css') }}">
{% include '@Darkwood/components/footer.html.twig' with {
    product_keys: ['darkwood'],
} only %}
```

`product_keys` is an ordered list of public product identifiers.
`portal_url` and `contact_url` override the canonical defaults.
The footer includes Contact and Legal mentions. Its Bootstrap utilities
align the links on the right and let them wrap on narrower screens.

Symfony installs the CSS, SVGs, fonts and JavaScript as public bundle assets.
This works with both Encore and AssetMapper. Applications can keep their own
styles and optionally load `darkwood/styles/tokens.css` or use the
[design reference](docs/design.md). Jost is included under its OFL license.

Consumers install released versions from Packagist and commit their lockfile.
Release and rollback instructions live in the canonical monorepo.

## Assets partagés

Le bundle enregistre son dossier `assets/` sous le préfixe AssetMapper `darkwood`.
Les chemins logiques sont `darkwood/styles/identity.css`,
`darkwood/styles/product.css`, `darkwood/styles/tokens.css`,
`darkwood/images/products/*.svg` et `darkwood/js/youtube.js`.
Utiliser `asset()` dans Twig et recompiler les assets à chaque mise à jour du bundle.
`product.css` charge les tokens et la police Jost. Les sites conservent leurs
feuilles spécialisées pour le lecteur vidéo, le studio audio et la cartographie.
Le fichier [design.md](docs/design.md) documente la provenance des logos.

Le catalogue `data/identity.json` définit l’ordre, les liens et les marques
du sélecteur Darkwood Identity. La documentation Hugo de Flow le lit
également pendant sa compilation statique.

## Thème Sass

Maintenir le thème dans `assets/sass/`. `_variables.scss` configure Bootstrap
avant sa compilation. Les autres partiels déclarent les palettes claire,
sombre et sépia, la typographie Jost, la disposition et les composants Identity.
Le thème partagé applique le lissage de police sur les racines `.dw-product`
et `.dw-theme`.
Les styles spécifiques à un produit restent séparés du thème commun.

Le lockfile npm fixe Bootstrap 5.3.9, comme la boutique Uniflow et Portal,
et Dart Sass 1.77.6. Depuis la racine du bundle, dans le shell Nix du projet
avec Node.js 22, lancer les commandes suivantes.

```sh
npm ci
npm run build:css
npm run check:css
```

Committer les sources et la sortie du compilateur. Le contrôle recompilé
compare les fichiers octet par octet. La CI du monorepo et la publication
du proxy exécutent ce même contrôle. Sass et Node.js servent à la maintenance
du bundle. Les consommateurs Composer chargent le CSS distribué.

Une page qui utilise le Bootstrap du bundle peut charger
`asset('darkwood/styles/darkwood.css')` avant son CSS applicatif.
Une application qui fournit déjà son Bootstrap, comme Portal,
charge `asset('darkwood/styles/darkwood-shared.css')`. Cette sortie utilise
les mêmes partiels Sass et comprend les tokens, Jost et Darkwood Identity.
Le bundle compile aussi la variante Bootstrap de l’accueil Portal dans
`darkwood/styles/bootstrap-darkwood-home.css`. Le Portail l’intègre à son
entrée CSS d’accueil pour conserver une seule feuille critique. Les applications
peuvent aussi la référencer directement par AssetMapper.
Uniflow charge `darkwood/styles/darkwood.css` puis `darkwood/styles/uniflow.css`.
Cette deuxième feuille compile les ajustements du shop dans
`assets/sass/uniflow/` sans inclure une deuxième copie de Bootstrap.
Les anciens chemins `product.css`, `identity.css` et `tokens.css` sont des
sorties de compatibilité pour les consommateurs versionnés.

AssetMapper versionne les feuilles de style et la police. Le site Hugo
de Flow peut copier les fichiers compilés et les ressources associées vers
son dossier statique. Les fichiers Sass restent des sources de maintenance.

## Public X links

Use public `https://x.com/` links and the X mark from the [official brand toolkit](https://about.x.com/en/who-we-are/brand-toolkit). Give icon-only links an accessible label. The shared icon follows the foreground color of the link.

```twig
<a href="https://x.com/darkwood_com" aria-label="Darkwood on X">
    {{ include('@Darkwood/components/x-icon.html.twig') }}
</a>
```

AssetMapper exposes the SVG as `darkwood/images/social/x.svg`. Static sites can use the same source file. Keep protocol-level API, OAuth, embed and card identifiers compatible with their providers.

## Landing pages

The bundle provides Symfony Mailer. Its `.env` supplies default values for `MAILER_DSN`, `DARKWOOD_MAIL_FROM_ADDRESS` and `DARKWOOD_MAIL_FROM_NAME`. Set the real DSN and any sender overrides in the application's environment or secrets. The bundled null transport discards mail when no transport is configured.

Enable `darkwood.landing` in the product and configure `origin` (the canonical HTTPS origin). The landing inherits the shared sender. Override `sender_email` and `sender_name` per product when needed. A product can supply a Twig `layout` with a `body` block or use the bundle layout. Use `accept_signups: false` until the confirmation transport has been tested. Install Doctrine ORM/DoctrineBundle, Security CSRF and Rate Limiter in products that enable the feature.

Import `@DarkwoodBundle/src/Landing/LandingController.php` as attribute routes. Map the bundle's `src/Landing/Entity` directory as attributes with the prefix `Darkwood\Bundle\DarkwoodBundle\Landing\Entity` in the product's ORM configuration. Keep the three `darkwood_bundle_landing_*` tables within the product's schema filter. Use the existing migrations workflow to create the tables and seed each page. The Darkwaar migration provides a PostgreSQL example. Configure the `darkwood_landing_signup` limiter and a real mailer transport.

Seed each `LandingPage` with a stable slug and the title, description and button by locale. Include English (`en`) as the default translation. Requests for unavailable locales fall back to English. The route is `/landing/{slug}`. An address is unique per landing. The signup form requires a CSRF token. Email links display an explicit action button. GET, HEAD and prefetch requests never change the subscription. Only a POST with a valid CSRF token bound to the action, list and email link can confirm (once within 48 hours) or cancel the subscription for that list.

Pages and translations each have a private unique integer `id` generated by the database and a public `uid` as Doctrine primary key. Keep all relationships on UIDs. All three entities use `TimestampTrait`. A subscription keeps its original `created` date across resends. While confirmation is pending, `updated` tracks the latest token issuance for the ten-minute cooldown and 48-hour validity window. Only a non-null `confirmed_at` enables delivery. Unsubscribing clears both the confirmation date and any pending token. Migrate existing unsubscribe records before dropping the legacy fields (see Darkwaar migrations).

Run `php bin/console darkwood:landing:export <slug>` from the product's private console to export active confirmed subscriptions as JSON Lines, including the confirmation date and per-list unsubscribe URL. Keep the export outside the web root and use its per-recipient unsubscribe URL when sending updates.

## Optional HTTP contracts (v1)

Configure only the route names that must never be stored by browsers or shared caches.
This works without Doctrine or API Platform, including error responses on matched routes.

~~~yaml
darkwood:
    api:
        private_routes: [auth_callback, auth_complete]
~~~

Install Symfony HttpClient in the consuming application. Use a dedicated client without
default credentials, retries or redirects, and a deployment-controlled origin. Obtain
each token for this audience and operation. Never forward the incoming Authorization header.

~~~php
use Darkwood\Bundle\DarkwoodBundle\Api\{ApiClient, BlogClient, ArticleReactionInput};

$blog = new BlogClient(new ApiClient($httpClient, $configuredOrigin));
$article = $blog->getArticle('42', $readerToken);
$summary = $blog->addReaction(new ArticleReactionInput($blog->iri('42'), 'heart'), $reactionToken);
~~~

The article view checks the required projection and preserves additive JSON-LD fields.
The same input class describes POST /api/article_reactions in the provider. Provider
operations define authorization and OpenAPI. Unknown status codes outside 2xx fail
without copying remote response bodies into error messages. No automatic retries.
Keep credentials separate for editorial writes and reactions. Treat incompatible changes
to paths, required fields, status or authorization as contract revisions.

For browser sign-in, LocalReturnPath::afterLogin returns null for an invalid return
path. Choose the fallback in the application. This does not replace OIDC state,
issuer, nonce, audience or PKCE checks.

Run php tools/check-api.php /absolute/path/to/consumer/vendor/autoload.php against the installed package to exercise return paths and cache isolation. Symfony HttpClient also enables the offline transport checks.
