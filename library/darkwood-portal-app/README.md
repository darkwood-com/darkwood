# Darkwood Portal App

An anonymous reader for Darkwood articles and products. Symfony runs inside Nativella on the device. The development build fetches synthetic content from a local instance of the Portal API. It does not contain articles, a database dump or a user account.

## Start from a checkout

Use the full Darkwood monorepo. The reader needs PHP 8.5 with SQLite and the extensions in composer.json. The Portal API needs its own PHP 8.6 shell. Enable Nix flakes. From the repository root, prepare the server and then the client.

```sh
cd library/darkwood-portal
nix develop -c composer install --prefer-dist --no-scripts --no-interaction
cd ../darkwood-portal-app
nix develop ./tools/env -c bin/setup
bin/dev api
```

In another terminal under library/darkwood-portal-app run the Web preview.

```sh
nix develop ./tools/env -c bin/dev web
```

Open [the reader](http://127.0.0.1:18952/). Both services bind to loopback. Port 18951 serves only public reader requests and one sample image. The API fixture uses the real Portal test kernel, CI settings and a separate SQLite database under var/fixture. It has no production database access. To replace the synthetic fixture data, stop the fixture server, run `nix develop ./tools/env -c php tests/seed.php` and restart the API.

## Native development

On an Apple Silicon Mac, install Xcode and an iOS simulator runtime. Select the full Xcode developer directory. Run these commands from the card directory with PHP 8.5 and Composer on PATH. The first build downloads the pinned Nativella 0.8.0 tool and the requested templates, then checks SHA-256. The iPad uses the iOS simulator build.

```sh
nix develop ./tools/env -c bin/build macos
bin/preview macos
nix develop ./tools/env -c bin/build ios
bin/preview ios
bin/preview ipad
nix develop ./tools/env -c bin/build android
bin/preview android
```

For Apple devices choose a specific simulator with the SIMULATOR_ID environment variable. The launcher prefers a running device of the requested family. The Android command requires adb and an ARM64 target with USB debugging enabled. It uses adb reverse for the development API and installs a debug APK. No store signing profiles are needed. Do not distribute these development builds.

The default development identifier is com.darkwood.portalapp.dev17. The version is 0.1.0. Build directories and manifests live under var/build. Each platform has a file ending in .current pointing to its latest verified output. Use `bin/clean` to remove generated resources, framework cache and local builds, then run setup again. This leaves preferences, downloaded tools and fixture data intact.

## API and tests

Keep the development API running for the contract tests. From this card run the first command in the reader shell and the next two in the Portal shell.

```sh
nix develop ./tools/env -c php tests/contract.php
cd ../darkwood-portal
nix develop -c php ../darkwood-portal-app/tests/authorization.php
nix develop -c php ../darkwood-portal-app/tests/openapi.php api:openapi:export --output=../darkwood-portal-app/var/openapi.json
```

The contract test creates a short-lived record in the local fixture. Avoid concurrent tests against the same fixture. It checks localized lists and details, visibility, filtering, image downloads, edits, removal outside the current page and preference retention. The authorization test checks anonymous denial on the original article routes.

See [reading and distribution](docs/architecture.md) for the API, synchronization limits and build boundaries. This application does not require the API Platform server packages at runtime.

## Preview with live public data

After the four reading operations have been deployed, use the public read-only API without running the local fixture. Stop the previous Web preview before reusing its port.

```sh
nix develop ./tools/env -c env TARGET=production bin/dev web
nix develop ./tools/env -c env TARGET=production bin/build macos
nix develop ./tools/env -c env TARGET=production bin/build ios
```

Launch with the same preview commands as above. Production content, preferences and favorites use a separate SQLite store. The local development builds retain their development application identifier.

## PHP quality

The monorepo matrix selects the [Navi workflow](../darkwood-php/docs/php-quality.md) and the PHP 8.5 shell for this reader. The default shell stays small. The quality profile adds Navi's pinned tools without adding development packages to the application or its native builds.

Run these commands from this directory after installing the application dependencies.

```sh
nix develop ./tools/env#quality
castor --castor-file=tools/castor.php php-cs-fixer --dry-run
castor --castor-file=tools/castor.php phpstan
castor --castor-file=tools/castor.php phpunit
```

The fixer inherits Navi's rules with a reader-specific file list. PHPStan checks application sources at level 5. The PHPUnit task checks the Symfony container, Twig and YAML before running offline tests with temporary SQLite databases and mocked HTTP responses. The tasks prepare shared resources from the same checkout. No API server or Apple SDK is needed for these checks.

To reproduce the CI shell directly, run `nix develop --file tools/env/shell.nix --arg withQualityTools true`. The separate integration tests described above exercise the Portal server and require its PHP 8.6 environment.
