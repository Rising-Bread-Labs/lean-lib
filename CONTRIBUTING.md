# Contributing to LeanLib

## Documentation

Check examples against the code and verify links. Keep installation in the [README](README.md), provider contracts in [Plugin development](PLUGIN_DEVELOPMENT.md), and ownership decisions in [Architecture](ARCHITECTURE.md).

## Code

- Preserve supported routes, hooks, API versions, payloads, widget IDs, and saved layouts. Propose a migration before changing a public contract.
- Keep `Assets/` and `dist/` in sync. Update the asset manifest when adding, removing, or renaming assets.
- Add focused regression coverage for behavior changes. Run the [tests](tests/README.md) on a disposable Leantime instance when they use plugin lifecycle actions, database fixtures, or a browser.
- When a change depends on an unmerged pull request, base its branch on that prerequisite and name the dependency.

Commit source, fixtures, tests, and relevant documentation. Keep credentials, databases, logs, screenshots, and traces outside the repository.
