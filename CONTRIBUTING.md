# Contributing

## Before opening a pull request

Install the dependencies on the PHP, Composer, Node and npm versions the README lists, then run the local equivalents of the CI checks:

```sh
composer packages-install
npm install
composer quality-check
npm run audit
npm run lint:scripts
npm run test:config
actionlint
zizmor --config .github/zizmor.yml .github/
```

CI also runs checks with no local command; [tests/README.md](tests/README.md) describes the test tiers.

## Reusable workflows are public API

A change [the README's contract](README.md#contract-and-versioning) reserves for a major ships as a coordinated migration: release the change and move every consumer's pin in the same window, never by automerge, because a caller passing an input the workflow no longer declares fails at startup without a failed check on the pull request that moved the pin.

Give every input a `description:` that states what it does and the values it accepts; it is the input's only documentation. [SECURITY.md](SECURITY.md#release-workflow) sets how consumers review a pin bump that changes the release workflow.

Dependabot cannot see the actionlint `version` and the `ZIZMOR_VERSION` that `reusable-workflow-checks.yml` pins, so bump them by hand to the newest release each pinned action supports. Nor does it maintain the npm `overrides` in `package.json` and `node/block-json/package.json`: each lifts a package past a parent whose range keeps out a security fix, and `NpmOverridesTest` fails naming one that is no longer needed.

## Releases

A release is a signed tag of `trunk`, with notes GitHub generates from the merged pull requests, so your pull request's title is its release note. Merge nothing to `trunk` that you would not release.

[The README's contract](README.md#contract-and-versioning) sets what a release may change. A change to a Composer callback or a shared ruleset reaches every Composer consumer on `^2.0` at its next update after the release, and a change to a Node baseline or to the package's `prettier` alias of `wp-prettier` reaches npm consumers when they move their tag.

Wait for the commit's Quality and Tests runs to pass, then sign a tag on it and push the tag:

```sh
git tag -s v<version> -m v<version>
git push origin v<version>
```

Then publish a GitHub release of the tag with the generated notes.

## Filing changes

- Keep one concern per pull request.
- State the consumer impact in the description, especially for a reusable workflow.
- Follow the code, documentation and commit conventions in [AGENTS.md](AGENTS.md).
