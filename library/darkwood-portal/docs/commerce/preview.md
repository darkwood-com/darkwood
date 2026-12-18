# Portal commerce rehearsal

No provider capture, recurring billing or production activation. Access requires an authenticated Portal session, a loopback request and an isolated PostgreSQL database named p3_demo. Do not serve tools/ or expose this environment. A test account must be provisioned with the normal Symfony password hasher. Never import credentials from another environment.

## Install

Use the monorepo checkout, PHP 8.6, the card Nix environment, PostgreSQL 17 and local secrets. Install the Composer lock without plugins or scripts, then build assets with npm ci and npm run build. The Credit namespace is loaded from the sibling DarkwoodBundle source until the distribution mirror carries the DTO. No Composer path repository or new release is required.

For a **new empty PostgreSQL database only**, after configuring local application variables, execute the following from the card root.

    php tools/postgres/bootstrap.php --empty-postgres
    php bin/console doctrine:migrations:migrate -n
    php bin/console doctrine:schema:validate

The immutable DDL snapshot includes ORM mappings through Version20261218113000. history.txt lists precisely the superseded historical versions. The installer records them with null execution dates and excludes all later migrations. Legacy MySQL operations cannot initialize a blank PostgreSQL database. The snapshot does not seed any website data. On an existing installation use the normal Doctrine journal, check versions and apply only pending compatible changes. Never bootstrap over existing data.

## Local switches

Set PORTAL_COMMERCE, PORTAL_FAKE_COMMERCE, PORTAL_WALLET, PORTAL_WALLET_HEADER, PORTAL_STORE and PORTAL_PURCHASE to 1 only in the isolated simulator. ROLE_SUPER_ADMIN is required unless PORTAL_WALLET_ALL is explicitly enabled. PORTAL_CREDIT_READ gates the read API separately. No public promotion, funding, redemption or cross-product API exists. CREDIT_NAME, CREDIT_PLURAL and CREDIT_SYMBOL change presentation only. The test checkout is not an external PSP adapter.

    php tools/commerce/seed.php
    php tools/commerce/verify.php
    php tools/commerce/concurrency.php
    php bin/console portal:commerce:audit

The audit runs one read-only SQL statement. A nonzero result needs review. Grants are keyed by order. Refund inputs are cumulative cents. Failed reversals never create negative balances. The simulated payment inbox can be retried with recover(). Historical Bonzai events must never be treated as simulator events.

## Offline import

Run extract.php from the legacy Uniflow root using a read-only account. REVIEWED_CATALOG_COPY=1 is only for reviewed, anonymized *_demo restores. Exclude all credentials, emails and sensitive metadata. Use a one-to-one customer ID to verified Portal UUID map. Never commit snapshots or mappings.

    php tools/commerce/import.php --batch=250 --map=verified.json < snapshot.json
    php tools/commerce/import.php --batch=250 --apply --map=verified.json < snapshot.json

Use --stop=3 to interrupt after three batches. Reuse an identical snapshot to resume. Conflicts require review. Orders and payments in the source stop extraction. Staged promotions are not activated. Control file digests, localized descriptions, tax and promotion rules separately before any cutover.
