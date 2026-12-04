import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));
const documents = execFileSync('git', ['ls-files', '-z', '--', '*.md'], { cwd: root, encoding: 'utf8' })
    .split('\0')
    .filter(Boolean);

for (const document of documents) {
    const path = join(root, document);
    const prose = readFileSync(path, 'utf8').replace(/^(`{3,}|~{3,}).*\n[\s\S]*?^\1[ \t]*$/gm, '');
    for (const [, angleTarget, bareTarget] of prose.matchAll(/\[[^\]\n]*\]\((?:<([^>\n]+)>|([^\s)]+))/g)) {
        const target = angleTarget ?? bareTarget;
        if (/^(?:[a-z][a-z0-9+.-]*:|\/|#)/i.test(target)) continue;
        const file = decodeURIComponent(target.split(/[?#]/, 1)[0]);
        assert.ok(file && existsSync(join(dirname(path), file)), document + ' links to missing path ' + target);
    }
}
