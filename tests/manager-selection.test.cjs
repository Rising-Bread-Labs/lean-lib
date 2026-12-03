// Run with node --test tests/manager-selection.test.cjs and Playwright on NODE_PATH.
// Set CHROMIUM_EXECUTABLE to use an installed Chromium in place of Playwright's browser.
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { createServer } = require('node:http');
const { after, before, test } = require('node:test');
const { chromium } = require('playwright');

const managerPath = '/setting/editCompanySettings';
const script = readFileSync(require.resolve('../dist/library-settings.js'));
const folders = ['Alpha', 'Bravo', 'Charlie'];
let server;
let browser;
let origin;

function managerHtml(selected) {
    const links = folders.map((folder) => {
        const selectedClass = folder === selected ? ' is-selected' : '';
        const ariaCurrent = folder === selected ? ' aria-current="page"' : '';
        return `<a class="lt-library-manager__plugin${selectedClass}"${ariaCurrent} href="${managerPath}?libraryPlugin=${folder}#integrations">${folder}</a>`;
    });
    return `<!doctype html><meta charset="utf-8">
        <section id="integrations" data-library-manager>
            <nav>${links.join('')}</nav>
            <article class="lt-library-manager__detail" aria-live="polite">
                <h1>${selected}</h1><button>Manage ${selected}</button>
            </article>
        </section>
        <button id="outside">Outside manager</button>
        <script src="/library-settings.js"></script>`;
}

before(async () => {
    server = createServer((request, response) => {
        const url = new URL(request.url, 'http://localhost');
        if (url.pathname === '/library-settings.js') {
            response.writeHead(200, { 'Content-Type': 'text/javascript' }).end(script);
            return;
        }
        const folder = url.searchParams.get('libraryPlugin');
        response.writeHead(200, { 'Content-Type': 'text/html' }).end(managerHtml(folders.includes(folder) ? folder : 'Alpha'));
    });
    await new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(0, '127.0.0.1', resolve);
    });
    origin = `http://127.0.0.1:${server.address().port}`;
    browser = await chromium.launch({
        executablePath: process.env.CHROMIUM_EXECUTABLE || undefined,
    });
});

after(async () => {
    if (browser) await browser.close();
    if (server) await new Promise((resolve) => server.close(resolve));
});

function url(folder, hash = 'integrations') {
    const query = folder ? `?libraryPlugin=${folder}` : '';
    return `${origin}${managerPath}${query}#${hash}`;
}

function plugin(page, name) {
    return page.getByRole('link', { name, exact: true });
}

async function openManager(context, { folder, delaySelections = true, javaScriptEnabled = true } = {}) {
    const page = await browser.newPage({ javaScriptEnabled });
    context.after(() => page.close());
    page.setDefaultTimeout(3500);
    if (delaySelections) {
        await page.addInitScript(() => {
            window.selectionRequests = [];
            window.fetch = (url, options) => new Promise((resolve) => {
                // Let a stale request complete even after abort, as if the response had been buffered.
                window.selectionRequests.push({ url, signal: options.signal, resolve });
            });
        });
    }
    await page.goto(url(folder));
    return page;
}

async function waitForRequest(page, index, folder, hash) {
    await page.waitForFunction((requestIndex) => !!window.selectionRequests[requestIndex], index);
    assert.equal(await page.evaluate((requestIndex) => window.selectionRequests[requestIndex].url, index), url(folder, hash));
}

function completeSelection(page, index, folder) {
    return page.evaluate(async ({ index, html }) => {
        window.selectionRequests[index].resolve({ ok: true, text: async () => html });
        await new Promise(requestAnimationFrame);
    }, { index, html: managerHtml(folder) });
}

async function assertSelection(page, { folder, query = folder, hash = 'integrations', focus, busy = false }) {
    assert.equal(page.url(), url(query, hash));
    assert.equal(await page.locator('.lt-library-manager__detail h1').textContent(), folder);
    assert.deepEqual(await page.locator('.lt-library-manager__plugin[aria-current="page"]').allTextContents(), [folder]);
    assert.deepEqual(await page.locator('.lt-library-manager__plugin.is-selected').allTextContents(), [folder]);
    assert.equal(await page.locator('.lt-library-manager__detail').getAttribute('aria-busy'), busy ? 'true' : null);
    if (focus) assert.equal(await page.locator(':focus').textContent(), focus);
}

test('reselecting the displayed plugin cancels a pending selection', async (context) => {
    const page = await openManager(context, { folder: 'Alpha' });

    await plugin(page, 'Bravo').click();
    await waitForRequest(page, 0, 'Bravo');
    await plugin(page, 'Alpha').click();
    await completeSelection(page, 0, 'Bravo');

    await assertSelection(page, { folder: 'Alpha', focus: 'Alpha' });
    assert.equal(await page.evaluate(() => window.selectionRequests[0].signal?.aborted), true);
});

test('the latest keyboard selection keeps its link focus and ignores an older response', async (context) => {
    const page = await openManager(context, { folder: 'Alpha' });
    const detail = page.locator('.lt-library-manager__detail');
    await detail.evaluate((node) => { window.originalDetail = node; });

    await plugin(page, 'Bravo').press('Enter');
    await waitForRequest(page, 0, 'Bravo');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await waitForRequest(page, 1, 'Charlie');
    await completeSelection(page, 1, 'Charlie');
    await completeSelection(page, 0, 'Bravo');

    await assertSelection(page, { folder: 'Charlie', focus: 'Charlie' });
    assert.equal(await detail.evaluate((node) => node === window.originalDetail), true);
});

test('Back and Forward commit selection with details and recover displaced focus', async (context) => {
    const page = await openManager(context);

    await plugin(page, 'Bravo').click();
    await waitForRequest(page, 0, 'Bravo');
    await completeSelection(page, 0, 'Bravo');

    await page.goBack();
    await waitForRequest(page, 1);
    await page.getByRole('button', { name: 'Manage Bravo' }).focus();
    await assertSelection(page, { folder: 'Bravo', query: null, focus: 'Manage Bravo', busy: true });
    await completeSelection(page, 1, 'Alpha');
    await assertSelection(page, { folder: 'Alpha', query: null, focus: 'Alpha' });

    await page.goForward();
    await waitForRequest(page, 2, 'Bravo');
    await page.evaluate(() => history.replaceState(null, '', '#details'));
    await page.locator('#outside').focus();
    await assertSelection(page, { folder: 'Alpha', query: 'Bravo', hash: 'details', focus: 'Outside manager', busy: true });
    await completeSelection(page, 2, 'Bravo');
    await assertSelection(page, { folder: 'Bravo', hash: 'details', focus: 'Outside manager' });
});

test('the returned selection controls the active link when the server falls back', async (context) => {
    const page = await openManager(context, { folder: 'Bravo' });

    await plugin(page, 'Charlie').click();
    await waitForRequest(page, 0, 'Charlie');
    await completeSelection(page, 0, 'Alpha');

    await assertSelection(page, { folder: 'Alpha', query: 'Charlie' });
});

test('changing only a Company Settings tab does not fetch or commit a pending plugin', async (context) => {
    const page = await openManager(context, { folder: 'Alpha' });
    await page.evaluate(() => history.pushState(null, '', '#details'));
    await page.goBack();
    assert.equal(await page.evaluate(() => window.selectionRequests.length), 0);

    await plugin(page, 'Bravo').click();
    await waitForRequest(page, 0, 'Bravo');
    await page.evaluate(() => history.replaceState(null, '', '#details'));
    await completeSelection(page, 0, 'Bravo');

    await assertSelection(page, { folder: 'Alpha', hash: 'details' });
});

test('leaving the tab after a click keeps an outstanding history selection in sync', async (context) => {
    const page = await openManager(context, { folder: 'Alpha' });

    await plugin(page, 'Bravo').click();
    await waitForRequest(page, 0, 'Bravo');
    await completeSelection(page, 0, 'Bravo');
    await page.goBack();
    await waitForRequest(page, 1, 'Alpha');

    await plugin(page, 'Charlie').click();
    await waitForRequest(page, 2, 'Charlie');
    await page.evaluate(() => history.replaceState(null, '', '#details'));
    await completeSelection(page, 2, 'Charlie');
    await waitForRequest(page, 3, 'Alpha', 'details');
    await completeSelection(page, 3, 'Alpha');
    await completeSelection(page, 1, 'Alpha');

    await assertSelection(page, { folder: 'Alpha', hash: 'details' });
});

test('direct links and reload select on the server; failed enhanced clicks use normal navigation', async (context) => {
    const page = await openManager(context, { folder: 'Bravo' });
    await assertSelection(page, { folder: 'Bravo' });
    await page.reload();
    await assertSelection(page, { folder: 'Bravo' });

    await plugin(page, 'Charlie').click();
    await waitForRequest(page, 0, 'Charlie');
    const navigation = page.waitForEvent('domcontentloaded');
    await page.evaluate(() => setTimeout(() => window.selectionRequests[0].resolve({ ok: false }), 0));
    await navigation;
    await assertSelection(page, { folder: 'Charlie' });
});

test('plugin links navigate with JavaScript disabled', async (context) => {
    const page = await openManager(context, { delaySelections: false, javaScriptEnabled: false });

    await plugin(page, 'Bravo').click();
    await assertSelection(page, { folder: 'Bravo' });
    await page.goBack();
    await assertSelection(page, { folder: 'Alpha', query: null });
});
