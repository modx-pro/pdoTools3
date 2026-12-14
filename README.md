# pdoTools — fast snippets for MODX Revolution 3

[![CI tests](https://github.com/modx-pro/pdoTools3/actions/workflows/phpunit.yml/badge.svg)](https://github.com/modx-pro/pdoTools3/actions/workflows/phpunit.yml)
[![PHP versions](https://img.shields.io/badge/php-8.2%20%7C%208.3%20%7C%208.4%20%7C%208.5-777BB4)](https://github.com/modx-pro/pdoTools3/actions/workflows/phpunit.yml)
[![Code coverage](https://img.shields.io/codecov/c/github/modx-pro/pdoTools3)](https://codecov.io/gh/modx-pro/pdoTools3)
[![Latest release](https://img.shields.io/github/v/release/modx-pro/pdoTools3)](https://github.com/modx-pro/pdoTools3/releases)
[![MODX](https://img.shields.io/badge/MODX-3.x-10243E)](https://modx.com/)
[![License: MIT](https://img.shields.io/badge/license-MIT-green)](core/components/pdotools/docs/license.txt)

pdoTools is a set of fast, everyday snippets for [MODX Revolution](https://modx.com/) 3 plus the small library that keeps them fast. Resource listings, menus, pagination, breadcrumbs, users and archives are built with xPDO and executed through PDO, templates can be written in plain chunks or in the bundled [Fenom](https://docs.modx.pro/components/pdotools/parser) template engine, and elements can live in the database or in static files. [MiniShop3](https://github.com/modx-pro/MiniShop3) is built on top of it.

**Documentation:** [docs.modx.pro/components/pdotools](https://docs.modx.pro/components/pdotools/)

## Contents

- [Why pdoTools](#why-pdotools)
- [Requirements](#requirements)
- [Installation](#installation)
- [Quick start](#quick-start)
- [Snippets](#snippets)
- [Classes and API](#classes-and-api)
- [Repository structure](#repository-structure)
- [Development and tests](#development-and-tests)
- [Contributing](#contributing)
- [License](#license)

## Why pdoTools

- **One query instead of many.** Rows, TV parameters and joined data are fetched in a single PDO query; xPDO objects are created only when needed. The more fields you select, the bigger the win over stock helpers.
- **Fenom templates that stay fast.** Simple placeholders are preprocessed so the MODX parser only handles complex tags, and Fenom syntax is compiled and cached. `pdoTools::getChunk()` and `pdoTools::runSnippet()` are faster than their `modX` counterparts.
- **Elements anywhere.** Chunk code can sit inline in the snippet call, in a database chunk, or in a static file (`@FILE`, `@INLINE`, `@TEMPLATE`, `@CODE` bindings).
- **TV parameters done right.** TV values are sorted, prepared, processed and output correctly, including searchable TV aliases and `[[+tvName]]` placeholders.
- **Drop-in replacements.** `pdoResources` is parameter-compatible with getResources, `pdoMenu` replaces Wayfinder, `pdoPage` replaces getPage (pagination stays compatible, including AJAX "load more"), `pdoCrumbs` replaces BreadCrumb and `pdoSitemap` replaces GoogleSiteMap.
- **Debuggable by default.** A timed work log (enable `showLog`) shows where a snippet spends time; snippet logs are also available as placeholders such as `pdoResourcesLog`.
- **Maintained for current stacks.** MODX 3.2 and PHP 8.2–8.5 are covered by CI (unit, integration and coverage jobs on every push).

Queries can target any tables, with joins and conditions. For MODX 2, use the separate [pdoTools for MODX 2](https://github.com/modx-pro/pdoTools) package.

## Requirements

- **MODX Revolution 3.x**
- **PHP 8.2+** (CI runs 8.2, 8.3, 8.4 and 8.5)
- Fenom 3.1+ is bundled with the package

## Installation

1. Download the transport archive `pdotools-*.transport.zip` from [GitHub Releases](https://github.com/modx-pro/pdoTools3/releases).
2. In the MODX manager, open **Extras → Installer**, upload the archive and install the package.
3. Start with the [documentation](https://docs.modx.pro/components/pdotools/) — [general properties](https://docs.modx.pro/components/pdotools/general-properties) are shared by all snippets.

## Quick start

List child resources with a chunk template:

```modx
[[!pdoResources? &parents=`0` &limit=`10`
    &tpl=`<article><h3>[[+pagetitle]]</h3><p>[[+introtext]]</p></article>`]]
```

The same listing with a Fenom template from a static file:

```modx
[[!pdoResources? &parents=`0` &limit=`10` &tpl=`@FILE article.tpl`]]
```

```html
<!-- article.tpl -->
<article>
  <h3>{$pagetitle}</h3>
  <p>{$introtext}</p>
</article>
```

Build a menu and paginate a listing (pagination markup, AJAX mode and placeholders are covered in the [pdoPage documentation](https://docs.modx.pro/components/pdotools/snippets/pdopage)):

```modx
[[!pdoMenu? &parents=`0` &outputSeparator=`` &tpl=`<a href="[[+link]]">[[+menutitle]]</a>`]]
[[!pdoPage? &parents=`0` &limit=`20` &tpl=`@FILE row.tpl`]]
```

Programmatic access from your own snippets and plugins:

```php
$pdoFetch = $modx->services->get('pdoFetch');
$pdoFetch->setConfig(['parents' => 0, 'limit' => 10, 'return' => 'data']);
$rows = $pdoFetch->run();
```

## Snippets

| Snippet | Role |
| --- | --- |
| [pdoResources](https://docs.modx.pro/components/pdotools/snippets/pdoresources) | Resource lists (parameter-compatible replacement for getResources) |
| [pdoMenu](https://docs.modx.pro/components/pdotools/snippets/pdomenu) | Menus (Wayfinder replacement) |
| [pdoPage](https://docs.modx.pro/components/pdotools/snippets/pdopage) | Pagination (getPage replacement) |
| [pdoCrumbs](https://docs.modx.pro/components/pdotools/snippets/pdocrumbs) | Breadcrumbs (BreadCrumb replacement) |
| [pdoUsers](https://docs.modx.pro/components/pdotools/snippets/pdousers) | Users, with role and group filters |
| [pdoSitemap](https://docs.modx.pro/components/pdotools/snippets/pdositemap) | Sitemap generation (GoogleSiteMap replacement) |
| [pdoNeighbors](https://docs.modx.pro/components/pdotools/snippets/pdoneighbors) | Links to neighboring resources |
| [pdoField](https://docs.modx.pro/components/pdotools/snippets/pdofield) | Any resource field (getResourceField / UltimateParent replacement) |
| [pdoTitle](https://docs.modx.pro/components/pdotools/snippets/pdotitle) | Page title helper |
| [pdoArchive](https://docs.modx.pro/components/pdotools/snippets/pdoarchive) | Archive listings by date |

More documentation: [general properties](https://docs.modx.pro/components/pdotools/general-properties), [file elements](https://docs.modx.pro/components/pdotools/file-elements), [parser](https://docs.modx.pro/components/pdotools/parser).

## Classes and API

Classes live under the `ModxPro\PdoTools\` namespace (PSR-4). The MODX service container still accepts the aliases `pdoTools` and `pdoFetch`.

| Service | Class | Role |
| --- | --- | --- |
| [pdoTools](https://docs.modx.pro/components/pdotools/classes/pdotools) | `ModxPro\PdoTools\CoreTools` | Core helpers (`getChunk`, `runSnippet`, caching, Fenom access) |
| [pdoFetch](https://docs.modx.pro/components/pdotools/classes/pdofetch) | `ModxPro\PdoTools\Fetch` | Query builder and the PDO fetch layer behind the snippets |
| [pdoParser](https://docs.modx.pro/components/pdotools/classes/pdoparser) | `ModxPro\PdoTools\Parsing\Parser` | Parser integration (Fenom and FastField tags) |

## Repository structure

```text
core/components/pdotools/
  src/          library code: CoreTools, Fetch, Parsing (Fenom), Support
  elements/     snippet files and the pdoTools plugin
  lexicon/      en / ru / de translations
  tests/        Unit and Integration test suites (+ stubs)
  docs/         changelog and license texts shipped in the package
_build/         transport package build (data, snippet properties, resolvers)
.github/        CI (PHPUnit matrix, coverage) and release workflows
```

## Development and tests

From `core/components/pdotools`:

```bash
composer install
composer test
```

Integration tests need a live MODX 3 tree (CI installs 3.2.4-pl and the transport package with `PKG_AUTO_INSTALL=true`):

```bash
export MODX_TEST_BASE=/path/to/modx/
composer test:integration
```

Coverage (pcov or xdebug): `composer test:coverage`. The HTML report lands in `coverage/html`.

## Contributing

Please follow [.github/CONTRIBUTING.md](.github/CONTRIBUTING.md): changelog entries go under `## [Unreleased]`, lexicons ship in en/ru/de, and snippet properties in `_build/properties/` must match runtime behaviour. Issues and pull requests are welcome.

## License

MIT — see [core/components/pdotools/docs/license.txt](core/components/pdotools/docs/license.txt).

- Documentation: https://docs.modx.pro/components/pdotools/
- Issues: https://github.com/modx-pro/pdoTools3/issues
- MODX 2 line: https://github.com/modx-pro/pdoTools
