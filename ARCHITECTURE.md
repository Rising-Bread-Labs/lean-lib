# Architecture

## Plugin management

LeanLib builds the list and detail views in Company Settings. Its controllers preflight package metadata and call Leantime's plugin service for installation, enablement, disablement, and removal. Leantime owns the registration record and runs the lifecycle hooks. [LeanLib controller](Controllers/Settings.php) · [Leantime plugin service](https://github.com/Leantime/leantime/blob/d147c3a3ce3037c35fa9cfc4e43069e3c55ed31c/app/Domain/Plugins/Services/Plugins.php#L944)

The menu filter removes the native Apps link. Request middleware also redirects bookmarked native management routes. The standalone manager at `/LeanLib/integrations` is available while LeanLib is loaded. Disabling the database registration through Leantime's CLI restores native navigation. If `LEAN_PLUGINS` loads LeanLib, that deployment configuration also controls whether it loads. [Registration](register.php) · [Redirect middleware](Services/PluginManagementRedirect.php) · [Routes](routes.php)

## Provider boundaries

Providers register content and editors through Leantime filters. LeanLib supplies the shared presentation and placement. Providers authorize and persist their own operations, including form submissions from content embedded in a LeanLib screen. [Provider APIs](PLUGIN_DEVELOPMENT.md)

## Layouts

The registries resolve instance defaults and project overrides on the server. Stable widget IDs connect those layouts to native markup. The browser moves existing controls, so form ownership and native submission behavior are part of the integration. [Company Settings adapter](Assets/js/company-settings.js) · [To-do adapter](Assets/js/todo-layout.js) · [Project layout controller](Controllers/ProjectIntegrations.php)
