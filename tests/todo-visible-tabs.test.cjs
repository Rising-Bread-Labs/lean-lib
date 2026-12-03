const assert = require('node:assert/strict');
const { after, before, test } = require('node:test');
const { chromium } = require('playwright');

const adapter = require.resolve('../dist/todo-layout.js');
const details = `
    <div id="ticketdetails">
        <form class="formModal">
            <div class="row">
                <div class="col-md-9"><div class="row marginBottom"><div class="col-md-12">
                    <div class="form-group"><input name="headline"></div>
                </div></div></div>
                <div class="col-md-3"></div>
            </div>
        </form>
    </div>`;

let browser;
before(async () => {
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_EXECUTABLE || undefined });
});
after(async () => {
    if (browser) await browser.close();
});

async function applyLayout(context, { order, headers, panels, active }) {
    const page = await browser.newPage();
    context.after(() => page.close());
    page.setDefaultTimeout(4000);
    const header = (id) => `<li${id === active ? ' class="ui-tabs-active"' : ''}><a href="#${id}">${id}</a></li>`;
    const panel = (id) => id === 'ticketdetails' ? details : `<div id="${id}">${id}</div>`;
    const config = JSON.stringify({ tabs: order, fields: { main: ['headline'] } });
    await page.setContent(`
        <div class="ticketTabs">
            <ul>
                ${headers.map(header).join('')}
                <li class="leantimelib-todo-layout-order" data-layout='${config}' hidden></li>
            </ul>
            ${panels.map(panel).join('')}
        </div>`);
    await page.evaluate(() => {
        window.jQuery = () => ({
            data: () => true,
            tabs: (operation, option, value) => {
                if (operation === 'option' && option === 'active') window.fixtureActiveIndex = value;
            },
        });
    });
    await page.addScriptTag({ path: adapter });
    const modal = page.locator('.ticketTabs');
    await page.waitForFunction(() => document.querySelector('.ticketTabs').dataset.leantimelibLayoutApplied);

    return modal.evaluate((root) => ({
        headers: Array.from(root.querySelectorAll(':scope > ul > li:not([hidden]) > a'), (link) => link.hash.slice(1)),
        panels: Array.from(root.querySelectorAll(':scope > div[id]:not([hidden])'), (panel) => panel.id),
        activeIndex: window.fixtureActiveIndex,
        savedOrder: JSON.parse(root.querySelector('[data-layout]').dataset.layout).tabs,
    }));
}

test('a Timesheet-only layout falls back to Details for a readonly user', async (context) => {
    const order = ['timesheet'];
    assert.deepEqual(await applyLayout(context, {
        order,
        headers: ['files', 'ticketdetails'],
        panels: ['ticketdetails', 'files'],
        active: 'files',
    }), {
        headers: ['ticketdetails'],
        panels: ['ticketdetails'],
        activeIndex: 0,
        savedOrder: order,
    });
});

test('the first paired tab is the fallback if Details has no header', async (context) => {
    const order = ['header-only', 'panel-only'];
    assert.deepEqual(await applyLayout(context, {
        order,
        headers: ['header-only', 'files', 'timesheet'],
        panels: ['ticketdetails', 'timesheet', 'files', 'panel-only'],
        active: 'timesheet',
    }), {
        headers: ['files'],
        panels: ['files'],
        activeIndex: 0,
        savedOrder: order,
    });
});

test('available tabs keep their saved order and the current tab stays active', async (context) => {
    const order = ['unavailable', 'timesheet', 'ticketdetails', 'files'];
    assert.deepEqual(await applyLayout(context, {
        order,
        headers: ['ticketdetails', 'files', 'timesheet'],
        panels: ['ticketdetails', 'files', 'timesheet'],
        active: 'files',
    }), {
        headers: ['timesheet', 'ticketdetails', 'files'],
        panels: ['timesheet', 'ticketdetails', 'files'],
        activeIndex: 2,
        savedOrder: order,
    });
});

test('modals from separate mutation batches are all applied on the pending frame', async (context) => {
    const page = await browser.newPage();
    context.after(() => page.close());
    await page.setContent('<main></main>');
    await page.evaluate(() => {
        window.fixtureFrames = [];
        window.requestAnimationFrame = (callback) => window.fixtureFrames.push(callback);
    });
    await page.addScriptTag({ path: adapter });

    const modal = `
        <div class="ticketTabs">
            <ul>
                <li><a href="#ticketdetails">Details</a></li>
                <li class="leantimelib-todo-layout-order" data-layout='{"tabs":["ticketdetails"],"fields":{"main":["headline"]}}' hidden></li>
            </ul>
            ${details}
        </div>`;
    for (const id of ['first', 'second']) {
        await page.evaluate(({ id, modal }) => {
            document.querySelector('main').insertAdjacentHTML('beforeend', `<section id="${id}">${modal}</section>`);
        }, { id, modal });
    }

    const frames = await page.evaluate(() => {
        const callbacks = window.fixtureFrames.splice(0);
        callbacks.forEach((callback) => callback());
        return callbacks.length;
    });
    assert.equal(frames, 1);
    for (const id of ['first', 'second']) {
        const field = page.locator(`#${id} [data-leantimelib-field-zone="main"] input[name="headline"]`);
        assert.equal(await field.count(), 1, `${id} modal layout was applied`);
    }
});
