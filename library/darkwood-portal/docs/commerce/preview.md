# Local credit preview

This is a noncommercial simulator. No PSP, conversion, automatic production migration or sale is enabled. Never publish tools/ as a document root. PHP 8.6, PostgreSQL 17, pdo_pgsql and the regular Portal development environment are required. The API output class must come from the matching local darkwood-bundle checkout before the dev-main lock is renewed.

Use an empty local database named portal_demo with no production credentials. In the Portal directory, after installing the locked dependencies and configuring the Symfony development environment with dummy providers, run the following in a local shell.

    export PORTAL_FAKE_COMMERCE=1
    export DATABASE_URL="postgresql://$(whoami)@127.0.0.1:58932/portal_demo?serverVersion=17"
    export DARKWOOD_CUSTOMER_DATABASE_URL="$DATABASE_URL"
    php -d apc.enable_cli=1 tools/commerce/initialize.php
    php -d apc.enable_cli=1 tools/commerce/seed.php
    php -d apc.enable_cli=1 tools/commerce/verify.php
    php -d apc.enable_cli=1 -S 127.0.0.1:8791 tools/commerce/demo.php

Initialize only once. The empty schema harness uses Doctrine metadata and the wallet migration SQL. It does not mark historical migrations as executed. Do not run migrate against this demo. The local fixture has a simulated administrator switch. The Symfony /account/credits route uses the authenticated Portal principal and ROLE_ADMIN separately. Both require loopback and portal_demo. GET /api/me/credits uses ROLE_USER and an independent PORTAL_CREDIT_READ flag, disabled by default.

## Data rehearsal

Run extract.php via standard input from the legacy Uniflow root with read-only privileges. Orders or payments stop extraction. The default projection carries numeric structure and prices only. REVIEWED_CATALOG_COPY=1 is for inspected, anonymized *_demo restores only. Inspect text and configuration before export. Media files are not included. Never commit snapshots or mappings.

    php tools/commerce/import.php --batch=250 < snapshot.json
    php tools/commerce/import.php --batch=250 --apply --map=verified.json < snapshot.json

Use a verified one-to-one customer ID to Portal UUID JSON object. No email matching. Run on a fresh isolated database for each snapshot. Compare counts and unresolved accounts, correct the source and retry immutable input. --stop=1 exercises a controlled interruption after one batch. Keep the staging area offline until every rejected row and all policy and pricing differences are resolved.

## Semantics

CreditLedger projects balances by source and destination from an append-only journal, serialized per wallet at PostgreSQL READ COMMITTED. No direct SQL access for clients. Grants and refunds are privileged actions. A confirmed sale uses a stable order reference. Refund notifications are cumulative EUR cents. Unavailable funds leave the event open for review. The fake checkout uses Sylius models for pricing, not a fully mapped Sylius order aggregate. No external callbacks. No recurring mandates. A worker for expired holds and manual review of stuck notifications are required before commercial use.
