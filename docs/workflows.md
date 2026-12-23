# Reusable workflows

This document describes the reusable workflows in `.github/workflows/reusable-*.yml`: what each one runs and the permissions a caller grants. Each workflow's inputs, with their types, defaults and descriptions, are in its `on.workflow_call.inputs` block, which each heading links to.

A caller references a workflow by the full commit SHA of a release, with its tag as a comment, because zizmor, which Workflow Checks runs, rejects any `uses:` reference that is not pinned to a commit SHA, and Dependabot moves a pin with that comment to the next release:

```yaml
jobs:
  phpunit:
    uses: tiparna/configs/.github/workflows/reusable-phpunit.yml@<sha> # v2.0.0
```

A reusable workflow cannot elevate above the caller's token, so a caller grants every permission the called jobs declare, or the call fails at startup. Each section names those permissions.

## Shared behavior

- **Node.** `reusable-scripts-styles-lint.yml`, `reusable-phpunit.yml` (when it starts wp-env), `reusable-playwright-e2e.yml` and `reusable-release.yml` install the Node version the project's `package.json` declares, in `engines.node` or in the `volta` or `devEngines.runtime` fields that `actions/setup-node` reads, and fail when it declares none. They install packages with the npm that `node/npm/package-lock.json` locks, checked out from the workflow's own commit of configs, because Node can bundle an older npm than the project's `engines.npm` allows. The declared Node must be one that npm's own `engines` admits, and npm 12's defaults apply: it refuses a Git dependency and skips a dependency's install script unless the project allows them. `reusable-supply-chain-audit.yml` and `reusable-block-json-check.yml` run no project npm code and use a fixed Node.
- **wp-env.** The PHPUnit and Playwright workflows and the release's artifact test run the project's own `@wordpress/env`, the version its `package-lock.json` pins, so the project declares it in `devDependencies`. wp-env builds the site and its CLI container from Docker Hub's `wordpress:php<version>` and `wordpress:cli-php<version>` images, so WordPress's image and WP-CLI move without a lockfile change. The workflows export `php-version` as `WP_ENV_PHP_VERSION`, which wp-env applies over the `phpVersion` of its config files; the PHPUnit and Playwright workflows export it only when the config in use and its override file pin no `phpVersion`, and the PHPUnit workflow's `wp-env-php-version` replaces that export. Plugin Check, in `reusable-plugin-check.yml` and in the release build, starts its own environment through `WordPress/plugin-check-action`, without the project's wp-env config.

## block.json schema check — [`reusable-block-json-check.yml`](../.github/workflows/reusable-block-json-check.yml)

Finds every `block.json` under the project path, skipping the `node_modules/` and `vendor/` directories at its top level, and validates each against the trunk schema from `schemas.wp.org`. It succeeds with a message when it finds none. The validator is the ajv-cli that `node/block-json/package-lock.json` locks, checked out from this workflow's own commit of configs, whose `overrides` keep its `fast-json-patch` at the release that fixes its prototype-pollution advisory.

The caller grants `contents: read`.

```yaml
jobs:
  block-json:
    permissions:
      contents: read
    uses: tiparna/configs/.github/workflows/reusable-block-json-check.yml@<sha>
```

## CodeQL — [`reusable-codeql.yml`](../.github/workflows/reusable-codeql.yml)

Runs CodeQL initialization and analysis as one matrix job per language. CodeQL has no PHP analyzer; PHPStan covers PHP. A probe of the code-scanning API first skips the analysis where GitHub Advanced Security or Code Security is off, as on a private repository without either, and runs it when the answer stays unclear after curl's retries, so a repository that lacks it fails visibly rather than passing a skipped check.

The caller grants `actions: read`, `contents: read` and `security-events: write`.

```yaml
jobs:
  codeql:
    permissions:
      actions: read
      contents: read
      security-events: write
    uses: tiparna/configs/.github/workflows/reusable-codeql.yml@<sha>
    with:
      languages: '["actions", "javascript-typescript"]'
```

## PHP lint — [`reusable-php-lint.yml`](../.github/workflows/reusable-php-lint.yml)

Runs `composer validate --strict` as its own job, alongside each named Composer script as a parallel matrix job. `composer validate --strict` fails on a lock out of date with `composer.json` and on any warning, which a dependency install only prints.

The caller grants `contents: read`. [The scripts contract](scripts-contract.md#conventional-script-lists) lists the conventional script names.

```yaml
jobs:
  lint-php:
    permissions:
      contents: read
    uses: tiparna/configs/.github/workflows/reusable-php-lint.yml@<sha>
    with:
      scripts: '["lint:php:phpcs", "lint:php:phpcs:tests", "lint:php:phpstan"]'
```

## PHP syntax check — [`reusable-php-syntax-check.yml`](../.github/workflows/reusable-php-syntax-check.yml)

Runs `php -l` over the PHP files under `paths`, once per PHP version, without installing dependencies.

`paths` narrows the check to the files that must parse on an older PHP, such as files loaded before a PHP version gate: `php-versions: '["7.4"]'` with `paths: '["uninstall.php", "vendor-prefixed/your-vendor/your-bootstrap"]'`. A built tree, such as a scoped `vendor-prefixed/` that the repository ignores, is checked through `artifact`, which the calling workflow uploads first. This workflow takes an array of PHP versions because matrixing across versions is the point of a syntax check; the other workflows run one PHP version per call, so a caller wraps them in its own matrix.

The caller grants `contents: read`.

```yaml
jobs:
  php-syntax:
    permissions:
      contents: read
    uses: tiparna/configs/.github/workflows/reusable-php-syntax-check.yml@<sha>
    with:
      php-versions: '["8.5", "8.6"]'
```

## PHPUnit — [`reusable-phpunit.yml`](../.github/workflows/reusable-phpunit.yml)

Installs Composer dependencies, optionally starts the project's wp-env, runs a Composer test script, and stops the environment under `always()`.

- Without `wp-env-php-version`, a wp-env config that pins `phpVersion`, at the top level or for one environment, or whose `.override.json` pins it, keeps its PHP: the site can run on a PHP the tooling cannot, such as a plugin's minimum PHP below PHPUnit's, while Composer and the suite run on `php-version`. Without a pin, `php-version` is exported as `WP_ENV_PHP_VERSION` and sets the site's PHP too.
- A job on a newer PHP passes both inputs, `php-version` for Composer and any suite outside wp-env and `wp-env-php-version` for the site.
- `WP_ENV_CORE` is set for the whole job, and `WP_ENV_PHP_VERSION`, when exported, for every step after the environment's start, so a Composer script that starts wp-env again gets the same WordPress and PHP. The config file and Xdebug mode do not carry over, so such a script passes its own `--config` and `--xdebug`.

The caller grants `contents: read`.

```yaml
jobs:
  phpunit:
    permissions:
      contents: read
    uses: tiparna/configs/.github/workflows/reusable-phpunit.yml@<sha>
    with:
      wp-env-config-file: .wp-env.tests.json
```

## Playwright E2E — [`reusable-playwright-e2e.yml`](../.github/workflows/reusable-playwright-e2e.yml)

Installs Composer and npm dependencies, builds assets, installs Chromium, starts the project's wp-env, runs the Playwright script, and uploads a failure report.

A wp-env config that pins `phpVersion`, or whose `.override.json` pins it, keeps its PHP, as in the PHPUnit workflow. The project declares `@playwright/test`, or the job fails naming it.

The caller grants `contents: read`.

```yaml
jobs:
  e2e:
    permissions:
      contents: read
    uses: tiparna/configs/.github/workflows/reusable-playwright-e2e.yml@<sha>
    with:
      artifact-slug: your-plugin-slug
```

## Plugin Check — [`reusable-plugin-check.yml`](../.github/workflows/reusable-plugin-check.yml)

Runs WordPress Plugin Check against a built plugin directory in a fresh wp-env, after activating the plugin on `php-version`.

Plugin Check skips `vendor-prefixed/`, so scoped dependencies are checked at their source. `exclude-checks` skips checks that cannot run on the plugin's code, such as `prefixing` and `direct_file_access`, which parse every PHP file with a parser that fails on PHP 8.4 syntax such as `protected(set)`. The job fails on any error, while warnings only annotate. The action installs the newest Plugin Check release from wp.org, not a pinned one.

The called job needs no permissions.

```yaml
jobs:
  plugin-check:
    needs: build
    uses: tiparna/configs/.github/workflows/reusable-plugin-check.yml@<sha>
    with:
      artifact: your-plugin-build
      plugin-slug: your-plugin-slug
```

## Release — [`reusable-release.yml`](../.github/workflows/reusable-release.yml)

Builds a plugin's release zip, tests it, checks that the released commit's required workflows passed, and publishes it as a GitHub release, with an opt-in deploy to wp.org.

The workflow runs five jobs:

- `build` (`contents: read`, no secrets) finds the main plugin file as WordPress does, checks the release metadata, installs Composer and npm dependencies without restoring a dependency cache, installs WP-CLI and its `i18n` and `dist-archive` commands from `php/release/composer.lock`, checked out from this workflow's own commit of configs, regenerates the POT, prunes to production dependencies, builds the zip, checks its contents, runs Plugin Check, and outputs the version and the zip's SHA-256.
- `test` (`contents: read`, no secrets) mounts the extracted zip in the project's own wp-env, activates it with `wp plugin activate`, requests the home page, and runs the project's E2E script, which [the scripts contract](scripts-contract.md#fixed-names) names, when the project defines it, after installing Chromium when `@playwright/test` is installed.
- `provenance` (`actions: read`) requires a successful push run of every file in `required-workflows` on the released commit, so a release reuses the suites proven there; tag a commit once they pass.
- `release` (`attestations: write`, `contents: write`, `id-token: write`) verifies the zip's digest, attests its build provenance in a public repository, and creates the GitHub release with the zip attached. Its notes are the version's section of `CHANGELOG.md`, which `build` extracts and checks, so a dry run checks the notes the tagged run publishes; without the file, the notes are GitHub's generated notes.
- `wp-org` (no token permissions) runs only with `wp-org: true`, after `release`, and never for a prerelease. It re-checks that the ref is a stable version tag, then deploys the same zip and the `.wordpress-org` assets to wp.org SVN from the `wp-org-release` environment, the only job that holds the SVN credentials.

The `release` and `wp-org` jobs install no Composer or npm dependencies, run no tests and check nothing out; the deploy action installs Subversion when the runner lacks it. [SECURITY.md](../SECURITY.md#release-workflow) sets how a consumer reviews a pin bump that changes these jobs.

`publish: false` skips `release` and `wp-org` and runs `build` and `test` on any branch or version tag, which exercises the release path without a tag. A dry run started with `workflow_dispatch`, such as one on trunk after CI passes, also runs `provenance`; a dry run on a pull request or a push skips it, because a pull request's merge commit has no push runs and a push would race the runs it looks up. Releases of one plugin run one at a time, while each ref's dry runs queue apart from them, because a concurrency group holds one pending run and cancels an older one, so a dry run in the releases' group would cancel a pending release. A tag pushed while an older one's release is still pending cancels that release, which is then re-run from its tag's run.

The `build` job fails when:

- the tag is not `v<major>.<minor>.<patch>`, or a prerelease that adds `-dev`, `-alpha`, `-beta` or `-rc` and an optional `.<number>`, such as `v1.3.0-beta.1` (no leading zeros), or `publish` is on without a tag;
- a project file breaks a requirement [the scripts contract](scripts-contract.md#release) lists;
- `publish` is on and the version's `CHANGELOG.md` heading holds the word `unreleased` in any case, such as changelogger's `## 2.0.0 - unreleased`, while a dry run passes on it;
- `vendor-prefixed/` carries strings in the plugin's text domain but the regenerated POT has none of them;
- the archive misses the main plugin file, `readme.txt` for a wp.org release, or, when `composer.json` declares `extra.scoping-prefix`, any PHP file under `vendor-prefixed/`, `scoper-autoload.php` included, while a scoped package's metadata, such as its `composer.json`, may stay out;
- the archive holds a development or secret file, such as a `phpcs*.xml*` ruleset, a `phpstan*.neon*` profile, `AGENTS.md`, a `changelog/` fragment, `composer.json`, `.env` or a `.key` file, with only a `.pem` certificate allowed under a `vendor/` or `vendor-prefixed/` directory.

A strict `>` lower bound in a package's PHP constraint is read as inclusive. The version is taken from the tag and verified against the files, never stamped in.

A prerelease tag publishes a GitHub prerelease, which GitHub's latest release skips, so only sites on a prerelease update channel are offered it. It never deploys to wp.org, which offers sites only the `Stable tag:` of `readme.txt`, so that header keeps naming the last stable release, and Plugin Check ignores its `stable_tag_mismatch` for a prerelease version.

The artifact test remaps exactly the `wp-content/plugins/<plugin-slug>` key of the config's `mappings` at the built zip and pins the latest stable WordPress core, at the root and in the development and tests environments, through the config's override file, merged into any override the project keeps, so co-mounted plugins, the port and lifecycle scripts survive. It requests the site at the URL wp-env reports, which takes wp-env 11 or newer.

`plugin-check` runs the GitHub profile, which skips `plugin_updater` and `plugin_readme` as `reusable-plugin-check.yml` does, unless `wp-org` is on, and `exclude-checks` skips further checks as that workflow's input does; a malformed list fails the build before anything installs.

The `wp-org` job reads `SVN_USERNAME` and `SVN_PASSWORD` in the calling repository's `wp-org-release` environment, and a called workflow sees only the secrets its caller passes, so a caller with `wp-org: true` passes both by name under the job's `secrets:`, as `SVN_USERNAME: ${{ secrets.SVN_USERNAME }}`. Create that environment, store the two secrets there and only there, and protect it: limit its deployments to `v*` tags and require a reviewer, because a workflow on any ref that names an unprotected environment reads its secrets, and the workflow cannot check the rules. A preflight step fails the deploy with instructions when the secrets are missing.

A private or internal repository's release carries no attestation, because GitHub offers attestations there only on Enterprise Cloud. `gh attestation verify <zip> --repo <owner>/<repository>` checks a public release's zip against its attestation.

The caller grants `actions: read`, `attestations: write`, `contents: write` and `id-token: write`. [The scripts contract](scripts-contract.md#release) lists the files and scripts the workflow expects.

```yaml
name: Release
on:
  push:
    tags: ['v*']
  workflow_dispatch:

concurrency:
  group: ${{ github.workflow }}-${{ github.ref }}
  cancel-in-progress: false

jobs:
  release:
    permissions:
      actions: read
      attestations: write
      contents: write
      id-token: write
    uses: tiparna/configs/.github/workflows/reusable-release.yml@<sha>
    with:
      plugin-slug: your-plugin-slug
      # A dispatch on a branch rehearses the release without publishing it.
      publish: ${{ github.ref_type == 'tag' }}
```

## Scripts and styles lint — [`reusable-scripts-styles-lint.yml`](../.github/workflows/reusable-scripts-styles-lint.yml)

Runs each named npm script as a parallel matrix job, after `npm ci` on the Node version `package.json` declares.

The caller grants `contents: read`.

```yaml
jobs:
  lint-scripts-styles:
    permissions:
      contents: read
    uses: tiparna/configs/.github/workflows/reusable-scripts-styles-lint.yml@<sha>
    with:
      scripts: '["lint:scripts", "lint:styles"]'
```

## Supply-chain audit — [`reusable-supply-chain-audit.yml`](../.github/workflows/reusable-supply-chain-audit.yml)

Audits the committed `composer.lock` and `package-lock.json` in two parallel jobs without installing anything, so the audit never runs the code it vets.

A package still in the cooldown period of Composer's `policy.cooldown`, when that policy fails the audit, counts as a finding.

The caller grants `contents: read`.

```yaml
jobs:
  supply-chain:
    permissions:
      contents: read
    uses: tiparna/configs/.github/workflows/reusable-supply-chain-audit.yml@<sha>
```

## Workflow checks — [`reusable-workflow-checks.yml`](../.github/workflows/reusable-workflow-checks.yml)

Runs a pinned actionlint over the workflow files in `.github/workflows/` and zizmor over the repository, whose every workflow, at any depth, it audits. With GitHub Advanced Security, zizmor uploads SARIF to the Security tab and a finding-count gate fails the job; without it, zizmor runs in native mode and fails the job itself. Both modes fail on any finding.

The caller grants `actions: read`, `contents: read` and `security-events: write`.

```yaml
jobs:
  workflow-checks:
    permissions:
      actions: read
      contents: read
      security-events: write
    uses: tiparna/configs/.github/workflows/reusable-workflow-checks.yml@<sha>
```
