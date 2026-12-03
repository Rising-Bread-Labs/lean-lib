# Contributing to LeanLib

## Documentation

Make documentation changes against the current behavior on the target branch. If an example describes an unreleased change, update it in the same pull request as the code. Keep installation and operating instructions in the [README](README.md), provider API examples in [Plugin development](PLUGIN_DEVELOPMENT.md), and ownership or compatibility decisions in [Architecture](ARCHITECTURE.md).

For a documentation-only pull request, check the links, commands, and examples you changed. Run the relevant test if an example depends on a particular route, permission, or rendering behavior.

## Code

1. Branch from the default branch. When your change needs an unmerged pull request, name that dependency and base your branch on it. Use [stacked pull requests](https://docs.github.com/en/pull-requests/how-tos/create-pull-requests/creating-stacked-pull-requests) for changes that need to land in order.
2. Keep each pull request focused on one behavior or tightly related set of changes. When a change depends on Leantime behavior, check the corresponding upstream release and cite the template, service, or hook in the pull request.
3. Preserve supported routes, hook names, API versions, payloads, widget IDs, and saved layouts. Propose a migration before changing a public contract.
4. If you edit CSS or JavaScript in `Assets/`, update the shipped counterpart in `dist/`. Update the asset manifest when adding, removing, or renaming an asset.
5. Add a regression test for a behavior change when existing tests would miss it. Use a deterministic test for normalization and ordering. Use the authenticated browser suite for integration with host forms, permissions, and navigation.
6. Describe the user-visible change, compatibility impact, and verification in the pull request. Resolve review findings and check CI before asking a maintainer to merge.

Use [the test guide](tests/README.md) for commands and local setup. Run lifecycle tests, database fixtures, and browser tests on a disposable Leantime instance. Commit only the source, fixtures, tests, and documentation needed to reproduce the change. Keep credentials, databases, logs, screenshots, and traces outside the repository.

Maintainers handle merges, releases, and deployment.
