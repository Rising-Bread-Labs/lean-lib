const path = require('node:path');
const { test, expect } = require('@playwright/test');

const adapter = path.resolve(__dirname, '../../dist/company-settings.js');

// Mirrors the Leantime 3.10.0 Company Settings form and tab structure.
const companyPage = `
    <div class="companyTabs">
        <ul>
            <li><a href="#details">Details</a></li>
            <li><a href="#apiKeys">API Keys</a></li>
            <li><a href="#integrations">Integrations</a></li>
        </ul>
        <div id="details">
            <div class="row">
                <div class="col-md-8">
                    <form method="post" action="/setting/editCompanySettings#details">
                        <input type="hidden" name="saveSettings" value="1">
                        <h4 class="widgettitle">Company profile</h4>
                        <input id="companyName" name="name" value="Fixture company">
                        <select name="language"><option value="en">English</option></select>
                        <h4 class="widgettitle">Default settings</h4>
                        <select name="messageFrequency"><option value="900">15 minutes</option></select>
                        <h4 class="widgettitle">Default notification types</h4>
                        <label><input type="checkbox" name="defaultNotificationEventTypes[]" value="tasks" checked> Tasks</label>
                        <label><input type="checkbox" name="defaultNotificationEventTypes[]" value="projects"> Projects</label>
                        <h4 class="widgettitle">Default notification relevance</h4>
                        <select name="defaultNotificationRelevance"><option value="assigned">Assigned</option></select>
                        <input id="saveBtn" type="submit" value="Save">
                    </form>
                </div>
                <div class="col-md-4">
                    <form method="post" action="/setting/editCompanySettings">
                        <input type="hidden" name="saveLogo" value="1">
                        <input type="file" name="file">
                    </form>
                </div>
            </div>
        </div>
        <div id="apiKeys">API key controls</div>
        <div id="integrations"></div>
        <div hidden data-company-widget-stash></div>
        <div data-leantimelib-company-layout></div>
    </div>
`;

async function applyLayout(page, widgets) {
    await page.setContent(companyPage);
    await page.locator('[data-leantimelib-company-layout]').evaluate((element, widgets) => {
        element.dataset.leantimelibCompanyLayout = JSON.stringify({
            tabs: ['details', 'apiKeys', 'integrations'],
            widgets,
        });
    }, widgets);
    await page.addScriptTag({ path: adapter });

    await page.locator('form:has([name="saveSettings"])').evaluate((form) => {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            form.dataset.submitted = JSON.stringify(Object.fromEntries(new FormData(form, event.submitter)));
        });
    });
}

const defaults = [
    'company.details.defaults',
    'company.details.notifications',
    'company.details.notificationRelevance',
];

const expectedForm = {
    saveSettings: '1',
    name: 'Updated company',
    language: 'en',
    messageFrequency: '900',
    'defaultNotificationEventTypes[]': 'tasks',
    defaultNotificationRelevance: 'assigned',
};

test('company controls and save button keep their native form after relocation', async ({ page }) => {
    await applyLayout(page, {
        details: { content: ['company.details.profile'] },
        apiKeys: { content: [...defaults, 'company.apiKeys'] },
        integrations: { content: ['company.details.save', 'company.logo'] },
    });

    await expect(page.locator('#apiKeys [name="messageFrequency"]')).toBeVisible();
    await expect(page.locator('#integrations [name="file"]')).toBeVisible();
    expect(await page.locator('[name="file"]').evaluate((input) => input.form.elements.namedItem('saveLogo').value)).toBe('1');
    await page.locator('#companyName').fill(expectedForm.name);
    await page.locator('#integrations #saveBtn').click();

    const form = page.locator('form:has([name="saveSettings"])');
    expect(JSON.parse(await form.getAttribute('data-submitted'))).toEqual(expectedForm);
});

test('saving visible company settings preserves parked native values', async ({ page }) => {
    await applyLayout(page, {
        details: { content: ['company.details.profile', 'company.details.save'] },
        apiKeys: { content: ['company.apiKeys'] },
    });

    await page.locator('#companyName').fill(expectedForm.name);
    await page.locator('#saveBtn').click();

    const form = page.locator('form:has([name="saveSettings"])');
    expect(JSON.parse(await form.getAttribute('data-submitted'))).toEqual(expectedForm);
    for (const id of defaults) {
        const widget = page.locator(`[data-company-live-widget="${id}"]`);
        await expect(widget).toHaveCount(1);
        await expect(widget).toBeHidden();
    }
    await expect(page.locator('[name="saveLogo"]')).toHaveCount(0);
});
