# LeanLib repository guidance

The canonical repository is `Rising-Bread-Labs/lean-lib` on `master`. Leantime loads the plugin from `app/Plugins/LeanLib`. Its package name is `lean-lib`.

- Follow [Contributing](CONTRIBUTING.md) for compatibility, asset changes, and regression coverage.
- When you submit an issue or PR, apply the `AI-assisted` label. If you cannot apply labels, check **AI assistance was used** in the form or include `- [x] AI assistance was used` in the description. On a PR, also apply or request the appropriate release-impact label.
- Use [Architecture](ARCHITECTURE.md) for lifecycle and form ownership, and [Plugin development](PLUGIN_DEVELOPMENT.md) for public provider contracts.
- Run `php -d phar.readonly=0 tests/run.php` from the checkout. Use the disposable host in the [test guide](tests/README.md) for authenticated browser, lifecycle, and database tests.
- Follow the [security policy](SECURITY.md) for private vulnerability reports.
- Follow [Contributing](CONTRIBUTING.md) for commit and delivery requirements. Before handing off repository changes, inspect `git status` and state clearly which changes are local, committed, pushed, and included in a pull request. Do not imply that work is available remotely unless the push or pull request was verified; if delivery is blocked, report the exact stopping point.

## Documentation

- When changing behavior, public contracts, setup, or development workflows, check the relevant documentation and update it in the same change when it becomes inaccurate or incomplete. Follow [Contributing](CONTRIBUTING.md) for documentation expectations.
- When asked to assess documentation, compare its claims with the implementation, tests, CI, and other relevant docs. Report specific findings with links or paths and supporting evidence; distinguish confirmed errors from unclear or unverified claims.
- Treat repository documentation as guidance that can become stale. If a user request, implementation, CI, or two docs conflict, identify the conflicting sources and explain the practical consequence. Follow a clear higher-priority user instruction and flag the stale guidance; ask for clarification when the intended behavior is genuinely ambiguous or the conflict blocks the work. Do not silently choose a conflicting interpretation.
