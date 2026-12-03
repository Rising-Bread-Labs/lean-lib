# LeanLib architecture

LeanLib connects Leantime's plugin lifecycle and native screens to provider-supplied content and shared layout settings. [Plugin development](PLUGIN_DEVELOPMENT.md) documents the public hooks and API payloads. The [GUI editor pattern](GUI_EDITOR_PATTERN.md) describes how to extend the layout editor.

## Ownership

| Component | Owns | Why |
| --- | --- | --- |
| Leantime | Plugin registration and lifecycle, authentication, the permission engine, and native forms and their handlers | Installation, enablement, license checks, and native saves use the host's rules and state. |
| LeanLib | Management views, manifest preflight, display metadata, shared settings markup, and layout selection and persistence | Administrators get consistent controls across providers. Native actions can still be delegated to the host. |
| Provider plugins | Contribution content, domain data, permission checks, routes, forms, and action handlers | A provider can enforce its own rules even when LeanLib renders its content in a shared screen. |

## Plugin management and recovery

Company Settings exposes the manager through Leantime template hooks. The manager preflights registration metadata and delegates lifecycle operations to Leantime's plugin service. Legacy native management paths are intercepted in plugin middleware while the Library is enabled. This also covers direct links, which a menu filter alone cannot handle. Broad redirects can obscure native workflows, so changes to the intercepted paths need compatibility review.

See [LeanLib registration](register.php) and the [Leantime 3.10.0 plugin service](https://github.com/Leantime/leantime/blob/d147c3a3ce3037c35fa9cfc4e43069e3c55ed31c/app/Domain/Plugins/Services/Plugins.php#L944).

Keep the standalone manager reachable without relying on the Company Settings layout or its tab script. It still shares Leantime startup and plugin inventory. Operators can disable a database-installed LeanLib registration through the host CLI to regain the native screens. For an installation that loads LeanLib through `LEAN_PLUGINS`, remove the configured entry using the deployment's normal configuration process.

## Contributions and metadata

Leantime filters collect provider definitions. LeanLib validates the definitions, keeps stable provider IDs, and renders the contributions in selected regions. Treat collection and rendering as separate failure boundaries. A renderer receives context and returns trusted HTML. Its handler and any forms it exposes remain provider-owned.

Installed and enabled state comes from Leantime. Use public package fields for display metadata and respect supported provider overrides on shared settings pages. Preflight checks registration metadata, and metadata refresh writes only public display fields. Keep registration credentials private.

## Layout and navigation

The server resolves saved layout data and the browser applies it to native markup. A project with no override inherits the current instance layout. Explicit empty values carry meaning where the setting supports them, such as an empty widget parking list. The editor stores stable IDs and compatible return destinations so it can place existing and newly registered widgets consistently.

The browser adapts native markup and submits the existing forms. Keep each relocated control associated with its original form and preserve parked values where that form still submits them. Prefer server-rendered links and details as the navigation contract. Async detail loading can enhance links when it preserves the active selection, the URL, browser history, and keyboard focus.
