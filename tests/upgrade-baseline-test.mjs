import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const resolver = fileURLToPath(new URL('./smoke/upgrade/baseline.mjs', import.meta.url));
const release = (tag, flags = {}) => ({ tag_name: 'v' + tag, draft: false, prerelease: false, ...flags });
const releases = [
    release('0.3.0'), release('0.9.1'), release('0.8.0'),
    release('0.10.0'), release('0.10.1', { draft: true }),
    release('0.11.0', { prerelease: true }), release('0.10.2-rc.1'),
];

function run(args, input) {
    return spawnSync(process.execPath, [resolver, ...args], { input, encoding: 'utf8' });
}

function select(version, override = '') {
    return run(['select', version, override], JSON.stringify(releases));
}

assert.equal(select('0.12.0').stdout.trim(), '0.10.0');
assert.equal(select('0.10.0').stdout.trim(), '0.9.1');
assert.equal(select('0.10.0', '0.8.0').stdout.trim(), '0.8.0');
assert.equal(select('0.10.0', '0.10.0').stdout.trim(), '0.10.0');
assert.equal(select('0.3.0').status, 0);
assert.equal(select('0.3.0').stdout.trim(), '');
for (const override of ['0.10.0', '0.7.0', '0.11.0', 'v0.9.1']) {
    assert.equal(select('0.9.1', override).status, 1);
}

const directory = mkdtempSync(join(tmpdir(), 'leanlib-upgrade-baseline-'));
try {
    const filename = 'LeanLib-0.28.0.tar.gz';
    const archive = join(directory, filename);
    const checksum = join(directory, 'SHA256SUMS');
    const archiveData = 'published package fixture';
    const digest = createHash('sha256').update(archiveData).digest('hex');
    const verify = (version = '0.28.0') => run(['verify', version, archive]);

    writeFileSync(archive, archiveData);
    writeFileSync(checksum, `${digest}  ${filename}\n`);
    assert.equal(verify().status, 0);
    assert.match(verify('0.28.1').stderr, /Expected upgrade archive/);

    writeFileSync(archive, 'different archive');
    assert.match(verify().stderr, /checksum mismatch/);

    writeFileSync(checksum, `${digest}  ${filename}\n${digest}  ../another-file\n`);
    assert.match(verify().stderr, /Expected a SHA-256 checksum/);
} finally {
    rmSync(directory, { recursive: true, force: true });
}
