const { join } = require('node:path');
const smoke = require('../playwright.config.cjs');

module.exports = {
    ...smoke,
    testDir: __dirname,
    testMatch: 'rehearsal.cjs',
    outputDir: join(process.env.LEANLIB_SMOKE_OUTPUT || __dirname, 'test-results'),
};
