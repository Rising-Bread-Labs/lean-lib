#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")"

probe_chromium() {
    timeout 20s node <<'NODE'
const { chromium } = require('playwright');

async function probe() {
    const browser = await chromium.launch({ timeout: 5_000 });
    try {
        const page = await browser.newPage();
        const title = 'LeanLib Chromium probe';
        await page.setContent('<title>' + title + '</title>', { timeout: 5_000 });
        if (await page.title() !== title) {
            throw new Error('Chromium did not render the probe document.');
        }
    } finally {
        await browser.close();
    }
}

probe().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
NODE
}

npx playwright install --only-shell chromium
if probe_chromium; then
    echo 'The runner can launch the pinned Chromium headless shell.'
else
    echo 'Installing Playwright browser dependencies before retrying the probe.'
    npx playwright install-deps chromium
    probe_chromium
fi
