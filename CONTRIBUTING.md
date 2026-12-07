# Contributing to LeanLib

## Opening a pull request

Open an independent change against `master`. If your change depends on an unmerged PR, base your branch on its branch and name the prerequisite in your PR description.

1. Describe what changes for users or plugin authors and how you verified it. Use the [test guide](tests/README.md) to choose checks for the behavior you changed.
2. When you open the PR, apply exactly one [release impact label](#releases). A documentation-only PR takes `release:none`. If you lack permission to apply labels, put the proposed label and reason in the description and ask a maintainer to apply it.
3. After opening the PR, confirm that **Check pull request impact** passes on GitHub. The check reads the labels attached to the PR. Resolve a missing or conflicting label before queueing. If the scope changes, revisit the label before putting the PR back in the queue.

Report suspected vulnerabilities through the [private reporting channel](SECURITY.md).

## Documentation

Update affected documentation in the same pull request as the change. Link to the workflow, fixture, or API where it already defines a value.

- Update the [README](README.md) when installation or user-facing behavior changes.
- Update [Plugin development](PLUGIN_DEVELOPMENT.md) when a provider contract or example changes, and [Architecture](ARCHITECTURE.md) when ownership or host integration changes.
- Update the [test guide](tests/README.md) or [release guide](RELEASING.md) when commands, prerequisites, or workflows change.

The fast suite runs on documentation and dependency PRs. It checks that [relative links in tracked Markdown point to existing files](tests/documentation-links-test.mjs) and that [documented provider API versions match the runtime constants](tests/baseline.test.php). Verify section anchors, external links, examples, and behavioral claims against their sources.

## Code

- Preserve supported routes, hooks, API versions, payloads, widget IDs, and saved layouts. Before breaking a public contract, identify who is affected and propose a migration.
- Preserve existing data, settings, and layouts on upgrade. If their format changes, migrate them automatically. In the PR, describe the transition and how you tested it with existing data. If an operator or plugin author must take action, document the steps in the affected guide and link to them from the PR.
- Check Leantime's extension points before adapting native behavior. If an adapter needs a host-specific route, form, or selector, explain the dependency and test it on the pinned host.
- Reuse existing interfaces and behavior. Add a helper or abstraction when it removes duplication or makes the code easier to understand and test.
- Keep each JavaScript and CSS file in `dist/` byte-for-byte identical to its source in `Assets/`. When adding, removing, or renaming an asset, update both manifest aliases (`name` and `/name`). Run `node tests/runtime-assets-test.mjs` to check them.
- Add focused regression coverage for behavior changes. The [test guide](tests/README.md) covers fast tests and the disposable Leantime host used for lifecycle, database, and authenticated browser tests.

Dependabot updates the [pinned smoke images](tests/smoke/compose.yaml), browser dependencies, and GitHub Actions through regular pull requests. Review changes to host requirements and extension points with the dependency bump.

Commit the source, fixtures, tests, and documentation relevant to your change. Keep credentials, databases, logs, screenshots, and traces outside the repository.

## Releases

Choose the label based on the change a user or plugin author will see.

- `release:none` for documentation, tests, CI, and refactors that preserve behavior.
- `release:patch` for compatible bug fixes, security fixes, and runtime corrections.
- `release:minor` for new user or provider capabilities.
- `release:major` for an approved breaking public contract change.

[Semantic Versioning](https://semver.org/) applies to the package version. Before `1.0.0`, `release:major` also produces a minor bump. The decision to start stable support at `1.0.0` is explicit.

The merge queue rechecks each PR's label. Merging a release-worthy PR approves publication once the [release checks](RELEASING.md) pass.
