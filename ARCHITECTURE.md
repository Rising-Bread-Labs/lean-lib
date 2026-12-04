# Architecture

## Plugin management

LeanLib builds the list and detail views for Company Settings and the standalone manager. It checks package metadata before install and enable actions. Install, enable, disable, and remove delegate to Leantime's plugin service, which owns registration and lifecycle hooks. After a successful action, LeanLib asks Leantime to clear caches again so entries rebuilt during the database write are discarded. [LeanLib controller](Controllers/Settings.php) · [Leantime plugin service](https://github.com/Leantime/leantime/blob/e4763f16c36139bccdf03fc4e5b21edcd2774ac3/app/Domain/Plugins/Services/Plugins.php#L1968)

The menu filter removes the native Apps link. Request middleware redirects native management routes for users with plugin management permission. While LeanLib is loaded, `/LeanLib/integrations` provides a standalone manager if the embedded manager is unavailable. To restore native navigation for a database-managed install, run `php bin/leantime plugin:disable lean-lib` from the Leantime installation directory. If the deployment loads LeanLib through `LEAN_PLUGINS`, remove its entry from that configuration. [Registration](register.php) · [Redirect middleware](Services/PluginManagementRedirect.php) · [Routes](routes.php)

## Provider boundaries

Providers register content and editors through Leantime filters. LeanLib supplies the shared presentation and placement. Providers authorize and persist their own operations, including form submissions from content embedded in a LeanLib screen. [Provider APIs](PLUGIN_DEVELOPMENT.md)

## Layouts

The registries resolve instance defaults and project overrides on the server. Stable widget IDs connect those layouts to native markup. The browser moves existing controls, so form ownership and native submission behavior are part of the integration. [Company Settings adapter](Assets/js/company-settings.js) · [To-do adapter](Assets/js/todo-layout.js) · [Project layout controller](Controllers/ProjectIntegrations.php)
