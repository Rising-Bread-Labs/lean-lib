# Contributing to LeanLib

## Documentation

Check examples against the code and verify links. Keep installation in the [README](README.md), provider contracts in [Plugin development](PLUGIN_DEVELOPMENT.md), and ownership decisions in [Architecture](ARCHITECTURE.md).

## Code

- Preserve supported routes, hooks, API versions, payloads, widget IDs, and saved layouts. Propose a migration before changing a public contract.
- Check Leantime's extension points before adapting native behavior. If an adapter needs a host-specific route, form, or selector, explain the dependency and test it on the pinned host.
- Reuse existing interfaces and behavior. Add a helper or abstraction when it removes duplication or makes the code easier to understand and test.
- Keep `Assets/` and `dist/` in sync. Update the asset manifest when adding, removing, or renaming assets.
- Add focused regression coverage for behavior changes. The [test guide](tests/README.md) covers fast tests and the disposable Leantime host used for lifecycle, database, and authenticated browser tests.
- When a change depends on an unmerged pull request, base its branch on that prerequisite and name the dependency.

Commit source, fixtures, tests, and relevant documentation. Keep credentials, databases, logs, screenshots, and traces outside the repository.

## Releases

Use [Semantic Versioning](https://semver.org/) for the package version.

- **Patch** for compatible bug fixes, security fixes, and runtime corrections.
- **Minor** for new user or provider capabilities. Before `1.0.0`, an approved breaking change also uses a minor bump and needs a migration path and a release note.
- **Major** for breaking public contracts after `1.0.0`. Release `1.0.0` when the public contracts are ready for stable support.
- Documentation, test, and CI changes can go into the next product release.

Maintainers use the [release guide](RELEASING.md) to prepare a version, verify the release archive, and publish it.
