const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { after, before, test } = require('node:test');
const { chromium } = require('playwright');

const origin = 'http://127.0.0.1:39918';
const project = '/projects/showProject/17';
const endpoint = '/LeanLib/projectIntegrations/17';
const adapter = readFileSync(require.resolve('../dist/project-integrations.js'), 'utf8');
const stylesheet = readFileSync(require.resolve('../dist/project-integrations.css'), 'utf8');
const layoutToggle = '[data-project-layout-toggle]';
const layoutSave = '[data-project-layout-save]';
const layoutReset = '[data-project-layout-reset]';
const orderToggle = '[data-project-integration-order-toggle]';
const orderSave = '[data-project-integration-order-save]';
const orderReset = '[data-project-integration-order-reset]';
const writeControls = [layoutToggle, layoutSave, layoutReset, orderToggle, orderSave, orderReset];

let browser;
before(async () => {
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_EXECUTABLE || undefined });
});
after(async () => {
    if (browser) await browser.close();
});

async function openProject(context, { hasSavedLayout = true, loadGate, loadStatus = 200, javaScriptEnabled = true } = {}) {
    const page = await browser.newPage({ javaScriptEnabled });
    context.after(() => page.close());
    page.setDefaultTimeout(3500);
    const writes = [];
    let resolveWrite;
    let resolveReload;
    await page.route('**/*', async (route) => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.origin !== origin) return route.abort();
        if (url.pathname === '/project-integrations.js') return route.fulfill({ contentType: 'text/javascript', body: adapter });
        if (url.pathname === '/project-integrations.css') return route.fulfill({ contentType: 'text/css', body: stylesheet });
        if (url.pathname === project) {
            if (resolveReload) {
                resolveReload(route);
                resolveReload = null;
                return;
            }
            return route.fulfill({ contentType: 'text/html', body: `
                <link rel="stylesheet" href="/project-integrations.css">
                <div class="projectTabs"><div id="integrations">
                    <form id="native-integration" action="${project}#integrations" method="post">
                        <input name="mattermostWebhookURL" aria-label="Mattermost webhook">
                        <button type="submit">Save native integration</button>
                    </form>
                </div></div>
                <script>
                    window.leantime = {appUrl: ${JSON.stringify(origin)}};
                    window.nativeIntegrationForm = document.querySelector('#native-integration');
                    window.nativeIntegrationForm.addEventListener('submit', (event) => {
                        event.preventDefault();
                        window.nativeSubmission = new FormData(event.target).get('mattermostWebhookURL');
                    });
                    window.integrationEvents = [];
                    document.addEventListener('leantimelib:integrations-loaded', (event) => {
                        window.integrationEvents.push([event.target.id, event.detail.projectId]);
                    });
                </script>
                <script src="/project-integrations.js"></script>` });
        }
        if (url.pathname === endpoint && request.method() === 'GET') {
            await loadGate;
            if (loadStatus !== 200) return route.fulfill({ status: loadStatus, json: { error: 'Fixture access denied' } });
            return route.fulfill({ json: { html: `
            <section data-project-layout data-endpoint="${endpoint}/todo-layout">
                <input type="checkbox" data-project-layout-toggle checked>
                <div data-project-layout-panel>
                    <div data-project-layout-status></div>
                    <ol data-library-zone="tabs"><li data-widget-kind="tabs" data-widget-id="ticketdetails"></li></ol>
                    <ol data-library-zone="parked"></ol>
                    <button data-project-layout-save>Save layout</button>
                    <button data-project-layout-reset ${hasSavedLayout ? '' : 'disabled'}>Reset layout</button>
                </div>
            </section>
            <section data-project-integration-order data-endpoint="${endpoint}/panel-order">
                <input type="checkbox" data-project-integration-order-toggle checked>
                <div data-project-integration-order-editor>
                    <div data-project-integration-order-status></div>
                    <ol data-project-integration-sorter><li data-project-integration-item="fixture"></li></ol>
                    <button data-project-integration-order-save>Save order</button>
                    <button data-project-integration-order-reset>Reset order</button>
                </div>
            </section>` } });
        }
        if (url.pathname.startsWith(endpoint + '/') && request.method() === 'POST') {
            writes.push({ path: url.pathname, body: request.postDataJSON() });
            if (resolveWrite) {
                resolveWrite(route);
                resolveWrite = null;
            }
            return;
        }
        return route.abort();
    });
    await page.goto(origin + project);
    const loaded = () => page.locator('#integrations[data-leantimelib-loaded="1"]').waitFor();
    if (!loadGate && javaScriptEnabled) await loaded();
    return {
        page,
        writes,
        loaded,
        nextWrite: () => new Promise((resolve) => { resolveWrite = resolve; }),
        holdReload: () => new Promise((resolve) => { resolveReload = resolve; }),
    };
}

test('native integrations remain visible with JavaScript disabled', async (context) => {
    const { page } = await openProject(context, { javaScriptEnabled: false });
    assert.equal(await page.getByRole('textbox', { name: 'Mattermost webhook' }).isVisible(), true);
});

for (const loadStatus of [200, 403]) {
    test(`native integration form survives loading and the Library's HTTP ${loadStatus} response`, { timeout: 10000 }, async (context) => {
        let releaseLoad;
        const loadGate = new Promise((resolve) => { releaseLoad = resolve; });
        const { page, loaded } = await openProject(context, { loadGate, loadStatus });
        try {
            await page.getByRole('status').filter({ hasText: 'Loading integrations from the Library' }).waitFor();
            await page.getByRole('textbox', { name: 'Mattermost webhook' }).fill('https://example.test/webhook');
        } finally {
            releaseLoad();
        }
        await loaded();

        const nativeForm = page.locator('#native-integration');
        assert.equal(await nativeForm.evaluate((form) => form === window.nativeIntegrationForm), true);
        assert.equal(await nativeForm.getAttribute('action'), `${project}#integrations`);
        await page.getByRole('button', { name: 'Save native integration' }).click();
        assert.equal(await page.evaluate(() => window.nativeSubmission), 'https://example.test/webhook');

        if (loadStatus === 200) {
            assert.equal(await page.locator('#integrations [data-project-layout]').count(), 1);
            assert.deepEqual(await page.evaluate(() => window.integrationEvents), [['integrations', '17']]);
        } else {
            assert.match(await page.getByRole('alert').textContent(), /HTTP 403/);
            assert.deepEqual(await page.evaluate(() => window.integrationEvents), []);
        }
    });
}

async function assertWritesLocked(page) {
    for (const selector of writeControls) {
        assert.equal(await page.locator(selector).isDisabled(), true, selector);
    }
}

test('a pending layout save disables both editors and restores control state on failure', { timeout: 10000 }, async (context) => {
    const { page, nextWrite, writes } = await openProject(context, { hasSavedLayout: false });
    const pending = nextWrite();
    await page.locator(layoutSave).press('Enter');
    const request = await pending;
    assert.equal(writes[0].body.reset, false);
    await assertWritesLocked(page);

    await page.evaluate(([toggle, save]) => {
        document.querySelector(toggle).click();
        document.querySelector(save).click();
    }, [layoutToggle, orderSave]);
    await request.fulfill({ status: 500, json: { error: 'Fixture could not save' } });
    await page.locator(layoutSave + ':enabled').waitFor();
    assert.equal(writes.length, 1);
    assert.equal(await page.locator(layoutToggle).isChecked(), true);
    assert.equal(await page.locator(layoutReset).isDisabled(), true);
    assert.equal(await page.locator(orderToggle).isEnabled(), true);
    assert.equal(await page.locator('[data-project-layout-status]').textContent(), 'Fixture could not save');

    const retry = nextWrite();
    await page.locator(layoutSave).click();
    await (await retry).fulfill({ json: { saved: true } });
    await page.locator(layoutReset + ':enabled').waitFor();
});

test('override reset rolls back its toggle on failure and keeps writes locked during reload', { timeout: 10000 }, async (context) => {
    const { page, nextWrite, holdReload, writes } = await openProject(context);
    const pendingOrder = nextWrite();
    await page.locator(orderToggle).uncheck();
    const orderRequest = await pendingOrder;
    assert.deepEqual(writes[0], { path: endpoint + '/panel-order', body: { order: ['fixture'], useDefault: true } });
    await assertWritesLocked(page);
    await orderRequest.fulfill({ status: 500, json: { error: 'Fixture could not reset' } });
    await page.locator(orderToggle + ':checked:enabled').waitFor();
    assert.equal(await page.locator('[data-project-integration-order-status]').textContent(), 'Fixture could not reset');

    const pendingLayout = nextWrite();
    await page.locator(layoutReset).click();
    const layoutRequest = await pendingLayout;
    assert.equal(writes[1].body.reset, true);
    const stateAtReload = page.waitForEvent('console', (message) => message.text().startsWith('Write controls at reload:'));
    await page.evaluate((selectors) => {
        window.addEventListener('beforeunload', () => {
            console.log('Write controls at reload:' + JSON.stringify(selectors.map((selector) => document.querySelector(selector).disabled)));
        }, { once: true });
    }, writeControls);
    const reload = holdReload();
    await layoutRequest.fulfill({ json: { saved: true, reset: true } });
    await reload;
    assert.equal((await stateAtReload).text(), 'Write controls at reload:' + JSON.stringify(writeControls.map(() => true)));
    assert.equal(writes.length, 2);
});
