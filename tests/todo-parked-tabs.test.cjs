const assert = require('node:assert/strict');
const { after, before, test } = require('node:test');
const { chromium } = require('playwright');

const layoutAdapter = require.resolve('../dist/library-settings.js');
const projectAdapter = require.resolve('../dist/project-integrations.js');
const visible = '[data-library-zone="tabs"] > [data-widget-kind="tabs"]';
const parked = '[data-library-zone="parked"] > [data-widget-kind="tabs"]';
const active = '[data-todo-preview-panel]:not([hidden])';

let browser;
before(async () => {
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_EXECUTABLE || undefined });
});
after(async () => {
    if (browser) await browser.close();
});

async function openEditor(context, project, recovering = false) {
    const page = await browser.newPage();
    context.after(() => page.close());
    page.setDefaultTimeout(4000);

    const tab = (id, label, isParked) => {
        const zone = isParked ? 'parked' : 'tabs';
        const action = isParked ? 'Show' : 'Hide';
        const fields = project ? '' : `<input type="hidden" name="tabOrder[]" value="${id}">
            <input type="hidden" name="tabEnabled[]" value="${id}"${isParked ? ' disabled' : ''}>`;
        return `<li data-widget-kind="tabs" data-widget-id="${id}" data-widget-zone="${zone}" data-default-zone="tabs" draggable="true"${isParked ? ' aria-label="Hidden widget"' : ''}>
            <span class="lt-library-widget__label">${label}</span>
            <button type="button" data-widget-${isParked ? 'add' : 'park'} aria-label="${action} ${label}">${action}</button>
            ${fields}</li>`;
    };
    const details = tab('ticketdetails', 'Details', project || recovering);
    const files = tab('files', 'Files', true);
    const timesheet = tab('timesheet', 'Timesheet', recovering);
    const editor = `<section data-library-workspace>
        <ol data-library-zone="tabs">${project || recovering ? '' : details}${recovering ? '' : timesheet}</ol>
        <p data-todo-recovery-preview${recovering ? '' : ' hidden'}>The saved tabs are unavailable.</p>
        <section data-todo-preview-panel="ticketdetails"${project && !recovering ? ' hidden' : ''}>Details preview</section>
        <section data-todo-preview-panel="timesheet"${project && !recovering ? '' : ' hidden'}>Timesheet preview</section>
        <section data-todo-preview-panel="files" hidden>Files preview</section>
        <ol data-library-zone="parked" data-todo-generic-region="parked">${files}${project || recovering ? details : ''}${recovering ? timesheet : ''}</ol>
        <input name="tabWidgetsActive" type="hidden" data-todo-active-tab>
        </section>`;
    await page.setContent(project
        ? `<section data-project-layout data-endpoint="/fixture/layout">${editor}
            <button type="button" data-project-layout-save>Save project layout</button></section>`
        : `<form data-library-settings-form action="/fixture/settings" method="post">${editor}</form>`);
    await page.evaluate(() => {
        window.requests = [];
        window.fetch = (_url, request) => {
            window.requests.push(request.body);
            return Promise.resolve(new Response('{"saved":true}'));
        };
    });
    await page.addScriptTag({ path: layoutAdapter });
    if (project) await page.addScriptTag({ path: projectAdapter });
    return page;
}

function ids(page, selector) {
    return page.locator(selector).evaluateAll((items) => items.map((item) => item.dataset.widgetId));
}

test('restoring an instance tab keeps order, form inputs, and keyboard focus', async (context) => {
    const page = await openEditor(context, false);
    await page.getByRole('button', { name: 'Show Files' }).press('Enter');
    assert.deepEqual(await ids(page, visible), ['ticketdetails', 'timesheet', 'files']);
    assert.deepEqual(await ids(page, parked), []);
    assert.equal(await page.locator(visible + '[data-widget-id="files"]').getAttribute('aria-label'), null);
    assert.equal(await page.evaluate(() => document.activeElement.getAttribute('aria-label')), 'Hide Files');
    assert.equal(await page.locator(active).getAttribute('data-todo-preview-panel'), 'ticketdetails');
    assert.deepEqual(await page.locator('form').evaluate((form) => new FormData(form).getAll('tabEnabled[]')),
        ['ticketdetails', 'timesheet', 'files']);

    await page.locator(visible + '[data-widget-id="files"] .lt-library-widget__label').click();
    assert.equal(await page.locator(active).getAttribute('data-todo-preview-panel'), 'files');
    await page.getByRole('button', { name: 'Hide Files' }).press('Enter');
    assert.deepEqual(await ids(page, parked), ['files']);
    assert.equal(await page.locator(active).getAttribute('data-todo-preview-panel'), 'ticketdetails');
    assert.deepEqual(await ids(page, '[data-widget-kind="tabs"][aria-current="true"]'), ['ticketdetails']);
    assert.deepEqual(await ids(page, '[data-widget-kind="tabs"].is-preview-active'), ['ticketdetails']);
    assert.deepEqual(await page.locator('form').evaluate((form) => new FormData(form).getAll('tabEnabled[]')),
        ['ticketdetails', 'timesheet']);
});

test('project drag restoration and parking keep a visible preview and the saved payload', async (context) => {
    const page = await openEditor(context, true);
    await page.getByRole('button', { name: 'Hide Timesheet' }).press('Enter');
    assert.deepEqual(await ids(page, visible), ['timesheet']);

    async function drag(item, destination) {
        const dataTransfer = await page.evaluateHandle(() => new DataTransfer());
        const dragged = await item.elementHandle();
        await dragged.dispatchEvent('dragstart', { dataTransfer });
        await destination.dispatchEvent('dragover', { dataTransfer });
        await dragged.dispatchEvent('dragend', { dataTransfer });
        await dragged.dispose();
        await dataTransfer.dispose();
    }
    await drag(page.locator(parked + '[data-widget-id="ticketdetails"]'), page.locator('[data-library-zone="tabs"]'));
    assert.deepEqual(await ids(page, visible), ['timesheet', 'ticketdetails']);
    await drag(page.locator(visible + '[data-widget-id="timesheet"]'), page.locator('[data-library-zone="parked"]'));
    assert.deepEqual(await ids(page, visible), ['ticketdetails']);
    assert.equal(await page.locator(active).getAttribute('data-todo-preview-panel'), 'ticketdetails');

    await page.getByRole('button', { name: 'Save project layout' }).press('Enter');
    const saved = await page.evaluate(() => JSON.parse(window.requests[0]));
    assert.deepEqual(saved.tabs, { order: ['ticketdetails', 'files', 'timesheet'], visible: ['ticketdetails'] });
});

test('recovery preview stays temporary until Details is explicitly restored', async (context) => {
    for (const project of [false, true]) {
        const page = await openEditor(context, project, true);
        assert.equal(await page.locator(active).getAttribute('data-todo-preview-panel'), 'ticketdetails');
        assert.ok(await page.locator('[data-todo-recovery-preview]').isVisible());

        if (project) {
            await page.getByRole('button', { name: 'Save project layout' }).press('Enter');
            assert.deepEqual(await page.evaluate(() => JSON.parse(window.requests[0]).tabs.visible), []);
        } else {
            assert.deepEqual(await page.locator('form').evaluate((form) => new FormData(form).getAll('tabEnabled[]')), []);
        }

        await page.getByRole('button', { name: 'Show Details' }).press('Enter');
        assert.ok(await page.locator('[data-todo-recovery-preview]').isHidden());
        assert.deepEqual(await ids(page, visible), ['ticketdetails']);

        if (project) {
            await page.locator('[data-project-layout-save]:enabled').waitFor();
            await page.getByRole('button', { name: 'Save project layout' }).press('Enter');
            assert.deepEqual(await page.evaluate(() => JSON.parse(window.requests[1]).tabs.visible), ['ticketdetails']);
        } else {
            assert.deepEqual(await page.locator('form').evaluate((form) => new FormData(form).getAll('tabEnabled[]')), ['ticketdetails']);
        }
    }
});
