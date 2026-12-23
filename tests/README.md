# Tests

The tests prove that the shared configs, the scoping pipeline and the reusable workflows behave as documented, by running the real tools on fixtures, with only a workflow step's network and external commands replaced.

## Tiers

- **Unit** (`tests/Unit/`, `composer test`). PHPUnit tests that run PHPCS, PHPStan, php-scoper and workflow step scripts on fixtures. A workflow-step test finds its step by job and `name` and runs the step's script with `bash -e`, as GitHub Actions does for a step that names no shell, so renaming a tested step breaks its test; the network and external commands the step calls are recording stand-ins the test writes, on `PATH` or in the project's `node_modules/.bin/`, and the suite's only doubles. The steps run with the `bash` on `PATH`, which must be 4.4 or newer, and some call `jq`, as on GitHub's Ubuntu runners.
- **Node** (`tests/Unit/node-config.mjs`, `npm run test:config`). `node:test` tests that load each Node baseline in the tool it configures.
- **CI smokes** (`.github/workflows/quality.yml`). Checks that run a shared config as a consumer would:
  - the PHP 7.4 syntax check runs on `php/release/` and `Fixtures/build-fixture/`, and Plugin Check on the latter;
  - the block.json check runs on `Fixtures/block-json/`;
  - the supply-chain audit runs on this repository's own lockfiles, except the one of `node/npm/`.

Inline test data is preferred for small, scenario-specific inputs; a fixture directory holds data that is multi-line, real tool output, or shared by several tests.

## Mutation testing

Mutation testing is opt-in, with no gate or floor: `composer test:unit:mutation` runs Infection, which needs a coverage driver such as pcov. `php/phpstan/` stays out, because only a PHPStan subprocess runs its visitor, which `PhpstanConfigTest` pins. Each branch triages the mutants its run leaves escaped: a real gap gets a test row, and a harmless mutant stays escaped and unlisted.

## Not covered here

`reusable-playwright-e2e.yml` and `reusable-release.yml` need a plugin to act on, so CI checks them only statically, and the unit tests run single steps of each; a full run of either happens first in a consumer's CI. `reusable-phpunit.yml`'s wp-env branch runs in no job here either: every consumer's Integration lane runs it, and a pull request that moves a consumer's pin catches a break.
