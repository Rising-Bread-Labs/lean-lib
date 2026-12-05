# Contributing to LeanLib

## Documentation

Update affected documentation in the same pull request as the change. Link to the workflow, fixture, or API where it already defines a value.

- Update the [README](README.md) when installation or user-facing behavior changes.
- Update [Plugin development](PLUGIN_DEVELOPMENT.md) when a provider contract or example changes, and [Architecture](ARCHITECTURE.md) when ownership or host integration changes.
- Update the [test guide](tests/README.md) or [release guide](RELEASING.md) when commands, prerequisites, or workflows change.

Dependabot updates the [pinned smoke images](tests/smoke/compose.yaml), browser dependencies, and GitHub Actions through regular pull requests. Review changes to host requirements and extension points with the dependency bump. The fast suite runs on documentation and dependency PRs and checks local links and documented API versions. Review examples, behavioral claims, and external links against their sources.

## Code

- Preserve supported routes, hooks, API versions, payloads, widget IDs, and saved layouts. Propose a migration before changing a public contract.
- Check Leantime's extension points before adapting native behavior. If an adapter needs a host-specific route, form, or selector, explain the dependency and test it on the pinned host.
- Reuse existing interfaces and behavior. Add a helper or abstraction when it removes duplication or makes the code easier to understand and test.
- Keep `Assets/` and `dist/` in sync. Update the asset manifest when adding, removing, or renaming assets.
- Add focused regression coverage for behavior changes. The [test guide](tests/README.md) covers fast tests and the disposable Leantime host used for lifecycle, database, and authenticated browser tests.
- When a change depends on an unmerged pull request, base its branch on that prerequisite and name the dependency.

Commit source, fixtures, tests, and relevant documentation. Keep credentials, databases, logs, screenshots, and traces outside the repository.

## Releases

Give each PR one release impact label based on the change a user or provider will see. If the PR changes enough to affect that impact, update the label before putting it back in the queue. If you cannot apply labels, state the impact in the PR description so a maintainer can label it before merging.

- `release:none` for documentation, tests, CI, and refactors that preserve behavior.
- `release:patch` for compatible bug fixes, security fixes, and runtime corrections.
- `release:minor` for new user or provider capabilities.
- `release:major` for an approved breaking public contract change. Follow the migration and release-note requirements for that change.

[Semantic Versioning](https://semver.org/) applies to the package version. Before `1.0.0`, `release:major` also produces a minor bump. The decision to start stable support at `1.0.0` is explicit.

The merge queue checks the labels on the PRs it combines. Review the label with the code. It describes the kind of change, so it still applies after a routine branch update. Merging a release-worthy PR approves publication once the [release checks](RELEASING.md) pass.
