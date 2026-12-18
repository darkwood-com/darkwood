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
dependencies.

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

## Support

If you have problems or questions go to our contact page, we will then try to help you as soon as possible:

[https://uniflow.io/contact](https://uniflow.io/contact)

## License

Uniflow is [fair-code](http://faircode.io) distributed under [AGPL-3.0 License with Commons Clause](https://github.com/uniflow-io/uniflow/blob/1.x/LICENSE.md) license.

Additional information about license can be found in the [FAQ](https://uniflow.io/docs/faq#which-license-does-uniflow-use) page.

## Independent installation and conversion

Use PHP 8.6, PostgreSQL and a dedicated database. Supply the standard Symfony, JWT and Darkwood Identity environment variables locally. Never reuse development keys in production. Run composer install and bin/console doctrine:migrations:migrate. Only migrations/current is active. The original, partly MySQL-specific versions remain immutable.

For existing installations first restore a backup into an isolated PostgreSQL cluster. Freeze writers, compare the public schema to the supported snapshot, reconcile email conflicts and verify all customers and OAuth links before continuing. The conversion retains numeric IDs and moves the legacy store including its migration ledger into commerce_archive. Restrict its ownership to an archive role before resuming writes. Do not mount that schema in search_path. Restore the complete backup before any new writes for rollback.

OIDC still uses the pilot and linked-account switches. A linked UID is not evidence that the remote login was tested. Expire old PHP sessions on cutover. Signed API tokens retain the original customer audience. See docs/program-api.md. The old storefront, admin, payments and commerce endpoints are intentionally retired.

### Production icons

Run `npm run build:prod` after installing the PHP dependencies. The prebuild step
resolves the Twig icons with Symfony UX. Ship the generated `assets/icons/`
directory alongside `public/build/` so rendering never requires an outbound
request to Iconify. Check the home and login pages with outbound networking off.
