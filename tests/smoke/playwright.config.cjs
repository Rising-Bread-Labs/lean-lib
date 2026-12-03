const { defineConfig } = require('@playwright/test');

module.exports = defineConfig({
    workers: 1,
    reporter: process.env.CI ? [['list', { printSteps: true }]] : undefined,
    timeout: 90_000,
    outputDir: process.env.LEANLIB_SMOKE_OUTPUT || 'test-results',
    use: {
        baseURL: process.env.LEANLIB_SMOKE_URL,
        browserName: 'chromium',
        launchOptions: {
            executablePath: process.env.LEANLIB_CHROMIUM_EXECUTABLE,
        },
    },
});
