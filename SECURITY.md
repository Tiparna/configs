# Security policy

## Reporting a vulnerability

Report a vulnerability privately through [GitHub's security advisory form](https://github.com/tiparna/configs/security/advisories/new), never in a public issue. The first response comes within 7 days. Once a fix is released, the advisory credits the reporter, unless they ask to stay anonymous.

## Supported version

Only the newest 2.x release is supported, and a fix ships as its next patch or minor release. It reaches Composer consumers on `^2.0` at their next `composer update`, and consumers that pin the reusable workflows or the npm package when they move the pin to that release.

## Release workflow

Pin `reusable-release.yml` by commit SHA like every reusable workflow, and review, never automerge, a pin bump that changes its `release` or `wp-org` jobs. [The workflow reference](docs/workflows.md#release--reusable-releaseyml) describes the tag guard, the `wp-org-release` environment and each job's permissions.

## Scope

In scope is everything this repository ships: the scoping pipeline, its php-scoper configuration and recipes, the shared PHPCS and PHPStan configurations, the reusable workflows (including script injection through caller inputs and unpinned third-party actions), and the Node, `.distignore` and `.editorconfig` baselines.

Out of scope are vulnerabilities in WordPress core, third-party Composer or npm packages, and third-party GitHub Actions; report those to their maintainers.
