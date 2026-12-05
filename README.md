# lean-lib

LeanLib adds a plugin manager, layout editors, and shared UI hooks to Leantime. The supported host is the latest stable Leantime release. The authenticated browser suite uses the exact image [pinned in the smoke fixture](tests/smoke/compose.yaml).

## Install

1. Download the versioned LeanLib archive from [GitHub Releases](https://github.com/Rising-Bread-Labs/lean-lib/releases/latest). Extract the complete `LeanLib/` folder to `app/Plugins/` in your Leantime installation.
2. Install and enable **lean-lib** in Leantime's **My Apps**.
3. Open **Company Settings → Integrations**. Select **lean-lib**, then choose **Open settings**.

## Manage plugins

While LeanLib is enabled, native My Apps and Marketplace routes redirect users with plugin management permission to its manager. If Company Settings access or the embedded manager is unavailable, open `/LeanLib/integrations` directly. The Integrations tab links to that page when its manager is moved or parked.

**Refresh metadata** updates stored display fields from installed manifests. Leantime handles registration removal and may run the plugin's uninstall handler. The registration operation itself leaves the package files in place.

## Customize layouts

**GUI customization** lets administrators arrange To-do tabs, fields, sidebar groups, and provider widgets, and set layouts for the native Company Settings tabs. Park items to hide them and restore them to a compatible location. Company Settings layouts have their own save action.

Projects inherit the instance layout. In **Project Settings → Integrations**, enable **Override instance To-do layout for this project** to customize it. Uncheck the override to restore inheritance. Projects can move and group sidebar items. Sidebar headers and icons are instance-wide.

## Development

- [Provider APIs and examples](PLUGIN_DEVELOPMENT.md)
- [Contributing](CONTRIBUTING.md)
- [Architecture](ARCHITECTURE.md)
- [Tests](tests/README.md)

## License

See [LICENSE](LICENSE).
