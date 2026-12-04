# lean-lib contribution API

Register contributions during plugin boot. LeanLib supplies shared rendering and placement while enabled. Providers own their routes, data, authorization, validation, and writes. Keep network and database work in render or action handlers so collection filters stay inexpensive.

Manager, GUI surface, Company Settings widget, Connected accounts, and Project Settings panel filters run in Leantime priority order. With Leantime's filter registry available, LeanLib logs a listener that throws or returns a non-array value and passes the last successful list to the next listener.

## Shared plugin settings page

In the provider's settings controller, use `SettingsPage` and `SettingsPageBlock` from Settings API v3. The rendering route needs LeanLib's classes available.

```php
use Leantime\Plugins\LeanLib\Services\SettingsPage;
use Leantime\Plugins\LeanLib\Services\SettingsPageBlock;

$settingsFragment = SettingsPage::forPlugin('MyPlugin')
    ->footer(false)
    ->insert(
        SettingsPageBlock::title('Connection'),
        SettingsPageBlock::url('endpoint', 'API endpoint', ['help' => 'The provider validates and saves this value.']),
        SettingsPageBlock::secret('token', 'API token'),
        SettingsPageBlock::checkbox('enabled', 'Enable this integration')
    )
    ->render([
        'endpoint' => $endpoint,
        'tokenConfigured' => $tokenIsSaved,
        'enabled' => $enabled,
    ], $fieldErrors);
$this->tpl->assign('settingsContent', $settingsFragment);
return $this->tpl->display('myplugin.settings');
```

LeanLib reads the header from the installed `composer.json`. `metadata([...])` overrides `title`, `description`, `version`, `authors`, `license`, `homepage`, `sourceUrl`, `supportUrl`, and `contributionsUrl`. Pass authors as an array, license as a string, and resource links as absolute HTTP(S) URLs. `sourceUrl()`, `supportUrl()`, and `contributionsUrl()` set the same links. LeanLib supplies the markup and escapes metadata.

Wrap the rendered fragment in the provider's POST form with `@csrf`. Apply `Leantime\Core\Middleware\VerifyCsrfToken` to the provider's write route and authorize, validate, and save there. `footer(false, 'Save')` adds a submit button. `footer(true)` displays autosave status for the provider's own save flow. LeanLib uses `footerAction($label, $endpoint, $csrfToken)` for its metadata refresh button.

Blocks include headings, descriptions, alerts, checkboxes, text, URL and number fields, selects, secrets, action links, and trusted custom renderers. Pass a boolean `<fieldId>Configured` for a saved-secret placeholder. Use `custom` for trusted provider markup.

## Project Settings → Integrations panels

Register a panel with a stable ID, a label, and a view or render callback. LeanLib supplies the outer panel. If its renderer throws, the other panels remain available.

```php
use Leantime\Core\Events\EventDispatcher;

EventDispatcher::add_filter_listener(
    'leantime.plugins.leantimelib.project.integrations.panels',
    static function (array $panels): array {
        $panels[] = [
            'id' => 'myplugin',
            'label' => 'My Plugin',
            'description' => 'Configure this project connection.',
            'view' => 'myplugin::project-settings',
            'data' => static fn (int $projectId): array => ['projectId' => $projectId],
        ];
        return $panels;
    }
);
```

Use a stable provider-prefixed ID for each panel. `data` is optional and accepts an array or a callback that receives the project ID and returns an array. A `render` callback can take the same ID and return HTML instead. The filter context uses `projectId` set to `0` for instance ordering. LeanLib manages panel ordering and project order overrides. If collection is incomplete, saving an order preserves positions for previously saved panels that are temporarily unavailable. The provider owns its project settings and writes.

## User account → Connected accounts

Register a panel for the signed-in user's **Connected accounts** tab. LeanLib adds the tab when at least one valid contribution exists. If a panel fails to render, the other panels remain available.

```php
use Leantime\Core\Events\EventDispatcher;

EventDispatcher::add_filter_listener(
    'leantime.plugins.leantimelib.user.integrations.accounts',
    static function (array $entries, array $context): array {
        $entries[] = [
            'id' => 'vendor.myplugin.account',
            'label' => 'My Plugin',
            'description' => 'Connect or manage your account.',
            'order' => 100,
            'render' => static fn (array $context): string => view(
                'myplugin::account-connection',
                ['userId' => $context['userId']]
            )->render(),
        ];
        return $entries;
    }
);
```

Each entry needs a stable provider-prefixed `id`, a `label`, and either a trusted `render` callback or a provider `view` with optional array or callback `data`. `description` and integer `order` are optional. The first valid entry for an ID wins.

The filter runs for both the header and content of the current user's account page. Render and data callbacks receive `userId` from the authenticated session and `scope` set to `self`. Keep connection state, credentials, and connect or disconnect actions in the provider. Action handlers verify the acting user's access and CSRF token. Escape untrusted data in provider views and render callbacks.

## Library plugin manager detail content

Enabled providers can add an optional detail fragment through Plugin Manager Content API v1. The fragment appears between metadata and management controls on both **Company Settings → Integrations** and the standalone manager at `/LeanLib/integrations`.

The manager and shared settings header read public Composer metadata. For a registered plugin, the manager, enablement preflight, and refresh use Leantime's recorded package format. Folder-only discovery and settings headers look for a loose manifest first, then a PHAR. Keep one package format per directory. The manager can fall back to registered version, authors, and homepage when the manifest is unavailable or those fields lack usable values. An empty author list or blank homepage explicitly clears that field. The displayed license comes from the package manifest.

For install and enablement preflight, supply nonblank `name` and `version` strings, a `description` string, a `homepage` that is an HTTP(S) URL or an empty string, and a JSON `authors` array. Each author object needs a nonblank `name` and an `email` string containing a valid address or `""`. Use `[]` for no authors. Metadata refresh applies the same author checks.

```php
use Leantime\Core\Events\EventDispatcher;

EventDispatcher::add_filter_listener(
    'leantime.plugins.leantimelib.pluginManager.settings',
    static function (array $entries, array $context): array {
        $entries[] = [
            'apiVersion' => 1,
            'pluginId' => 'LeanExample', // Leantime plugin folder/runtime ID
            'render' => static fn (array $context): string => view(
                'leanexample::manager-settings',
                ['pluginId' => $context['pluginId']]
            )->render(),
        ];
        return $entries;
    }
);
```

Each entry needs the `apiVersion` shown above, the exact Leantime folder ID in `pluginId`, and a trusted `render` callback that returns HTML. LeanLib uses the first valid definition for the selected enabled plugin. The renderer receives that `pluginId` and `scope` set to `plugin-manager`. On provider write routes, authorize the action, verify the CSRF token, and validate the submission. Escape untrusted data in the renderer. The plugin's settings link is available separately when present.

Selecting another plugin or using browser history can replace the detail HTML without reloading the page. Use normal links and forms for core actions. If you add JavaScript, load it outside the fragment and delegate events from a stable ancestor so it continues to work when the detail HTML changes. Inline scripts in the replacement HTML do not run. Put interactions that need their own page initialization on the provider's settings route.

A failed manager renderer leaves the metadata and controls available.

## GUI customization surfaces

Use GUI surface API v2 to add a provider editor to the Library's GUI customization selector. LeanLib supplies editors for the To-do modal, Project Settings → Integrations ordering, and Company Settings.

```php
use Leantime\Core\Events\EventDispatcher;

EventDispatcher::add_filter_listener(
    'leantime.plugins.leantimelib.gui.surfaces',
    static function (array $surfaces): array {
        $surfaces[] = [
            'apiVersion' => 2,
            'id' => 'myplugin-project-panel',
            'label' => 'My Plugin panel',
            'icon' => 'fa-solid fa-code-branch',
            'description' => 'Choose where this panel appears in project settings.',
            'order' => 100,
            'overrideCapabilities' => ['order'],
            'provider' => 'My Plugin',
            'renderEditor' => static fn (array $context): string => view('myplugin::gui-editor', $context)->render(),
        ];
        return $surfaces;
    }
);
```

Use a stable, unique surface ID. `renderEditor` returns a trusted HTML fragment that can be inserted into an existing form. Instance settings pass `['scope' => 'instance']`. Project Settings → Integrations passes `projectId` and `canEdit`. `overrideCapabilities` describes whether the provider supports `order`, `visibility`, or `content` overrides. The provider renders and authorizes project controls, applies the override, and resets it to inheritance.

### Company Settings widgets

Register through `leantime.plugins.leantimelib.gui.companySettings.widgets`. Provide a stable `id`, `label`, home `region`, and either a trusted `render` callback or a `template` with a `data` callback. The home `tab` defaults to `integrations`. `details` supports `content` and `sidebar`. `apiKeys` and `integrations` support `content`. Both callbacks receive `['widgetId' => $id]` and the widget can move independently of its provider.

### To-do widgets

```php
use Leantime\Core\Events\EventDispatcher;

EventDispatcher::add_filter_listener(
    'leantime.plugins.leantimelib.gui.todo.widgets',
    static function (array $widgets): array {
        $widgets[] = [
            'id' => 'myplugin.status',
            'label' => 'My Plugin status',
            'tab' => 'ticketdetails',
            'region' => 'content',
            'placement' => 'any',
            'template' => 'notice',
            'data' => static fn ($ticket, array $context): array => [
                'title' => 'Status',
                'body' => 'Status for ticket '.($ticket->id ?? ''),
            ],
        ];
        return $widgets;
    }
);
```

`ticketdetails` supports `content`, `main`, `sidebar`, and `auxiliary`. Files, Timesheet, and provider tabs support `content`. `render` and `data` receive `($ticket, $context)`, with a stable `widgetId` in the context. The layout editor discovers contributions without a ticket. Widget markup must fit inside the native ticket form. Projects can override widget placement and parking independently of the instance layout.

For both widget types, `placement: 'any'` permits any compatible region on the destination tab. The default `placement: 'region'` restricts movement to the declared region. Parked widgets share one pool and restore to their saved destination when it is available. LeanLib picks a supported destination when the saved one is unavailable. A `render` callback returns trusted HTML. A `data` callback returns an array for the `content`, `notice`, or `link` template, which escapes text and permits HTTP(S) or site-local links.

### To-do tabs and sections

Use `leantime.plugins.leantimelib.todo.detail.tabs` for a tab or `leantime.plugins.leantimelib.todo.detail.sections` for a sidebar section. Both accept `id`, `label`, optional `icon` and integer `order`, and a trusted `render($ticket, $params)` callback returning the body HTML. Start IDs with a letter and use letters, digits, hyphens, and underscores. Native tab IDs and the `sidebar-` section prefix are reserved.
