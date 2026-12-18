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
composer.lock, castor.php, check, scan.php, deprecations.neon, profiles.php and rector.php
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

Application references to deprecated symbols fail CI and
`navi:maintenance --modernize`, including calls into third-party APIs.
Advisory Rector profiles keep this check active.
Runtime deprecations inside vendor dependencies remain informational.

The blocking profile checks obsolete curl_close, imagedestroy and finfo_close calls.
For PHP projects it also enforces short arrays, explicit public method
visibility, multi-level dirname, unused catch variable removal and ::class
on objects. Symfony Console commands additionally use named exit codes.
The profile also enforces first-class function callables, clamp() on PHP
8.6+, readonly properties and classes, typed class constants and explicit
Autowire param/env arguments. Check bounds, inherited contracts and
service wiring when reviewing changes. Keep both scan.php copies in sync.
The enforced list in profiles.php includes array searches, first/last access,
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
branch, --apply-safe runs only the four safe rules. It is disabled under
CI. Review the diff, run style, regular PHPStan, existing tests and smoke
checks, then run the report again. No change to dependency code is required.

Where a lock exists, the scan compares installed runtime package versions
and source references with composer.lock. A mismatch fails CI and prevents
local --apply-safe. The local read-only report includes drift and flags provisional
results. Run composer install in a clean checkout before reviewing changes.

### Rector profiles

    bash "$TOOL/check" --profile=standard
    bash "$TOOL/check" --profile=safe --json
    bash "$TOOL/check" --profile=combined --json
    bash "$TOOL/check" --apply-safe
    bash "$TOOL/check" --catalog

Use the same read-only profiles from Navi Core with
`bin/console navi:maintenance <card> --modernize --rector-profile=combined --format=json`.
Use --all in place of the card for the full inventory.

| Profile | Selection | Policy |
| --- | --- | --- |
| standard | PHP and Composer upgrades with all three prepared sets | Default gate for CI and maintenance. See exceptions below. |
| upgrade | PHP and Composer version sets | Review migrations independently of the pilot. Existing gates apply. |
| reviewed | Upgrade findings filtered to the reviewed list | Inspect existing version-specific gates. |
| safe | NegatedAndsToPositiveOrs, SimplifyDeMorganBinary, SimplifyIfReturnBool and RemoveAlwaysElse | Only these can be applied locally. |
| quality | Six simplifications including named attribute arguments and explicit empty array checks | Blocking, read-only |
| dead-code | Five cleanups including redundant assignments and unused foreach keys | Blocking, read-only |
| closure-types | Closure return types and void returns | Blocking, read-only |
| type-closures | Inferred arrow function returns and array callback parameters | Blocking, read-only |
| phpdoc-cleanup | Redundant parameter, return, variable and null annotations | Blocking, read-only |
| object-checks | Nullable object and instanceof tests | Blocking, read-only |
| dead-code-private | Private method parameters and closure captures | Blocking, read-only |
| strict-types | SafeDeclareStrictTypes where compatible | Blocking, read-only |
| public-signatures | Selected return type rules, including narrowed object returns | Blocking, read-only |
| casts | Remove redundant casts when types are known | Blocking, read-only |
| comparisons | Group repeated equality checks with in_array | Blocking, read-only |
| compact | Replace literal compact calls with explicit arrays | Blocking, read-only |
| null-defaults | Omit redundant null arguments with a null default | Blocking, read-only |
| property-parameters | Infer parameter types from typed properties | Blocking, read-only |
| variables | Inline immediate returns and remove unused assignments | Blocking, read-only |
| property-defaults | Remove defaults assigned in constructors outside src/Entity | Blocking, read-only |
| named-arguments | Order named arguments by signature | Blocking, read-only |
| concatenation | Remove redundant casts during concatenation | Blocking, read-only |
| boolean-operators | Replace logical and/or with &&/\|\| while preserving precedence | Blocking, read-only |
| overwritten-assignments | Remove assignments overwritten in both branches | Blocking, read-only |
| array-parameters | Infer array parameters from dimension access | Blocking, read-only |
| named-null-defaults | Omit named null arguments with null defaults | Blocking, read-only |
| empty-arrays | Use explicit checks on known arrays | Blocking, read-only |
| directory-paths | Simplify paths relative to the source directory | Blocking, read-only |
| dead-conditions | Remove redundant branches before identical returns | Blocking, read-only |
| constructor-defaults | Initialize constant property defaults at declaration | Blocking, read-only |
| exception-chains | Preserve exception causes where safe | Blocking, read-only |
| negative-comparisons | Group repeated inequality checks | Blocking, read-only |
| single-comparisons | Simplify single-element membership tests | Blocking, read-only |
| neutral-operations | Remove neutral arithmetic operations | Blocking, read-only |
| union-returns | Infer return types and review inferred unions | Blocking, read-only |
| set-code-quality | Full Rector codeQuality set | Advisory |
| set-dead-code | Full Rector deadCode set | Advisory |
| set-type-declarations | Full Rector typeDeclarations set | Advisory |
| experimental | Code quality, dead code and type declarations | Advisory |
| combined | Same selection as standard | Advisory comparison including rule interactions. |

Each named list in `profiles.php` runs separately with `--profile=quality`,
`--profile=dead-code` or `--profile=closure-types`. Use the same names with
`--rector-profile` in maintenance. Standard loads the three official sets once. The individual
groups remain available for focused diagnostics. The scanner reads the rule
lists from the locked Rector installation and checks coverage of all groups.
Public parameter removal and switch case merging remain advisory because
of external callers and fall-through behavior. Keep the intentional empty
onFlush callback in Uniflow's DefaultUsernameORMListener. These findings
remain visible. Version-specific upgrades retain their reviewed policy.
Keep the lists disjoint. Check that the combined prepared sets still cover the
standard list after a lock update with Rector's list-rules command.
Review attribute argument order when using reflection, closure return paths
and array types before accepting changes. Check return covariance, subclasses, scalar coercion and callback input types.
Before applying these checks, review side effects in overwritten expressions,
ArrayAccess and external callers of typed methods, and argument-count checks.
Run individual groups with `--profile=array-parameters` or
`--rector-profile=named-null-defaults` during maintenance.

Review path normalization and initialization order before applying fixes.
At trust boundaries, construct a sanitized failure from approved scalar fields.
Never chain exceptions carrying credentials or private provider data.
Audit with `--profile=exception-chains` or `--rector-profile=exception-chains`.

Review evaluation order, numeric coercion and actual return contracts before
applying fixes. Keep RemoveDuplicatedCaseInSwitchRector advisory. Moving a
single label can redirect preceding fall-through cases into a different branch.

Inspect a full [Rector set](https://getrector.com/documentation/set-lists) with
`--profile=set-dead-code` or `--rector-profile=set-dead-code` before promoting
individual rules. Check call evaluation order, side effects of unused expressions
and hydration without constructors. Keep external method parameters compatible.

For example, run `--profile=null-defaults` or `--rector-profile=property-parameters`
to review a P8 group separately. Verify argument counts, named arguments,
nullable setters, inherited methods and any consumers outside the repository.
Check repeated expressions for side effects and preserve comparison strictness.
Do not remove public parameters based solely on a local call graph.
The Jev bridge enforces non-strict files through its own PHPStan extension.
The Flow driver requires the timer identifier documented by
[OpenSwoole](https://openswoole.com/docs/modules/swoole-timer-clear).
Exclude only the incorrect argument removal in that driver so that the
captured timer identifier remains used. Recheck both exceptions on upgrades.

All scans include the PHPStan deprecation report. Advisory overlaps identify files
where Rector also proposes an enforced transformation. They do not prove causation.
Analysis errors still fail. --strict explicitly rejects all findings.
Use --apply-safe alone (--apply remains a restricted alias). Review short-circuit
evaluation, exit paths and return types before committing.
On an existing installation --install prints rule file additions and removals.
For fresh CI installs compare --catalog from the old and new locks. File names
do not reveal changes to existing implementations or which rules are enabled.
Review the combined profile on both repositories whenever the tool lock changes.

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

## Doctrine schema checks

The quality matrix discovers non-archived Symfony applications with bin/console,
config/packages/doctrine.yaml and PHP files under src/Entity, including subdirectories.
Review the coverage TSV and assign a unique basename in schema/targets.tsv.
Applications with custom mapping paths require explicit discovery review.
The default ORM manager is checked. No credentials or development data are needed in CI.

Run check database only inside an isolated CI job with CI=true and
NAVI_DISPOSABLE_DB=postgres17. It creates a new database on the local PostgreSQL 17
service or uses a temporary SQLite file. Never point this job at a shared service.
The job validates mappings first, then applies the selected policy.

* postgres and sqlite replay migrations from empty and require schema convergence.
* contract checks the sorted SQL of doctrine:schema:create --dump-sql against a
  reviewed SHA-256 when migrations lack a starting schema. This detects model changes
  only. Compare old/new DDL in disposable environments and review migrations before
  changing a digest. Move to replay once a clean installation can be reproduced.

For an existing database use Navi Core's navi:maintenance --schema --all --format=json
or replace --all with a card ID or repository/path. This explicit audit uses each
installed application's own prod dotenv configuration and a read-only transaction
(PostgreSQL or SQLite). Use a read-only database account. Parent database settings
are discarded. Missing configuration, invalid mappings, connection failures and
any drift block the audit, even for historical schemas.
No schema update or migration is executed. Do not equate a green CI job with a
check of a running environment.
