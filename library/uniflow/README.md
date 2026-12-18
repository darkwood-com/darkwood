Uniflow
-------

<p align="center">
  <a href="https://uniflow.io">
    <img src="library/uniflow-client/src/assets/images/logo.svg" height="128" alt="Uniflow">
  </a>
</p>

## Introduction

[Uniflow](https://uniflow.io/) is Darkwood’s workflow automation platform. Use it to design, organize and run workflows, including recurring tasks. Browse published examples in the [public flow catalogue](https://uniflow.io/flows).

[Darkwood Flow](https://flow.darkwood.com/) is the PHP library for composing and running asynchronous pipelines in code.

## Documentation

The official Uniflow documentation can be found under: [https://uniflow.io/docs](https://uniflow.io/docs)

Additional information and example workflows on the uniflow.io website: [https://uniflow.io/flows](https://uniflow.io/flows)

## Building shop assets

Run these commands in the existing Nix environment, after installing Composer
dependencies. The npm lockfile includes packages from Composer's `vendor/`
directory.

```sh
npm ci --ignore-scripts
npm run build:prod -- --config-name app.shop
node tools/check-shop-runtime.mjs
php bin/console asset-map:compile
```

The storefront and flow embeds load Bootstrap, the common theme and the shop
styles from DarkwoodBundle via AssetMapper. The shop Sass is maintained and
compiled in DarkwoodBundle. Encore still builds the JavaScript for the flow
editor and the other shop components.

## Domain BDD tests

Run `behat.dist.php` with PHP 8.5 and Behat 4.0.0. The PHP 8.5 exception
applies to BDD tooling because this Behat release excludes PHP 8.6.
Use the existing development dependencies and a fresh PostgreSQL 15 database
with the project's Doctrine schema and test configuration. Set
`APP_ENV=test` and `DATABASE_URL` to that database before running the tests.
The product and coupon scenarios exercise foreign keys and row locking, so
SQLite cannot validate all six suites.

```sh
php vendor/bin/behat --config=behat.dist.php
php vendor/bin/behat --config=behat.dist.php --suite=domain_managing_shipping_methods
```

The PHP configuration runs the Sylius domain scenarios. The historical browser
configuration remains in `behat.yml.dist` and requires its browser drivers.

## Support

If you have problems or questions go to our contact page, we will then try to help you as soon as possible:

[https://uniflow.io/contact](https://uniflow.io/contact)

## License

Uniflow is [fair-code](http://faircode.io) distributed under [AGPL-3.0 License with Commons Clause](https://github.com/uniflow-io/uniflow/blob/1.x/LICENSE.md) license.

Additional information about license can be found in the [FAQ](https://uniflow.io/docs/faq#which-license-does-uniflow-use) page.

## Darkwood Identity

La boutique charge le logo Uniflow et le footer depuis DarkwoodBundle
(`darkwood/images/products/uniflow.svg`, `darkwood/styles/identity.css`).
Compiler avec `APP_ENV=prod APP_DEBUG=0 php bin/console asset-map:compile`
après l’installation du lockfile. Le layout public et les pages authentifiées
qui l’étendent gardent Encore et Sass pour leurs assets propres.

### Frontend dependency check

Use Node 24 for the Encore build. The css-what 8.1.0 override keeps the
selector parser fixed across the SVGO and pretty-error dependency trees.
It crosses their declared major ranges. Remove the override when both
parents resolve a fixed version natively. After dependency changes run
`npm ci --ignore-scripts`, `npm audit` and `npm run build:prod` after
installing Composer dependencies. Check SVG styles and the error renderer.

### Sylius and PHP 8.6

Uniflow requires Sylius 2.3.4 or newer in the 2.x series
and PayPal 2.2+ within 2.x. Keep Twig Hooks and Twig Extra
within the ranges supported by Sylius. Use Composer to resolve them together.

ResourceBundle 1.14.3 calls the deprecated `spl_object_hash()` when caching
generic repositories. The local `SyliusRepositoryFactory` uses the entity
manager ID and mapped class instead. Custom repositories still use the
original factory. Remove the decorator when the upstream implementation
supports PHP 8.6 and rerun all six Behat domain suites on a disposable
database. The scenarios purge data before each run.

### Sylius 2.3 compatibility contracts

Sylius 2.3.4 still requires three abandoned packages. Uniflow supplies only
the interfaces and methods used by its locked dependency graph in `compat/`.
Composer's exact-version `replace` entries describe this application-specific
substitution. They do not provide the full Doctrine Common or Behat libraries.

* Sylius and Gedmo use Comparable for taxons and product variants.
* The fallback string functions use Symfony String. Existing persisted slugs
  are unchanged. Test new locales before regenerating catalog URLs.
* Payum discovers the legacy HTTP interfaces. The installed PSR-7 providers
  implement them. New integrations should use PSR-17 directly.

Keep `compat/` in every deployment before generating the Composer autoloader.
Run `php tests/sylius-compat.php` with and without dev dependencies, compare
routes, and run the domain scenarios after any dependency update. If a new
package requires one of these libraries, review its usage before deployment.
Remove each replacement and its corresponding code as soon as the upstream
requirement disappears. Do not copy these declarations to other applications.

### Payum on PHP 8.6

Uniflow patches two payum/core 1.7.7 bridges after Composer generates the
autoloader. For an installation using --no-scripts, run
`php bin/patch-payum.php` in the staged release before warming the cache.
The patch checks both upstream files and can be run repeatedly. Review
changes to these files on upgrades and remove the hook when upstream fixes
both deprecations. Run `php tests/payum-compat.php` and
`php tests/sylius-compat.php` to check the Twig loader, payment detail
mutations and HTTP factories. The ArrayAccess bridge snapshots input at
construction and forwards writes and unsets. Do not mutate the source
independently while using the wrapper.

### Existing installations

Apply migration App\Version20261218053000 before switching to the build
without Mollie. It supplies the former default for abandoned_email when
creating carts. Keep legacy columns and tables through the rollback window.
Do not apply a destructive schema diff. Restore the previous application
and assets before reverting the migration.
