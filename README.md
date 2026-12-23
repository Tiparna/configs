# configs

Shared tooling that lets WordPress projects be checked, scoped and released the same way.

## Requirements

- PHP at the floor `composer.json`'s `require.php` names, and Composer 2.
- For the Node baselines only, the Node and npm versions `package.json`'s `engines` names, and the tools its `peerDependencies` list.

The shared PHPCS profiles check code against the PHP and WordPress floors that `php/quality-assurance/phpcs.base.dist.xml` sets in `testVersion` and `minimum_wp_version`, and the PHPStan profile against the WordPress floor that `php/quality-assurance/phpstan.dist.neon` sets in `WPCompat.requiresAtLeast`; a project with lower floors lowers them as [the scripts contract](docs/scripts-contract.md#lowering-the-floors) shows for PHPCS and [its PHPStan section](docs/scripts-contract.md#phpstan) for PHPStan.

## Installation

Require the package from Packagist as a development dependency:

```json
{
	"require-dev": {
		"tiparna/configs": "^2.0"
	}
}
```

The root `composer.json` also declares `minimum-stability: dev` with `prefer-stable: true`, because this package requires the development branch of `roave/security-advisories`, which fails a development install on any known advisory in the dependency graph, and an alpha release of `phpcompatibility/phpcompatibility-wp`. Composer honors stability flags only in the root package. The root package also allows the two Composer plugins that register the PHPCS standards and the PHPStan extensions; a non-interactive install fails without them:

```json
{
	"minimum-stability": "dev",
	"prefer-stable": true,
	"config": {
		"allow-plugins": {
			"dealerdirect/phpcodesniffer-composer-installer": true,
			"phpstan/extension-installer": true
		}
	}
}
```

The Node baselines resolve through `node_modules`, so a project that uses them also installs the package with npm, as a Git dependency pinned to a release tag:

```json
{
	"devDependencies": {
		"@tiparna/configs": "git+https://github.com/tiparna/configs.git#v2.0.0"
	}
}
```

npm installs a Git dependency only where the project allows it, so the project also commits an `.npmrc` that holds `allow-git=root`.

## PHPCS

Two profiles share `php/quality-assurance/phpcs.base.dist.xml`, which runs the full `WordPress` standard and PHPCompatibilityWP:

| Profile | File | Lints |
| --- | --- | --- |
| Production | `php/quality-assurance/phpcs.dist.xml` | Everything except `tests/` |
| Tests | `php/quality-assurance/phpcs.tests.dist.xml` | `tests/`, without the docblock sniffs and with relaxations for test code |

The production profile also requires `@return` on every named function and method docblock, `@return void` included, which WordPress-Docs leaves optional; constructors, destructors and docblocks that open with `{@inheritDoc}` need none.

Both profiles skip the paths `php/quality-assurance/phpcs.base.dist.xml` excludes. The patterns match case-sensitively, so a `src/Vendor/` source directory is still linted. An `index.php` is linted like any other file, except that its file comment may be a `//` line, so a silence-is-golden placeholder stays clean.

Create a `phpcs.dist.xml` that extends the production profile and names the project's text domain and prefixes:

```xml
<?xml version="1.0"?>
<ruleset name="Project">
	<rule ref="./vendor/tiparna/configs/php/quality-assurance/phpcs.dist.xml"/>

	<rule ref="WordPress.WP.I18n">
		<properties>
			<property name="text_domain" type="array">
				<element value="your-text-domain"/>
			</property>
		</properties>
	</rule>

	<rule ref="WordPress.NamingConventions.PrefixAllGlobals">
		<properties>
			<property name="prefixes" type="array">
				<element value="yourprefix_"/>
				<element value="YourVendor\YourPlugin"/>
			</property>
		</properties>
	</rule>
</ruleset>
```

Create a `phpcs.tests.dist.xml` beside it that extends the tests profile, `php/quality-assurance/phpcs.tests.dist.xml`, the same way. [The scripts contract](docs/scripts-contract.md#phpcs) gives the two lint scripts and the two ways to lower the PHP and WordPress floors the profiles set.

## PHPStan

`php/quality-assurance/phpstan.dist.neon` is the shared profile:

| File | Holds |
| --- | --- |
| `phpstan.base.dist.neon` | The rules that need no WordPress |
| `phpstan.dist.neon` | The base, plus the minimum WordPress version that `johnbillion/wp-compat` checks calls against and the types of documented globals |
| `phpstan.dist.neon.php` | Opt-in discovery of a plugin's conventional paths |

A `global` statement takes the types that the `@global` tags of its function's or method's docblock declare, as WordPress's documentation standard writes them, such as `@global \wpdb $wpdb The database connection.`; a global no tag declares stays `mixed`, and a statement with its own docblock keeps it. Code under a nested `vendor/` or `vendor-prefixed/` directory is scanned but not analyzed, so the code that uses it still resolves. This package requires `php-stubs/wordpress-stubs`; a project that scans or declares `php-stubs/woocommerce-stubs`, such as a WooCommerce extension, requires that itself.

Create a `phpstan.dist.neon`:

```neon
includes:
	- vendor/tiparna/configs/php/quality-assurance/phpstan.dist.neon

parameters:
	paths:
		- your-plugin.php
		- src
```

To add a plugin's conventional paths without listing them, include `phpstan.dist.neon.php` as well. It adds the plugin's conventional root files and source directories that exist in the directory PHPStan runs from, and scans its `vendor-prefixed/`; the entry file still goes under `paths`.

To analyze code with no WordPress loaded, include `phpstan.base.dist.neon` alone and list `szepeviktor/phpstan-wordpress`, `johnbillion/wp-compat` and `swissspidy/phpstan-no-private` under `extra.phpstan/extension-installer.ignore` in the root `composer.json`, so a WordPress function is an unknown symbol. A WordPress config in the same repository then includes those extensions itself, because PHPStan rejects the minimum WordPress version when wp-compat is not loaded:

```neon
includes:
	- vendor/szepeviktor/phpstan-wordpress/extension.neon
	- vendor/johnbillion/wp-compat/extension.neon
	- vendor/swissspidy/phpstan-no-private/rules.neon
	- vendor/tiparna/configs/php/quality-assurance/phpstan.dist.neon
```

## Dependency scoping

`php/php-scoper/scoper-base.inc.php` and `php/composer/ScopePhpDependencies.php` prefix the packages a WordPress plugin bundles with the plugin's own namespace, so plugins that bundle different versions of the same library run side by side.

Require php-scoper in the plugin itself, because Composer does not install this package's development requirements. This package conflicts with any php-scoper outside 0.18, whose behavior the pipeline relies on:

```json
{
	"require-dev": {
		"humbug/php-scoper": "^0.18"
	}
}
```

Declare the scoping prefix, load the generated autoloader, and scope after every development install:

```json
{
	"autoload": {
		"files": [
			"vendor-prefixed/scoper-autoload.php"
		]
	},
	"scripts": {
		"post-autoload-dump": [
			"Tiparna\\Config\\Composer\\ScopePhpDependencies::postAutoloadDump"
		]
	},
	"extra": {
		"scoping-prefix": "YourVendor\\YourPlugin\\Scoped"
	}
}
```

Create `scoper.inc.php` at the project root and name the packages to scope:

```php
<?php declare( strict_types=1 );

return ( require __DIR__ . '/vendor/tiparna/configs/php/php-scoper/scoper-base.inc.php' )( __DIR__, 'dompdf/dompdf', 'php-di/php-di' );
```

`postAutoloadDump` scopes only in development mode, so a production install keeps the scoped output it ships; `composer dump-autoload` scopes again by hand.

[The scoping contract](docs/scoping.md) gives the packages a run scopes, what it prefixes, leaves global and rejects, and how a project declares host stubs, text domains, its own php-scoper settings, and the per-package recipes the run applies.

## Node baselines

`node/` holds one baseline per tool, which a project extends and overrides. The package declares the tools behind them as peer dependencies, floored at versions it has been tested against. `typescript` stays below 7, because typescript-eslint, which the ESLint base loads, refuses TypeScript 7.

The package depends on `prettier` as an alias of `wp-prettier`, so a consumer's `wp-scripts format` runs WordPress's fork of Prettier.

| Baseline | Holds |
| --- | --- |
| `node/tsconfig.base.json` | TypeScript settings for code that wp-scripts bundles and `tsc` only type-checks |
| `node/eslint.config.base.mjs` | `@wordpress/eslint-plugin`'s recommended flat config, with its test presets scoped to test files |
| `node/stylelint.config.base.js` | WordPress's SCSS and formatting rules |
| `node/playwright.config.base.js` | A factory over the `@wordpress/scripts` Playwright config, taking the project's wp-env `port` |

TypeScript extends the base by path:

```json
{
	"extends": "@tiparna/configs/node/tsconfig.base.json",
	"include": ["client/**/*"]
}
```

The tsconfig takes effect only through the project's `tsc` script, because wp-scripts builds TypeScript without type-checking it.

ESLint spreads the base:

```js
import baseConfig from '@tiparna/configs/node/eslint.config.base.mjs';

export default [ ...baseConfig ];
```

Stylelint spreads the base, because Stylelint ignores the `ignoreFiles` of a config loaded through `extends`:

```js
const baseConfig = require( '@tiparna/configs/node/stylelint.config.base.js' );

module.exports = { ...baseConfig };
```

Playwright calls the factory with the port the wp-env config serves on (8888 when it sets none) and spreads nested keys individually, or the top-level spread drops the WordPress defaults:

```js
const { defineConfig } = require( '@playwright/test' );
const baseConfig = require( '@tiparna/configs/node/playwright.config.base.js' )( { port: 8888 } );

module.exports = defineConfig( { ...baseConfig, use: { ...baseConfig.use } } );
```

[The scripts contract](docs/scripts-contract.md#fixed-names) gives the script the factory's web server runs.

## Reusable workflows

`.github/workflows/reusable-*.yml` holds reusable workflows a project's job calls with `uses:`:

| Workflow | Runs |
| --- | --- |
| `reusable-block-json-check.yml` | Validates every `block.json` against the WordPress schema |
| `reusable-codeql.yml` | CodeQL analysis per language |
| `reusable-php-lint.yml` | `composer validate --strict` and the named Composer scripts, each a parallel job |
| `reusable-php-syntax-check.yml` | `php -l` across PHP versions over chosen paths |
| `reusable-phpunit.yml` | A Composer test script, optionally inside the project's wp-env |
| `reusable-playwright-e2e.yml` | The Playwright suite against the project's wp-env |
| `reusable-plugin-check.yml` | WordPress Plugin Check against a built plugin directory |
| `reusable-release.yml` | Builds, tests and publishes a plugin release on GitHub, with an opt-in wp.org deploy |
| `reusable-scripts-styles-lint.yml` | The named npm scripts, each a parallel job |
| `reusable-supply-chain-audit.yml` | `composer audit` and `npm audit` of the committed lockfiles |
| `reusable-workflow-checks.yml` | actionlint and zizmor over the workflows |

[The workflow reference](docs/workflows.md) says what each workflow runs and which permissions a caller grants, with an example call. [The scripts contract](docs/scripts-contract.md) names the scripts and files the workflows expect.

## Distribution and editor files

`.distignore` is the baseline of `wp dist-archive` exclusions: copy it to the project root and extend it with project-specific source paths.

`.editorconfig` is WordPress core's with three changes: a tab is four columns wide, as PHPCS and Prettier measure it, every YAML extension indents with two spaces, and `*.txt` files keep LF line endings. Every other file, JSON and NEON included, indents with tabs, and Markdown keeps its trailing whitespace.

## Contract and versioning

Releases follow Semantic Versioning on this contract, which stays stable through 2.x, so a change to it ships as the next major:

- each reusable workflow's path, its input names, types, required flags and visible defaults, and its secrets;
- the script names `reusable-release.yml` runs, as [the scripts contract's "Fixed names"](docs/scripts-contract.md#fixed-names) lists them;
- the files a project references by path: the PHPCS rulesets, the PHPStan configs and `php/php-scoper/scoper-base.inc.php`;
- the `ScopePhpDependencies::postAutoloadDump` callback and the `extra` keys it reads;
- the npm package's `exports`.

A minor release may add new or stricter lint and analysis rules, raise a floor, such as PHPCompatibility's `testVersion`, the minimum WordPress version or Node's `engines`, take a tool's new major, move a default that follows the newest PHP or WordPress release, and add an optional input whose default keeps the current behavior. Symbols tagged `@internal` and the test fixtures are not contract.

A new rule or floor can therefore fail a project's lint on the pull request that takes the release, until the project fixes its code or turns the rule off locally. Move the Composer lock, the npm tag and the workflow pins together, as one pull request, so the tools a project runs locally match the workflows it runs in CI.

## Development

[CONTRIBUTING.md](CONTRIBUTING.md) gives the setup and the checks to run before a pull request, and [the tests guide](tests/README.md) describes the test tiers, the opt-in mutation run and the fixtures.
