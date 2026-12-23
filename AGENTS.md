# configs

Shared PHPCS, PHPStan and php-scoper configurations, Node tool baselines and reusable GitHub Actions workflows for WordPress projects. It is a standalone library: generic knobs anyone can use, no knowledge of a particular framework or plugin, and no knob without a feasible consumer need. Composer `tiparna/configs`, npm `@tiparna/configs`, PHP namespace `Tiparna\Config\`, MIT. Releases are versioned on the contract README.md's "Contract and versioning" states.

## Layout

```
configs/
├── php/
│   ├── quality-assurance/      # the shared PHPCS profiles and base, the PHPStan profile and base, opt-in path discovery
│   ├── php-scoper/             # scoper-base.inc.php and per-library recipes/<vendor>/<package>.inc.php
│   ├── composer/               # the dependency-scoping pipeline behind ScopePhpDependencies::postAutoloadDump
│   ├── phpstan/                # GlobalTagVisitor, which the PHPStan profile registers
│   └── release/                # the header check reusable-release.yml runs, and the manifest and lock of the packages it installs
├── node/                       # tsconfig, ESLint, Stylelint and Playwright baselines
│   ├── block-json/             # the manifest and lock of the ajv-cli reusable-block-json-check.yml installs, which the npm package leaves out
│   └── npm/                    # the manifest and lock of the npm the reusable workflows install a project's packages with, left out likewise
├── docs/                       # workflows.md (what each workflow runs), scripts-contract.md (scripts, files, floors) and scoping.md (the scoping contract)
├── tests/
│   ├── Unit/                   # PHPUnit tests, and node-config.mjs for the Node baselines, that run the real tools
│   ├── Support/                # traits the unit tests share
│   └── Fixtures/               # projects and captured tool output the tests use
├── phpcs.dist.xml              # self-lint for everything outside tests/
├── phpcs.tests.dist.xml        # self-lint for tests/
├── phpstan.dist.neon           # self-lint: the shared profile over php/
└── .github/workflows/          # the reusable-*.yml workflows and this repository's own CI
```

## Commands

Run the checks [CONTRIBUTING.md](CONTRIBUTING.md#before-opening-a-pull-request) lists; [tests/README.md](tests/README.md#mutation-testing) describes the opt-in mutation run.

## Conventions

1. **Naming.** Shared PHP tool configs, the PHPCS and PHPStan profiles, are named `<tool>.dist.<ext>`, so IDEs recognize the trailing extension, and the Node baselines `<tool>.config.base.<ext>`, or `tsconfig.base.json` for TypeScript.
2. **Self-lint.** This repository lints itself with the root rulesets and PHPStan config, which extend the shared profiles with its exclusions; the files under `php/quality-assurance/` are for consumers.
3. **Composer installs.** Scripts, CI and the reusable workflows install with `--ignore-platform-req=php+`: only the PHP upper bound is ignored, so extension requirements and floors stay checked.
4. **Inputs.** Reusable-workflow inputs follow [CONTRIBUTING.md's rules](CONTRIBUTING.md#reusable-workflows-are-public-api).
5. **Self-CI.** This repository's CI calls the reusable workflows through `./`.
6. **Docs.** Code is the only home of a fact it states: documents give purpose, reasons, contracts, setup outside the repository and limitations, and never restate input lists, defaults, file or class lists, per-test summaries or error messages. Each fact lives in one document: the README says what the library is, how to install it and how to set up each tool, and holds the versioning contract, `docs/workflows.md` says what each workflow runs, `docs/scripts-contract.md` holds the script and file contracts, `docs/scoping.md` the scoping contract, and `tests/README.md` the test tiers. A behavior change updates them in the same change.
7. **Floors.** The README names each floor by the file and key that hold it, never by its number, so a floor change edits only those files.

## Tests

- Write the fewest tests that catch a realistic regression; none is a valid result for wiring, configuration or copy that a behavioral test already covers. Keep a test only when a realistic code change that no other test catches would fail it, and prove that by breaking the line it protects and watching it fail.
- Cover the happy path and the one to three flows that matter: a failure that loses data or access, the bug being fixed, or an error a caller branches on. A bug fix starts with a test that fails without it.
- Drive the code through its public entry point. Assert exact values with strict equality, against literals rather than the code's own helpers, and pair a broad exception type with its message. A test never uses reflection, asserts that a symbol exists, restates a constant, matches source text or swallows a failure.
- Tests run the real tools on fixtures, as [tests/README.md](tests/README.md) describes; any double other than a recording stand-in for a workflow step's network or external commands needs the maintainer's approval.
- Near-identical tests become one test over a `#[DataProvider]` of about three to six cases with kebab-case keys, and a new case extends an existing test or file before it adds one.
- Test classes are `final` and named after what they cover, with `test_snake_case` methods. Test files carry no docblocks or regions and use `array()`.

## Style

- Class and method docblocks open with one third-person sentence naming the role, such as "Returns …", and add a second paragraph only for a non-obvious why; property and constant docblocks open with "The …". A function or method docblock ends with `@return`, `@return  void` included, unless it documents a constructor or opens with `{@inheritDoc}`. Each `@param` and `@return` gives its full type, each `@param` stays on one line, `@throws` reads "Thrown when …", members are `protected` rather than `private`, and class bodies outside `tests/` group members in `// region NAME` blocks.
- Inline comments state a non-obvious why in one capitalized sentence, and every file describes the present, never the change.
- Markdown keeps one line per paragraph, sentence-case headings and an impersonal, present-tense voice.
- Commit subjects are capitalized imperatives of 72 characters or fewer, with no `type(scope):` prefix and no trailing period. The body says what was wrong and why before what changed, and an agent-assisted commit ends with `Assisted-by: <agent>:<model-id>`, never `Co-Authored-By`.

## Limitations

- `symfony/filesystem` and `symfony/finder` stay a major behind their latest release, because `humbug/php-scoper` caps them.
- The workflows this repository's CI cannot run in full are in [tests/README.md](tests/README.md#not-covered-here), and each workflow's own limitations in [docs/workflows.md](docs/workflows.md).
