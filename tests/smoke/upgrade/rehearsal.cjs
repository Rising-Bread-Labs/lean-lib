const { execFileSync } = require('node:child_process');
const { readFileSync, renameSync } = require('node:fs');
const { join } = require('node:path');
const { test, expect } = require('@playwright/test');

const installer = 'upgrade-installer@example.test';
const owner = 'upgrade-owner@example.test';
const password = 'Disposable-Upgrade-Pass-483';
const packageName = 'lean-lib';
const project = process.env.LEANLIB_SMOKE_PROJECT;
const output = process.env.LEANLIB_SMOKE_OUTPUT;
const baselineVersion = process.env.LEANLIB_SMOKE_UPGRADE_VERSION;
const installed = 'installed/LeanLib';

function compose(...args) {
    return execFileSync('docker', [
        'compose', '--file', 'compose.yaml', '--file', 'upgrade/compose.yaml', '--project-name', project,
        ...args,
    ], { cwd: join(__dirname, '..'), encoding: 'utf8' }).trim();
}

function host(origin, ...args) {
    return compose('exec', '-T', '--env', 'LEAN_APP_URL=' + origin, 'web',
        'php', 'bin/leantime', ...args, '--no-interaction');
}

function query(sql) {
    return compose('exec', '-T', 'database', 'mariadb', '--batch', '--skip-column-names',
        '--user=smoke', '--password=disposable-db-password', 'leantime', '--execute', sql);
}

function registration() {
    return query("SELECT id,enabled,installdate,license,format FROM zp_plugins WHERE foldername='LeanLib'");
}

function metadata() {
    return query("SELECT version,homepage FROM zp_plugins WHERE foldername='LeanLib'").split('\t');
}

function manifest(directory) {
    return JSON.parse(readFileSync(join(output, directory, 'composer.json'), 'utf8'));
}

function retainedSetting() {
    return query("SELECT `value` FROM zp_settings WHERE `key`='leantimelib.ui.fastOnboarding'");
}

test('updates the folder package while preserving the native registration and saved settings', async ({ page, baseURL }) => {
    if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(baseURL || '') ||
        !/^leanlib-smoke-\d+-\d+$/.test(project || '') || !output || !baselineVersion) {
        throw new Error('Start the disposable upgrade stack with tests/smoke/upgrade/run.sh.');
    }
    await page.context().route('**/*', (route) => new URL(route.request().url()).origin === baseURL
        ? route.continue()
        : route.abort());

    const historical = manifest(installed);
    const candidate = manifest('candidate');
    expect(historical.version).toBe(baselineVersion);
    expect(historical.name).toBe(packageName);
    expect(candidate.name).toBe(packageName);

    const fastOnboarding = page.getByRole('checkbox', { name: 'Fast Onboarding' });
    const settingsApi = page.locator('[data-settings-api-version]');
    const surfaces = page.locator('[data-gui-surface-selector]');
    const companyLayout = page.locator('[data-company-editor]');
    const parkedLogo = companyLayout.locator('[data-company-region="parked"] > [data-company-widget="company.logo"]');
    await test.step('install and enable the historical package and save a setting', async () => {
        await page.goto('/install');
        const form = page.locator('form.registrationForm');
        await form.locator('[name=email]').fill(installer);
        await form.locator('[name=firstname]').fill('Upgrade');
        await form.locator('[name=lastname]').fill('Installer');
        await form.locator('[name=company]').fill('Upgrade Rehearsal');
        await form.locator('[name=installAction]').click();
        await expect(page).toHaveURL(/\/auth\/userInvite\//);

        host(baseURL, 'user:add', '--email=' + owner, '--password=' + password, '--role=owner',
            '--first-name=Upgrade', '--last-name=Owner', '--phone=5555550100');
        query("INSERT INTO zp_settings (`key`,`value`) SELECT CONCAT('user.',id,'.firstLoginCompleted'),'1' " +
            "FROM zp_user WHERE username='" + owner + "'");
        host(baseURL, 'plugin:install', packageName);
        host(baseURL, 'plugin:enable', packageName);
        expect(registration()).toMatch(/^\d+\t1\t[^\t]+\t[^\t]*\tfolder$/);
        expect(metadata()).toEqual([historical.version, historical.homepage]);

        await page.goto('/auth/login');
        await page.locator('#username').fill(owner);
        await page.locator('#password').fill(password);
        await page.locator('input[name=login]').click();
        await expect(page).not.toHaveURL(/\/auth\/login(?:\?|$)/);

        expect((await page.goto('/LeanLib/settings')).status()).toBe(200);
        const historicalApi = process.env.LEANLIB_SMOKE_UPGRADE_ARCHIVE ? /^[1-9]\d*$/ : '2';
        await expect(settingsApi).toHaveAttribute('data-settings-api-version', historicalApi);
        await expect(fastOnboarding).not.toBeChecked();
        const [save] = await Promise.all([
            page.waitForResponse((response) => response.request().method() === 'POST' &&
                new URL(response.url()).pathname === '/LeanLib/settings'),
            fastOnboarding.check(),
        ]);
        expect(save.status()).toBe(200);
        expect(retainedSetting()).toBe('1');
    });

    await test.step('save a Company Settings layout in the historical editor', async () => {
        await surfaces.selectOption('company-settings');
        await companyLayout
            .locator('[data-company-region="details:sidebar"] > [data-company-widget="company.logo"]')
            .locator('[data-company-park-widget]').click();
        await companyLayout.getByRole('button', { name: 'Save company settings layout' }).click();
        await expect(companyLayout.locator('[data-company-editor-status]')).toHaveText('Layout saved.');

        await page.reload();
        await surfaces.selectOption('company-settings');
        await expect(parkedLogo).toBeVisible();
    });

    const before = registration();
    await test.step('replace the stopped web service’s package without reinstalling it', async () => {
        compose('stop', 'web');
        renameSync(join(output, installed), join(output, 'historical'));
        renameSync(join(output, 'candidate'), join(output, installed));
        compose('up', '--detach', '--wait', '--wait-timeout', '60', '--no-recreate', 'web');
        host(baseURL, 'cache:clearAll');
        compose('restart', 'web');
        compose('up', '--detach', '--wait', '--wait-timeout', '60', '--no-recreate');
        expect('http://' + compose('port', 'gateway', '8080')).toBe(baseURL);
        expect(registration()).toBe(before);
        expect(metadata()).toEqual([historical.version, historical.homepage]);
    });

    await test.step('verify updated rendering and refresh display metadata in the browser', async () => {
        expect((await page.goto('/LeanLib/settings')).status()).toBe(200);
        await expect(settingsApi).toHaveAttribute('data-settings-api-version', '3');
        await expect(fastOnboarding).toBeChecked();
        await surfaces.selectOption('company-settings');
        await expect(parkedLogo).toBeVisible();

        await page.goto('/setting/editCompanySettings?libraryPlugin=LeanLib#integrations');
        await expect(page.locator('.companyTabs')).toHaveAttribute('data-leantimelib-company-layout-applied', '1');
        await expect(page.locator('.companyTabs form:has([name="saveLogo"])')).toHaveCount(0);
        const manager = page.locator('[data-library-manager]');
        await expect(manager).toHaveCount(1);
        await expect(manager.locator('[data-plugin-manager-content=LeanLib]')).toHaveCount(1);
        await manager.getByRole('button', { name: 'Refresh metadata', exact: true }).click();
        const success = candidate.version === historical.version
            ? /^Refreshed metadata for (?:1 plugin\(s\)|0 plugin\(s\). 1 already current)/
            : /^Refreshed metadata for 1 plugin\(s\)/;
        await expect(manager.locator('[data-plugin-metadata-status]')).toHaveText(success);
        expect(registration()).toBe(before);
        expect(metadata()).toEqual([candidate.version, candidate.homepage]);
        expect(retainedSetting()).toBe('1');
    });
});
