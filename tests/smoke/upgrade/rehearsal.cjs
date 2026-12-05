const { execFileSync } = require('node:child_process');
const { readFileSync, renameSync } = require('node:fs');
const { join } = require('node:path');
const { test, expect } = require('@playwright/test');
const { prepareUpgradeTodoLayout, verifyUpgradeTodoLayout } = require('../project-layout.cjs');

const installer = 'upgrade-installer@example.test';
const owner = 'upgrade-owner@example.test';
const password = 'Disposable-Upgrade-Pass-483';
const packageName = 'lean-lib';
const project = process.env.LEANLIB_SMOKE_PROJECT;
const output = process.env.LEANLIB_SMOKE_OUTPUT;
const baselineVersion = process.env.LEANLIB_SMOKE_UPGRADE_VERSION;
const coreUpgrade = process.env.LEANLIB_SMOKE_CORE_UPGRADE === '1';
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

function coreVersions() {
    const [app, database] = compose('exec', '-T', 'web', 'php', '-r', String.raw`
        require 'app/Core/Configuration/AppSettings.php';
        $settings = new \Leantime\Core\Configuration\AppSettings();
        echo $settings->appVersion, "\t", $settings->dbVersion;
    `).split('\t');
    return { app, database };
}

function storedDatabaseVersion() {
    return query("SELECT `value` FROM zp_settings WHERE `key`='db-version'");
}

async function login(page) {
    await page.goto('/auth/login');
    await page.locator('#username').fill(owner);
    await page.locator('#password').fill(password);
    await page.locator('input[name=login]').click();
    await expect(page).not.toHaveURL(/\/auth\/login(?:\?|$)/);
}

test(coreUpgrade ? 'preserves enabled LeanLib and saved settings across a Leantime core migration'
    : 'updates the folder package while preserving the native registration and saved settings', async ({ page, baseURL }) => {
    if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(baseURL || '') ||
        !/^leanlib-smoke-\d+-\d+$/.test(project || '') || !output || !baselineVersion) {
        throw new Error('Start the disposable upgrade stack with tests/smoke/upgrade/run.sh.');
    }
    await page.context().route('**/*', (route) => new URL(route.request().url()).origin === baseURL
        ? route.continue()
        : route.abort());

    const historical = manifest(installed);
    const candidate = coreUpgrade ? historical : manifest('candidate');
    const coverTodoLayoutUpgrade = coreUpgrade || Boolean(process.env.LEANLIB_SMOKE_UPGRADE_ARCHIVE);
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

        await login(page);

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

    let todoLayout;
    if (coverTodoLayoutUpgrade) {
        await test.step('save an instance To-do layout and a distinct project override', async () => {
            todoLayout = await prepareUpgradeTodoLayout(page, query);
        });
    }

    const before = registration();
    await test.step(coreUpgrade ? 'replace the web image and migrate the existing database'
        : 'replace the stopped web service’s package without reinstalling it', async () => {
        if (coreUpgrade) {
            const database = compose('ps', '--quiet', 'database');
            expect(database).not.toBe('');
            const oldCore = coreVersions();
            expect(storedDatabaseVersion()).toBe(oldCore.database);
            await page.goto('about:blank');
            compose('up', '--detach', '--no-deps', '--force-recreate', 'web');
            const newCore = coreVersions();
            expect(newCore.app.localeCompare(oldCore.app, 'en', { numeric: true })).toBeGreaterThan(0);
            expect(newCore.database.localeCompare(oldCore.database, 'en', { numeric: true })).toBeGreaterThan(0);
            expect(storedDatabaseVersion()).toBe(oldCore.database);
            host(baseURL, 'db:migrate');
            expect(storedDatabaseVersion()).toBe(newCore.database);
            expect(compose('ps', '--quiet', 'database')).toBe(database);
            const verification = JSON.parse(host(baseURL, 'plugin:verify', 'LeanLib', '--json').split('\n').at(-1));
            expect(verification).toMatchObject({ ok: true, composer: { name: packageName, version: historical.version } });
            console.log(`Leantime ${oldCore.app} → ${newCore.app}, database ${oldCore.database} → ${newCore.database}, LeanLib ${historical.version}`);
        } else {
            compose('stop', 'web');
            renameSync(join(output, installed), join(output, 'historical'));
            renameSync(join(output, 'candidate'), join(output, installed));
            compose('up', '--detach', '--wait', '--wait-timeout', '60', '--no-recreate', 'web');
            host(baseURL, 'cache:clearAll');
            compose('restart', 'web');
        }
        compose('up', '--detach', '--wait', '--wait-timeout', '60', '--no-recreate');
        expect('http://' + compose('port', 'gateway', '8080')).toBe(baseURL);
        expect(registration()).toBe(before);
        expect(metadata()).toEqual([historical.version, historical.homepage]);
        if (coreUpgrade) {
            console.log('LeanLib retained its enabled folder registration.');
            await page.context().clearCookies();
            await login(page);
        }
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

    if (coverTodoLayoutUpgrade) {
        await test.step('retain To-do layouts and reset the project to instance inheritance', async () => {
            await verifyUpgradeTodoLayout(page, todoLayout.project, todoLayout.projectSavePath);
        });
    }
});
