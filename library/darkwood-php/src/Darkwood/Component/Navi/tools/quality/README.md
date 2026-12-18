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

## PHPStan levels

Applications use level 5. Reusable libraries and bundles use level 6.
Dedicated configurations take precedence. Preserve stricter checks.
For projects using defaults, tools/phpstan/check-api also requires level 8
for src/Api, even if the full analysis has already reported errors.

## Card defaults

The matrix calls profile.php for active Composer directories. Existing tool
configurations take precedence. Review the TSV diff when adding or retiring a
project. The default profile includes PHPStan,
a read-only style check and a PHPUnit suite. CardTest checks Composer loading,
PSR-4 paths and the kernel type. Scripts without classes get a syntax check.
These smoke tests do not establish business coverage. Add tests/*Test.php
for behaviour. Dedicated configurations keep their own rules and levels.

Run bash /path/to/tools/quality/defaults phpstan from an installed card in
the Navi shell. The other modes are php-cs-fixer and phpunit. Outside Nix set
NAVI_PHARS=true to use the verified PHARs. Linux x64 CI uses the checked
Symfony Language Tools archive for source-only diagnostics on Symfony apps
and bundles. Existing runtime checks remain separate.

## Rector and deprecations

Run from the root of an installed Composer project in the same PHP shell as CI.
Set TOOL to the absolute path of this checkout's tools/rector directory. In
the public monorepo the owner is library/darkwood-php/src/Darkwood/Component/Navi.
In the private monorepo use tools/rector at the root.

    bash "$TOOL/check" --install
    bash "$TOOL/check"
    bash "$TOOL/check" --json
    bash "$TOOL/check" --strict

Run the installation once and after a tool lock change. The tool lock is
independent from application dependencies. The private repo carries a snapshot
so a CircleCI checkout needs no public sibling. Compare composer.json,
composer.lock, castor.php, check, scan.php, deprecations.neon and rector.php
with the public owner when updating. For a standalone mirror that imports a
Castor task, export NAVI_RECTOR_DIR pointing at the installed shared tool.

The coverage inventory enables both checks for active PHPStan projects.
Scan src and app, or root PHP scripts, Output and jev for flat projects.
Exclude vendor and fixtures. This pass does not cover test suites, YAML or Twig.
Rector selects upgrades from the project's PHP constraint and installed
Symfony, Doctrine and Twig versions. The CI target for Portify, which has no
declared minimum, is 8.6. Use the PHP 8.5 shell for Portal App.

The normal PHPStan run keeps its original level and suppression checks. The
separate deprecation pass selects deprecated symbol diagnostics from the
extension. Its counts can include several references to one API. Console
checks count lines mentioning deprecations, including dependencies, during
the existing Symfony checks. They do not measure production traffic.

The blocking profile checks obsolete curl_close, imagedestroy and finfo_close calls.
For PHP projects it also enforces short arrays, explicit public method
visibility, multi-level dirname, unused catch variable removal and ::class
on objects. Symfony Console commands additionally use named exit codes.
The profile also enforces first-class function callables, clamp() on PHP
8.6+, readonly properties and classes, typed class constants and explicit
Autowire param/env arguments. Check bounds, inherited contracts and
service wiring when reviewing changes. Keep both scan.php copies in sync.
The enforced list in scan.php includes array searches, first/last access,
CSV escape arguments, constructor promotion, exception handling, Symfony
command attributes, route loaders and Doctrine join and ordering updates.
Review the semantics of each fix even when the check blocks CI. For example,
a username can differ from a security identifier. Generic method renaming,
argument removal and subscriber conversion remain advisory. Manual event
dispatchers can require EventSubscriberInterface, and extension signatures
must be checked against the installed runtime before removing arguments.
Rector selects rules applicable to the installed versions. Both CI and
Navi maintenance fail on gated findings and analysis errors. Review any
new rule against the complete project family before enabling it. Check
CSV separators, exception hierarchies and mutability before accepting
related suggestions. Remaining rules are advisory. Use --strict
locally to reject all findings. For a reviewed single project in a clean
branch, --apply runs Rector on that project's sources. It is disabled under
CI. Review the diff, run style, regular PHPStan, existing tests and smoke
checks, then run the report again. No change to dependency code is required.

Where a lock exists, the scan compares installed runtime package versions
and source references with composer.lock. A mismatch fails CI and prevents
local --apply. The local read-only report includes drift and flags provisional
results. Run composer install in a clean checkout before reviewing changes.

## Twig CS Fixer

The repository runs one blocking check across active Twig files, including
templates outside standard Symfony directories. The owner is Navi. Keep the
private snapshot identical, including the tool lock and Twig ruleset.
No application dependency is required. From the repository root run

    TOOL="$PWD/library/darkwood-php/src/Darkwood/Component/Navi/tools/twig-cs-fixer"
    composer --working-dir="$TOOL" install --no-scripts --no-plugins --no-interaction
    php "$TOOL/check.php" --list
    php "$TOOL/check.php"

Run the same command inside a card to narrow the scope. Only an explicit
local --fix can rewrite files. Review whitespace and rendered HTML, then
run the check again and Symfony lint:twig in installed applications.
CI uses --github for GitHub annotations and text output in CircleCI.

Coverage records the nearest Composer owner of each tracked template.
The linter also includes new unignored files. Archived trees, fixtures,
dependencies, tools and generated directories are excluded. A new owner
requires regeneration of the quality inventory. A failed scan or a style
violation returns nonzero. No finding is automatically accepted.
