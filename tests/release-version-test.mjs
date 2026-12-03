import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { copyFileSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const root = mkdtempSync(join(tmpdir(), 'leanlib-release-version-'));
const script = join(root, 'scripts', 'set-release-version.mjs');
const composer = join(root, 'composer.json');
const manifest = join(root, 'dist', 'mix-manifest.json');
const originalComposer = '{\r\n\t"name":"lean-lib",\r\n\t"version" : "0.27.1"\r\n}\r\n';
const originalManifest = '{\n    "app.js" : "/app.js?variant=full&v=0.27.1#anchor",\n    "/app.js":"/app.js?v=0.27.1&variant=full"\n}\n';

function run(...args) {
    const result = spawnSync(process.execPath, [script, ...args], { encoding: 'utf8' });
    assert.ifError(result.error);
    return result;
}

function expectSuccess(expected, ...args) {
    const result = run(...args);
    assert.equal(result.status, 0, result.stderr);
    assert.equal(result.stdout.trim(), expected);
}

try {
    mkdirSync(join(root, 'scripts'));
    mkdirSync(join(root, 'dist'));
    copyFileSync(new URL('../scripts/set-release-version.mjs', import.meta.url), script);
    writeFileSync(composer, originalComposer);
    writeFileSync(manifest, originalManifest);

    expectSuccess('0.27.1', '--check');
    for (const invalid of ['0.27.02', 'v0.27.2', '0.27.2-rc.1', '0.27.2+build', '0.27.2\n']) {
        assert.equal(run(invalid).status, 1);
    }
    assert.equal(run('--check', '0.27.2').status, 1);
    assert.equal(readFileSync(composer, 'utf8'), originalComposer);
    assert.equal(readFileSync(manifest, 'utf8'), originalManifest);

    const duplicateRevision = originalManifest.replace('v=0.27.1#anchor', 'v=0.27.1&v=0.27.1#anchor');
    writeFileSync(manifest, duplicateRevision);
    assert.equal(run('0.27.2').status, 1);
    assert.equal(readFileSync(composer, 'utf8'), originalComposer);
    assert.equal(readFileSync(manifest, 'utf8'), duplicateRevision);

    const driftedManifest = originalManifest.replace('v=0.27.1#anchor', 'v=0.27.0#anchor');
    writeFileSync(manifest, driftedManifest);
    assert.equal(run('--check').status, 1);
    expectSuccess('0.27.2', '0.27.2');
    assert.equal(run('0.27.2').status, 1);
    assert.equal(run('0.26.100').status, 1);
    expectSuccess('0.27.2', '--check', '0.27.2');
    assert.deepEqual(JSON.parse(readFileSync(composer, 'utf8')), { ...JSON.parse(originalComposer), version: '0.27.2' });
    assert.deepEqual(JSON.parse(readFileSync(manifest, 'utf8')), JSON.parse(originalManifest.replaceAll('v=0.27.1', 'v=0.27.2')));
} finally {
    rmSync(root, { recursive: true, force: true });
}

console.log('Release version checks passed.');
