# Changelog

Versions from **1.3.0** onward follow the unified Darkwood release line
(see [CHANGELOG-8.1.md](../../../../CHANGELOG-8.1.md) at the monorepo root).

## 8.2.0

- Distribute a reusable GitHub Actions workflow for PHP quality checks. Calling repositories can configure PHP, extensions, MySQL, Symfony LSP diagnostics and the checks to run.
- Document the Castor tooling and load the PHPUnit autoloader during PHPStan analysis of tests.
- Keep generated Symfony configuration references and schemas out of version control.
- Support Symfony 8.2 with PHP 8.5 or later. Existing workflow definitions can be used without migration.

## 8.1.6

- Update to Symfony 8.1.6
- Add `symfony lsp:check` to QA tooling

## 8.1.5

- Update to Symfony 8.1.5

## 8.1.3

- Update to Symfony 8.1.3

## 8.1.2

- Update to Symfony 8.1.2
- Upgrade QA tooling (PHP CS Fixer, Rector, PHPStan, PHPUnit)

## 8.1.1

- Update to Symfony 8.1.1
- Upgrade symfony/flex and QA tooling (PHP CS Fixer, Rector, PHPStan, PHPUnit)

## 8.1.0

- Update to Symfony 8.1.0
- Add Rector to QA tools

## 1.3.0

- Adopt unified Darkwood versioning (same tag as all `darkwood/*` packages)
- Migrate from MySQL to PostgreSQL
- Add Castor-based QA tools and Nix environment for PHP 8.5
- Update namespace from App to Navi
- Update dependencies and editor config

## Prior releases (pre-unified versioning)

## v1.0.1

- Add nix environment in PHP 8.5
- Add castor tools
- Update namespace from App to Navi
- Update dependencies
- Update editor config

## v1.0.0

- First release
