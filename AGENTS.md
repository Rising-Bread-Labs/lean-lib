# LeanLib repository guidance

The canonical repository is `Rising-Bread-Labs/lean-lib` on `master`. Leantime loads the plugin from `app/Plugins/LeanLib`. Its package name is `lean-lib`.

- Follow [Contributing](CONTRIBUTING.md) for compatibility, asset changes, and regression coverage.
- Use [Architecture](ARCHITECTURE.md) for lifecycle and form ownership, and [Plugin development](PLUGIN_DEVELOPMENT.md) for public provider contracts.
- Run `php -d phar.readonly=0 tests/run.php` from the checkout. Use the disposable host in the [test guide](tests/README.md) for authenticated browser, lifecycle, and database tests.
- Follow the [security policy](SECURITY.md) for private vulnerability reports.
