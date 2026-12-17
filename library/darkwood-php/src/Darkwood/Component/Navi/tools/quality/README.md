# Navi quality checks

Run in a disposable checkout of an installed card. The checks use synthetic
production settings, warm caches and compile assets. Select the same PHP shell
and extensions as the card. From a card, with NAVI set to the absolute path
of the Navi component, run:

    castor --castor-file="$NAVI/tools/castor.php" quality-check
    castor --castor-file="$NAVI/tools/castor.php" quality-check --check=translations

The same entry point without Castor is bash "$NAVI/tools/quality/check" auto.
Automatic Symfony checks require a tracked console, bundle configuration and
installed FrameworkBundle. Explicit checks include container, yaml, twig,
translations, assets and warmup. Database replay is reserved for explicitly
listed projects in isolated CI with a disposable PostgreSQL service.

From the monorepo root:

    php .github/scripts/php-quality-matrix.php | bash "$NAVI/tools/quality/coverage" .github/php-quality.tsv
    bash "$NAVI/tools/quality/audit"

Review coverage changes with --print in place of the TSV path before updating
the versioned inventory. The weekly audit runs with active, including tools.
Use archives to check historical projects marked by ARCHIVE.md separately.
No argument checks both scopes. Do not execute archived code without review.

Portal CI checks the public reading contract against the offline client.
The client job checks two independent unsigned staging trees, not platform
binaries. Workflows using sibling cards belong to the monorepo only.
