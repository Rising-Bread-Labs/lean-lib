# lean-lib

LeanLib adds a plugin manager, layout editors, and shared UI hooks to Leantime. It is in alpha and is tested with Leantime 3.10.0.

## Install

1. Copy the complete plugin, including `dist/`, to `app/Plugins/LeanLib/` in your Leantime installation.
2. Install and enable **lean-lib** in Leantime's **My Apps**.
3. Open **Company Settings → Integrations** to manage plugins or open LeanLib settings.

While LeanLib is enabled, the native My Apps and Marketplace routes redirect to its manager. **Refresh metadata** updates plugin descriptions and other display fields from the installed manifests. Removing a registration leaves the plugin files on disk.

## GUI customizations and insertions

The **GUI customization** editor provides tab-aware previews and layout controls. In the To-do modal, administrators can switch among tabs, arrange supported detail fields and sidebar groups, and move generic provider widgets between compatible tabs and regions. Company Settings exposes its native Details, API Keys, and Integrations tabs; generic widgets can move between tabs and regions, while region-bound widgets stay constrained. Both editors use shared parked pools and preserve a widget's destination when it is restored. Company Settings layouts have an explicit save action.

If the Integrations manager is moved or parked, the Integrations tab links administrators to `/LeanLib/integrations`. The standalone manager keeps plugin selection and lifecycle actions on that page. Native manager links also redirect there when the embedded manager is unavailable or a user with plugin management permission lacks Company Settings access.

Projects inherit the instance layout. In **Project Settings → Integrations**, enable **Override instance To-do layout for this project** to customize one project's To-do modal. Disable the override or choose **Use instance defaults** to restore inheritance. Sidebar headers and icons are instance-wide; project overrides can move and group available sidebar items.

## Development

- [Provider APIs and examples](PLUGIN_DEVELOPMENT.md)
- [Contributing](CONTRIBUTING.md)
- [Architecture](ARCHITECTURE.md)

## License

See [LICENSE](LICENSE).
