const { expect } = require('@playwright/test');

const workspace = '[data-library-workspace]';
const widget = '[data-todo-content-widget="smoke.todoWidget"]';
const parked = '[data-todo-generic-region="parked"] > ' + widget;
const active = '[data-todo-generic-region="ticketdetails:content"] > ' + widget;
const toggle = '[data-project-layout-toggle]';

function todoTab(layout, zone, id) {
    return layout.locator(`[data-library-zone="${zone}"] > [data-widget-kind="tabs"][data-widget-id="${id}"]`);
}

function todoField(layout, zone, id) {
    return layout.locator(`[data-library-zone="${zone}"] > [data-widget-kind="fields"][data-widget-id="${id}"]`);
}

function seedProjects(query) {
    query(`
        INSERT INTO zp_projects (name, clientId, state, hourBudget, dollarBudget, menuType, psettings, type)
        SELECT fixture.name, (SELECT MIN(id) FROM zp_clients), 0, '0', 0, 'default', 'all', 'project'
        FROM (
            SELECT 'Smoke To-do Project A' AS name
            UNION ALL SELECT 'Smoke To-do Project B'
        ) AS fixture
    `);
    const ids = query(`
        SELECT id FROM zp_projects
        WHERE name IN ('Smoke To-do Project A', 'Smoke To-do Project B')
        ORDER BY name
    `).split('\n');
    expect(ids).toHaveLength(2);
    expect(ids[0]).not.toBe(ids[1]);
    return ids.map((id) => '/projects/showProject/' + id);
}

async function openProjectLayout(page, project, allowLegacyCompanySurface = false) {
    const target = new URL(project + '#integrations', page.url()).href;
    const response = page.url() === target ? await page.reload() : await page.goto(target);
    if (response) expect(response.status()).toBe(200);
    const layout = page.locator('[data-project-layout]');
    await expect(layout).toBeVisible();
    if (!allowLegacyCompanySurface) {
        await expect(page.locator('[data-gui-surface="company-settings"]')).toHaveCount(0);
    }
    return layout;
}

async function saveViaUi(page, pathname, control) {
    const [response] = await Promise.all([
        page.waitForResponse((candidate) =>
            candidate.request().method() === 'POST' && new URL(candidate.url()).pathname === pathname,
        ),
        control.press('Enter'),
    ]);
    expect(response.status()).toBe(200);
}

async function prepareUpgradeTodoLayout(page, query, allowLegacyCompanySurface = false) {
    const [project] = seedProjects(query);
    const instance = page.locator(workspace);
    await page.goto('/LeanLib/settings');
    await expect(todoField(instance, 'main', 'status')).toBeVisible();
    await saveViaUi(page, '/LeanLib/settings', todoField(instance, 'main', 'status').locator('[data-widget-park]'));
    await page.reload();
    await expect(todoField(instance, 'parked', 'status')).toBeVisible();

    const layout = await openProjectLayout(page, project, allowLegacyCompanySurface);
    await expect(layout.locator(toggle)).not.toBeChecked();
    await expect(todoField(layout, 'parked', 'status')).toHaveCount(1);
    const projectSavePath = new URL(await layout.getAttribute('data-endpoint')).pathname;
    await layout.locator(toggle).press('Space');
    await todoField(layout, 'parked', 'status').locator('[data-widget-add]').press('Enter');
    await expect(todoField(layout, 'main', 'status')).toBeVisible();
    await saveViaUi(page, projectSavePath, layout.locator('[data-project-layout-save]'));
    await openProjectLayout(page, project, allowLegacyCompanySurface);
    await expect(layout.locator(toggle)).toBeChecked();
    await expect(todoField(layout, 'main', 'status')).toBeVisible();
    return { project, projectSavePath };
}

async function verifyUpgradeTodoLayout(page, project, projectSavePath) {
    const instance = page.locator(workspace);
    await page.goto('/LeanLib/settings');
    await expect(todoField(instance, 'parked', 'status')).toBeVisible();

    const layout = await openProjectLayout(page, project);
    await expect(layout.locator(toggle)).toBeChecked();
    await expect(todoField(layout, 'main', 'status')).toBeVisible();
    await Promise.all([
        page.waitForEvent('framenavigated', {
            predicate: (frame) => frame === page.mainFrame() && new URL(frame.url()).pathname === project,
        }),
        saveViaUi(page, projectSavePath, layout.locator('[data-project-layout-reset]')),
    ]);
    await expect(layout.locator(toggle)).not.toBeChecked();
    await expect(todoField(layout, 'parked', 'status')).toHaveCount(1);
}

async function verifyProjectLayout(page, query) {
    const [projectA, projectB] = seedProjects(query);
    await page.goto('/LeanLib/settings');
    await expect(page.locator('[data-gui-surface="company-settings"]')).toHaveCount(1);
    const instance = page.locator(workspace);
    await saveViaUi(page, '/LeanLib/settings', instance.locator(active + ' [data-todo-content-park]'));
    await page.reload();
    await expect(instance.locator(parked)).toBeVisible();

    const second = await openProjectLayout(page, projectB);
    await expect(second.locator(toggle)).not.toBeChecked();
    await expect(second.locator(parked)).toHaveCount(1);

    const first = await openProjectLayout(page, projectA);
    await expect(first.locator(toggle)).not.toBeChecked();
    await expect(first.locator(parked)).toHaveCount(1);
    const projectSavePath = new URL(await first.getAttribute('data-endpoint')).pathname;
    await first.locator(toggle).press('Space');
    await first.locator(parked + ' [data-todo-content-park]').press('Enter');
    await expect(first.locator(active)).toBeVisible();
    await saveViaUi(page, projectSavePath, first.locator('[data-project-layout-save]'));
    await openProjectLayout(page, projectA);
    await expect(first.locator(toggle)).toBeChecked();
    await expect(first.locator(active)).toBeVisible();

    await openProjectLayout(page, projectB);
    await expect(second.locator(toggle)).not.toBeChecked();
    await expect(second.locator(parked)).toHaveCount(1);

    await openProjectLayout(page, projectA);
    await Promise.all([
        page.waitForEvent('framenavigated', {
            predicate: (frame) => frame === page.mainFrame() && new URL(frame.url()).pathname === projectA,
        }),
        saveViaUi(page, projectSavePath, first.locator('[data-project-layout-reset]')),
    ]);
    await expect(first.locator(toggle)).not.toBeChecked();
    await expect(first.locator(parked)).toHaveCount(1);

    await page.goto('/LeanLib/settings');
    await saveViaUi(page, '/LeanLib/settings', instance.locator(parked + ' [data-todo-content-park]'));
    await page.reload();
    await expect(instance.locator(active)).toBeVisible();
    for (const project of [projectA, projectB]) {
        const inherited = await openProjectLayout(page, project);
        await expect(inherited.locator(toggle)).not.toBeChecked();
        await expect(inherited.locator(active)).toHaveCount(1);
    }

    await page.goto('/LeanLib/settings');
    const instanceTabs = instance.locator('[data-library-zone="tabs"] > [data-widget-kind="tabs"]');
    const before = await instanceTabs.evaluateAll((tabs) => tabs.map((tab) => tab.dataset.widgetId));
    await saveViaUi(page, '/LeanLib/settings', todoTab(instance, 'tabs', 'files').locator('[data-widget-park]'));
    await page.reload();
    const restoreFiles = todoTab(instance, 'parked', 'files').locator('[data-widget-add]');
    await expect(restoreFiles).toBeVisible();
    await saveViaUi(page, '/LeanLib/settings', restoreFiles);
    await page.reload();
    expect(await instanceTabs.evaluateAll((tabs) => tabs.map((tab) => tab.dataset.widgetId)))
        .toEqual([...before.filter((id) => id !== 'files'), 'files']);

    await openProjectLayout(page, projectA);
    await first.locator(toggle).press('Space');
    await todoTab(first, 'tabs', 'ticketdetails').locator('[data-widget-park]').press('Enter');
    const saveProject = first.locator('[data-project-layout-save]');
    await saveViaUi(page, projectSavePath, saveProject);
    await openProjectLayout(page, projectA);
    const restoreDetails = todoTab(first, 'parked', 'ticketdetails').locator('[data-widget-add]');
    await expect(restoreDetails).toBeVisible();
    await expect(first.locator(active)).toHaveCount(1);
    await expect(first.locator(active)).toBeHidden();
    await openProjectLayout(page, projectB);
    await expect(second.locator(toggle)).not.toBeChecked();
    await expect(todoTab(second, 'tabs', 'ticketdetails')).toHaveCount(1);
    await openProjectLayout(page, projectA);
    await restoreDetails.press('Enter');
    await saveViaUi(page, projectSavePath, saveProject);
    await openProjectLayout(page, projectA);
    await expect(todoTab(first, 'tabs', 'ticketdetails')).toHaveCount(1);
    await expect(restoreDetails).toHaveCount(0);
    await todoTab(first, 'tabs', 'ticketdetails').locator('.lt-library-widget__label').click();
    await expect(first.locator(active)).toBeVisible();
}

module.exports = { prepareUpgradeTodoLayout, verifyProjectLayout, verifyUpgradeTodoLayout };
