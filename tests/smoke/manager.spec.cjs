const { execFileSync } = require('node:child_process');
const { test, expect } = require('@playwright/test');
const { verifyProjectLayout } = require('./project-layout.cjs');

const installer = 'installer@example.test';
const admin = 'smoke-owner@example.test';
const readonly = 'smoke-readonly@example.test';
const password = 'Disposable-Smoke-Pass-425';
const names = {
    LeanLib: 'lean-lib',
    SmokeAbsent: 'leanlib-smoke-absent',
    SmokeRenderFailure: 'leanlib-smoke-render-failure',
    SmokeInvalid: 'leanlib-smoke-invalid',
};
const manager = '[data-library-manager]';
const detail = manager + ' .lt-library-manager__detail';
const integrations = '/setting/editCompanySettings';
const selection = (folder) => integrations + '?libraryPlugin=' + folder + '#integrations';

function compose(...args) {
    return execFileSync('docker', [
        'compose', '--file', 'compose.yaml', '--project-name', process.env.LEANLIB_SMOKE_PROJECT,
        ...args,
    ], { cwd: __dirname, encoding: 'utf8' }).trim();
}

function leantime(...args) {
    return compose('exec', '-T', 'web', 'php', 'bin/leantime', ...args, '--no-interaction');
}

function query(sql) {
    return compose(
        'exec', '-T', 'database', 'mariadb', '--batch', '--skip-column-names',
        '--user=smoke', '--password=disposable-db-password', 'leantime', '--execute', sql,
    );
}

function enabledPluginVersion(folder, origin, { primeInventory = false } = {}) {
    // Read through the host inventory service in a fresh process, in the browser's instance.
    return compose('exec', '-T', '--env', 'LEAN_APP_URL=' + origin, 'web', 'php', '-r', String.raw`
        define('LEAN_CLI', true);
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $plugins = $app->make(\Leantime\Domain\Plugins\Services\Plugins::class);
        if ($argv[2] === 'prime') {
            $plugins->clearCache();
        }
        foreach ($plugins->getEnabledPlugins() as $plugin) {
            if ($plugin->foldername === $argv[1]) {
                echo $plugin->version;
                exit(0);
            }
        }
        throw new \RuntimeException('Plugin missing from the enabled inventory: '.$argv[1]);
    `, '--', folder, primeInventory ? 'prime' : 'read');
}

async function login(page, email = admin) {
    await page.goto('/auth/login');
    await page.locator('#username').fill(email);
    await page.locator('#password').fill(password);
    await page.locator('input[name=login]').click();
    await expect(page).not.toHaveURL(/\/auth\/login(?:\?|$)/);
}

async function selected(page, folder, hash = '#integrations') {
    await expect(page).toHaveURL((url) => url.searchParams.get('libraryPlugin') === folder && url.hash === hash);
    await expect(page.locator(manager + ' a[aria-current=page]')).toHaveCount(1);
    await expect(page.locator(manager + ' a[aria-current=page]')).toContainText(names[folder]);
    await expect(page.locator(detail).getByRole('heading', { name: names[folder], exact: true })).toBeVisible();
}

test('authenticated plugin management and settings', async ({ page, browser, baseURL }) => {
    if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(baseURL || '') ||
        !/^leanlib-smoke-\d+-\d+$/.test(process.env.LEANLIB_SMOKE_PROJECT || '')) {
        throw new Error('Start the disposable smoke stack with tests/smoke/run.sh.');
    }
    const local = new URL(baseURL).origin;
    const localRequestsOnly = (route) => new URL(route.request().url()).origin === local
        ? route.continue()
        : route.abort();
    await page.context().route('**/*', localRequestsOnly);

    await test.step('install the upstream host and provision a disposable owner', async () => {
        await page.goto('/install');
        const form = page.locator('form.registrationForm');
        await form.locator('[name=email]').fill(installer);
        await form.locator('[name=firstname]').fill('Smoke');
        await form.locator('[name=lastname]').fill('Installer');
        await form.locator('[name=company]').fill('Smoke Company');
        await form.locator('[name=installAction]').click();
        await expect(page).toHaveURL(/\/auth\/userInvite\//);

        leantime('user:add', '--email=' + admin, '--password=' + password, '--role=owner',
            '--first-name=Smoke', '--last-name=Owner', '--phone=5555550100');
        leantime('user:add', '--email=' + readonly, '--password=' + password, '--role=readonly',
            '--first-name=Smoke', '--last-name=Reader', '--phone=5555550101');
        // Leave the host onboarding tour out of plugin interaction assertions.
        query(
            "INSERT INTO zp_settings (`key`, `value`) SELECT CONCAT('user.', id, '.firstLoginCompleted'), '1' " +
            "FROM zp_user WHERE username IN ('" + admin + "', '" + readonly + "')",
        );
        leantime('plugin:install', names.LeanLib);
        leantime('plugin:enable', names.LeanLib);
        await login(page);
    });

    await test.step('render LeanLib overview once between metadata and management controls', async () => {
        await page.goto(selection('LeanLib'));
        await selected(page, 'LeanLib');
        await expect(page.locator(manager)).toHaveCount(1);
        const stack = page.locator(detail);
        const overview = stack.locator('[data-plugin-manager-content=LeanLib]');
        await expect(overview).toHaveCount(1);
        await expect(overview.getByText('Manage shared GUI layouts', { exact: false })).toBeVisible();
        const order = await overview.evaluate((section) => [
            section.previousElementSibling?.classList.contains('lt-library-manager__metadata'),
            section.nextElementSibling?.classList.contains('lt-library-manager__settings'),
        ]);
        expect(order).toEqual([true, true]);

        await stack.getByRole('link', { name: 'Open settings' }).click();
        await expect(page.locator('[data-settings-api-version]')).toBeVisible();
        await expect(page.locator('[data-gui-surface]')).toHaveCount(3);
        await expect(page.locator('[data-gui-surface-selector]')).toBeVisible();
        await expect(page.getByRole('button', { name: 'Refresh metadata', exact: true }))
            .toHaveAttribute('data-endpoint', /\/LeanLib\/plugins\/check-for-updates$/);
    });

    await test.step('retain the same selection and controls on the standalone manager', async () => {
        for (const [url, hash, action] of [
            [selection('LeanLib'), '#integrations', /\/LeanLib\/integrations\/action$/],
            ['/LeanLib/integrations?libraryPlugin=LeanLib', '', /\/LeanLib\/integrations\/action\?returnTo=standalone$/],
        ]) {
            await page.goto(url);
            await selected(page, 'LeanLib', hash);
            const stack = page.locator(detail);
            await expect(stack.locator('[data-plugin-manager-content=LeanLib]')).toHaveCount(1);
            const disableForm = stack.locator('form').filter({ has: page.getByRole('button', { name: 'Disable', exact: true }) });
            await expect(disableForm).toHaveAttribute('action', action);
        }
    });

    await test.step('check direct links, reload, keyboard selection, Back and Forward', async () => {
        await page.goto(selection('LeanLib'));
        await selected(page, 'LeanLib');
        const invalid = page.locator(manager).getByRole('link', { name: new RegExp(names.SmokeInvalid) });
        await invalid.focus();
        await page.keyboard.press('Enter');
        await selected(page, 'SmokeInvalid');
        await expect(invalid).toBeFocused();
        await expect(page.locator(detail)).toContainText('Author entry 1 needs an email string');
        await expect(page.locator(detail).getByRole('button', { name: 'Install plugin' })).toHaveCount(0);

        await page.goBack();
        await selected(page, 'LeanLib');
        await page.goForward();
        await selected(page, 'SmokeInvalid');
        await page.reload();
        await selected(page, 'SmokeInvalid');
    });

    await test.step('exercise native lifecycle with an absent and a failing renderer', async () => {
        page.on('dialog', (dialog) => dialog.accept());
        for (const folder of ['SmokeAbsent', 'SmokeRenderFailure']) {
            await page.goto(selection(folder));
            await selected(page, folder);
            for (const [control, state] of [
                ['Install plugin', 'Disabled'],
                ['Enable', 'Enabled'],
                ['Disable', 'Disabled'],
                ['Remove registration', 'Ready to install'],
            ]) {
                await page.locator(detail).getByRole('button', { name: control, exact: true }).click();
                await selected(page, folder);
                await expect(page.locator(detail + ' .lt-library-manager__state')).toHaveText(state);
                await expect(page.locator(detail + ' [data-plugin-manager-content]')).toHaveCount(0);
            }
        }
    });

    await test.step('refresh stored metadata without changing lifecycle fields', async () => {
        await page.goto(selection('SmokeAbsent'));
        await page.locator(detail).getByRole('button', { name: 'Install plugin', exact: true }).click();
        await expect(page.locator(detail + ' .lt-library-manager__state')).toHaveText('Disabled');

        const fixture = " WHERE foldername = 'SmokeAbsent'";
        query("UPDATE zp_plugins SET version = '0.0.1'" + fixture);
        await page.locator(detail).getByRole('button', { name: 'Enable', exact: true }).click();
        await expect(page.locator(detail + ' .lt-library-manager__state')).toHaveText('Enabled');

        const lifecycle = 'SELECT id, enabled, installdate, license, format FROM zp_plugins' + fixture;
        const lifecycleBefore = query(lifecycle);
        const [, enabled] = lifecycleBefore.split('\t');
        expect(enabled).toBe('1');
        expect(query('SELECT version FROM zp_plugins' + fixture)).toBe('0.0.1');
        // Prime inventory from the committed row, then change only the stored version.
        expect(enabledPluginVersion('SmokeAbsent', local, { primeInventory: true })).toBe('0.0.1');

        // Verify this host is actually serving cached inventory before testing eviction.
        query("UPDATE zp_plugins SET version = '0.0.2'" + fixture);
        expect(query('SELECT version FROM zp_plugins' + fixture)).toBe('0.0.2');
        expect(enabledPluginVersion('SmokeAbsent', local)).toBe('0.0.1');

        await test.step('reject metadata refresh without a CSRF token', async () => {
            const status = await page.evaluate(async () => {
                const response = await fetch('/LeanLib/plugins/check-for-updates', { method: 'POST', credentials: 'same-origin' });
                return response.status;
            });
            expect(status).toBe(419);
            expect(query('SELECT version FROM zp_plugins' + fixture)).toBe('0.0.2');
            expect(query(lifecycle)).toBe(lifecycleBefore);
        });

        await page.locator(manager).getByRole('button', { name: 'Refresh metadata' }).click();
        await expect(page.locator('[data-plugin-metadata-status]')).toContainText('Refreshed metadata for 1 plugin(s)');
        expect(query('SELECT version FROM zp_plugins' + fixture)).toBe('1.0.0');
        expect(enabledPluginVersion('SmokeAbsent', local)).toBe('1.0.0');
        expect(query(lifecycle)).toBe(lifecycleBefore);
    });

    await test.step('submit native Company Settings after relocation', async () => {
        await page.goto(integrations + '#details');
        await expect(page.locator('.companyTabs')).toHaveAttribute('data-leantimelib-company-layout-applied', '1');
        const forms = await page.locator('#companyName, #language, #saveBtn').evaluateAll((controls) =>
            controls.map((control) => ({
                id: control.form?.id,
                action: control.form?.getAttribute('action'),
                relocated: !control.closest('form'),
            })),
        );
        expect(forms).toHaveLength(3);
        const [owner] = forms;
        expect(owner.id).toBeTruthy();
        expect(owner.action).toContain(integrations + '#details');
        expect(forms).toEqual(Array(3).fill({ ...owner, relocated: true }));
        const nativeForm = page.locator('form:has(input[name="saveSettings"])');
        await expect(nativeForm.locator('#pushRelayContent')).toHaveCount(1);
        await expect(page.locator('#workspaceRemindersMount')).toHaveCount(1);
        await expect(nativeForm.locator('#workspaceRemindersMount')).toHaveCount(0);

        await page.locator('#companyName').fill('Updated Smoke Company');
        const save = page.waitForResponse((response) =>
            response.request().method() === 'POST' && new URL(response.url()).pathname === integrations,
        );
        await page.locator('#saveBtn').click();
        expect((await save).status()).toBeLessThan(400);
        await page.reload();
        await expect(page.locator('#companyName')).toHaveValue('Updated Smoke Company');
    });

    await test.step('park and restore To-do widgets and tabs across instance and project layouts', async () => {
        leantime('plugin:install', names.SmokeRenderFailure);
        leantime('plugin:enable', names.SmokeRenderFailure);
        await verifyProjectLayout(page, query);
    });

    await test.step('deny direct manager navigation to an authenticated readonly user', async () => {
        const reader = await browser.newContext({ baseURL });
        await reader.route('**/*', localRequestsOnly);
        try {
            const readerPage = await reader.newPage();
            await login(readerPage, readonly);
            const response = await readerPage.goto('/LeanLib/integrations');
            expect(response.status()).toBe(403);
            await expect(readerPage.locator(manager)).toHaveCount(0);
        } finally {
            await reader.close();
        }
    });

    await test.step('follow legacy links and use server-rendered selection with JavaScript off', async () => {
        for (const legacy of ['/LeanLib/integrations', '/LeantimeLib/integrations']) {
            const response = await page.goto(legacy);
            expect(response.status()).toBe(200);
            await expect(page.locator(manager)).toBeVisible();
        }

        const fallback = await browser.newContext({
            baseURL,
            javaScriptEnabled: false,
            storageState: await page.context().storageState(),
        });
        await fallback.route('**/*', localRequestsOnly);
        try {
            const noJs = await fallback.newPage();
            await noJs.goto(selection('LeanLib'));
            await selected(noJs, 'LeanLib');
            await noJs.locator(manager).getByRole('link', { name: new RegExp(names.SmokeInvalid) }).click();
            await selected(noJs, 'SmokeInvalid');
            await expect(noJs.locator(detail)).toContainText('Metadata preflight blocked activation');
        } finally {
            await fallback.close();
        }
    });

    await test.step('recover through the native CLI when LeanLib registration throws', async () => {
        const enabled = "SELECT enabled FROM zp_plugins WHERE foldername = 'LeanLib'";
        expect(query(enabled)).toBe('1');

        // The staged plugin file may be owned by root. The CLI itself runs as the host user.
        const registration = '/var/www/html/app/Plugins/LeanLib/register.php';
        const backup = registration + '.smoke-backup';
        const startupFailure = 'Disposable LeanLib registration failure';
        try {
            compose('exec', '-T', '--user', 'root', 'web', 'sh', '-ec', String.raw`
                test ! -e "$2"
                mv "$1" "$2"
                umask 022
                printf '%s\n' "$3" > "$1"
            `, 'sh', registration, backup, `<?php throw new RuntimeException('${startupFailure}');`);

            const output = compose('exec', '-T', 'web', 'sh', '-ec', 'php bin/leantime "$@" 2>&1', 'sh',
                'plugin:disable', names.LeanLib, '--domain=' + local, '--no-interaction');
            expect(output).toContain('Could not load plugin LeanLib: ' + startupFailure);
            expect(query(enabled)).toBe('0');

            const native = await page.goto('/plugins/myapps');
            expect(native.status()).toBe(200);
            await expect(page.getByRole('heading', { name: 'My Apps', exact: true })).toBeVisible();
        } finally {
            compose('exec', '-T', '--user', 'root', 'web', 'sh', '-ec', 'if [ -f "$2" ]; then mv "$2" "$1"; fi',
                'sh', registration, backup);
        }

        leantime('plugin:enable', names.LeanLib, '--domain=' + local);
        await page.goto(selection('LeanLib'));
        await selected(page, 'LeanLib');
    });

    await test.step('return to native pages after disabling or removing LeanLib', async () => {
        const self = '/LeanLib/integrations?libraryPlugin=LeanLib';
        await page.goto(self);
        await page.locator(detail).getByRole('button', { name: 'Disable', exact: true }).click();
        await expect(page).toHaveURL('/plugins/myapps');
        await expect(page.getByRole('heading', { name: 'My Apps', exact: true })).toBeVisible();
        expect(query("SELECT enabled FROM zp_plugins WHERE foldername = 'LeanLib'")).toBe('0');

        leantime('plugin:enable', names.LeanLib, '--domain=' + local);
        expect(query("SELECT enabled FROM zp_plugins WHERE foldername = 'LeanLib'")).toBe('1');
        query(
            'INSERT INTO zp_role_permissions (roleId, permissionId) SELECT r.id, p.id ' +
            "FROM zp_roles r CROSS JOIN zp_permissions p WHERE r.name = 'readonly' AND p.permissionKey = 'plugins.manage'",
        );
        leantime('permissions:sync', '--domain=' + local);
        // Start the delegated request with inventory rebuilt after the CLI's committed enable.
        const version = query("SELECT version FROM zp_plugins WHERE foldername = 'LeanLib'");
        expect(enabledPluginVersion('LeanLib', local, { primeInventory: true })).toBe(version);

        const delegated = await browser.newContext({ baseURL });
        await delegated.route('**/*', localRequestsOnly);
        try {
            const delegatedPage = await delegated.newPage();
            await login(delegatedPage, readonly);
            const response = await delegatedPage.goto(self);
            expect(response.status()).toBe(200);
            const remove = delegatedPage.locator(detail).getByRole('button', { name: 'Remove registration', exact: true });
            await expect(remove).toBeVisible();
            delegatedPage.once('dialog', (dialog) => dialog.accept());
            await remove.click();
            await expect(delegatedPage).toHaveURL('/dashboard/home');
            expect(query("SELECT COUNT(*) FROM zp_plugins WHERE foldername = 'LeanLib'")).toBe('0');
        } finally {
            await delegated.close();
        }
    });
});
