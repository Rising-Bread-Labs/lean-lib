const assert = require('node:assert/strict');
const { after, before, test } = require('node:test');
const { chromium } = require('playwright');

const settings = 'http://127.0.0.1:11235/LeanLib/settings';
const asset = require.resolve('../dist/library-settings.js');
const settingsPage = `<!doctype html>
    <form data-library-settings-form method="post" action="${settings}">
        <input type="hidden" name="_token" value="fixture-token">
        <input type="checkbox" name="fastOnboarding" value="1" aria-label="Fast onboarding">
        <fieldset data-library-workspace>
            <button type="button" data-layout-reset-preview>Reset layout</button>
            <button type="button" disabled>Unavailable option</button>
        </fieldset>
        <p data-autosave-status role="status"></p>
    </form>`;

let browser;
before(async () => {
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_EXECUTABLE || undefined });
});
after(async () => {
    if (browser) await browser.close();
});

async function openSettings(context) {
    const page = await browser.newPage();
    context.after(() => page.close());
    page.setDefaultTimeout(4000);
    await page.clock.install();
    await page.addInitScript(() => {
        window.saves = [];
        window.fetch = (_url, { body }) => new Promise((resolve) => {
            window.saves.push({
                form: Object.fromEntries(body),
                respond: (status, payload) => resolve(new Response(JSON.stringify(payload), { status })),
            });
        });
    });
    await page.route(settings, (route) => route.fulfill({ contentType: 'text/html', body: settingsPage }));
    await page.goto(settings);
    await page.addScriptTag({ path: asset });
    return {
        page,
        preference: page.getByRole('checkbox', { name: 'Fast onboarding' }),
        reset: page.getByRole('button', { name: 'Reset layout' }),
    };
}

function requests(page) {
    return page.evaluate(() => window.saves.map(({ form }) => form));
}

function respond(page, index, status, payload) {
    return page.evaluate(({ index, status, payload }) => window.saves[index].respond(status, payload), { index, status, payload });
}

test('reset waits for the active save and discards queued autosaves', async (context) => {
    const { page, preference, reset } = await openSettings(context);
    await preference.check();
    await page.clock.fastForward(500);
    assert.deepEqual(await requests(page), [
        { _token: 'fixture-token', fastOnboarding: '1' },
    ]);

    await preference.uncheck();
    await page.clock.fastForward(500);
    await reset.click();
    assert.equal(await preference.isDisabled(), true);
    assert.equal(await reset.isDisabled(), true);
    await page.clock.fastForward(1000);
    assert.equal((await requests(page)).length, 1);

    await respond(page, 0, 200, { saved: true });
    await page.waitForFunction(() => window.saves.length === 2);
    await page.clock.fastForward(1000);
    assert.deepEqual(await requests(page), [
        { _token: 'fixture-token', fastOnboarding: '1' },
        { _token: 'fixture-token', resetLayout: '1' },
    ]);

    const reload = page.waitForEvent('framenavigated');
    await respond(page, 1, 200, { saved: true, reset: true });
    await reload;
});

test('a failed reset unlocks editing and restores autosave', async (context) => {
    const { page, preference, reset } = await openSettings(context);
    await preference.check();
    await page.clock.fastForward(500);
    await respond(page, 0, 200, { saved: true });
    await page.waitForFunction(() => document.querySelector('[data-autosave-status]').dataset.saveState === 'saved');

    await reset.click();
    assert.equal(await preference.isDisabled(), true);
    await respond(page, 1, 500, { error: 'Fixture reset failed.' });
    await page.waitForFunction(() => document.querySelector('[data-autosave-status]').dataset.saveState === 'error');

    assert.equal(await reset.isEnabled(), true);
    assert.equal(await page.getByRole('button', { name: 'Unavailable option' }).isDisabled(), true);
    await page.clock.fastForward(500);
    assert.equal((await requests(page)).length, 2);
    await preference.uncheck();
    await page.clock.fastForward(500);
    assert.deepEqual(await requests(page), [
        { _token: 'fixture-token', fastOnboarding: '1' },
        { _token: 'fixture-token', resetLayout: '1' },
        { _token: 'fixture-token' },
    ]);
    await respond(page, 2, 200, { saved: true });
});

test('a failed reset resumes an autosave that was still debounced', async (context) => {
    const { page } = await openSettings(context);
    await page.evaluate(() => {
        document.querySelector('[name="fastOnboarding"]').click();
        document.querySelector('[data-layout-reset-preview]').click();
    });
    await page.clock.fastForward(500);
    assert.deepEqual(await requests(page), [{ _token: 'fixture-token', resetLayout: '1' }]);

    await respond(page, 0, 500, { error: 'Fixture reset failed.' });
    await page.waitForFunction(() => document.querySelector('[data-autosave-status]').dataset.saveState === 'error');
    await page.clock.fastForward(500);
    assert.deepEqual(await requests(page), [
        { _token: 'fixture-token', resetLayout: '1' },
        { _token: 'fixture-token', fastOnboarding: '1' },
    ]);
    await respond(page, 1, 200, { saved: true });
});

test('a failed reset resumes an autosave that was queued behind an active save', async (context) => {
    const { page, preference, reset } = await openSettings(context);
    await preference.check();
    await page.clock.fastForward(500);
    await preference.uncheck();
    await page.clock.fastForward(500);
    await reset.click();
    assert.deepEqual(await requests(page), [{ _token: 'fixture-token', fastOnboarding: '1' }]);

    await respond(page, 0, 200, { saved: true });
    await page.waitForFunction(() => window.saves.length === 2);
    await respond(page, 1, 500, { error: 'Fixture reset failed.' });
    await page.waitForFunction(() => document.querySelector('[data-autosave-status]').dataset.saveState === 'error');
    await page.clock.fastForward(500);
    assert.deepEqual(await requests(page), [
        { _token: 'fixture-token', fastOnboarding: '1' },
        { _token: 'fixture-token', resetLayout: '1' },
        { _token: 'fixture-token' },
    ]);
    await respond(page, 2, 200, { saved: true });
});
