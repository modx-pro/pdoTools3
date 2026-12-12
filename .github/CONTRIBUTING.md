# Contributing to pdoTools

## Requirements

pdoTools 3.x targets **MODX Revolution 3** and **PHP 8.1+**. For MODX 2 use the
2.x branch. Documentation: https://docs.modx.pro/components/pdotools/

## Tests

Run the local equivalent of GitHub Actions (`.github/workflows/phpunit.yml`:
PHP lint + Unit + Integration on PHP 8.1–8.4) before opening a pull request:

```bash
cd core/components/pdotools
composer install
composer test               # Unit: stub MODX, no database needed
MODX_TEST_BASE=/path/to/modx/ composer test:integration   # live MODX 3 + MySQL tree
composer test:coverage      # Unit with coverage report (pcov or xdebug)
```

Integration tests need a live MODX 3 tree with the package installed
(`PKG_AUTO_INSTALL=true` in `_build/build.config.php` for transport builds,
exactly like CI does).

## Pull requests

- Branch from `master` with a prefixed name: `fix/<short-topic>` or
  `feat/<short-topic>`.
- Fill in the pull request template and link the issue (`Closes #…`).
- For user-visible changes, add an entry under `## [Unreleased]` in
  `core/components/pdotools/docs/changelog.txt`.
- Lexicon changes go to all shipped languages (en, ru, de, fr, it).
- Snippet parameter changes must keep `_build/properties/properties.<snippet>.php`
  in sync with the runtime defaults.

## Issues

Use the issue templates: exact snippet call with parameters, versions
(pdoTools / MODX / PHP), expected vs actual behaviour, and relevant lines
from `core/cache/logs/error.log`.
