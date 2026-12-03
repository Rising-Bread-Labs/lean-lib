import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));
const dist = join(root, 'dist');
const isRuntimeAsset = (name) => /\.(js|css)$/.test(name);

function listAssets(directory, matches) {
    return readdirSync(directory, { recursive: true })
        .filter((name) => matches(name) && statSync(join(directory, name)).isFile())
        .sort();
}

const sourceAssets = ['js', 'css'].flatMap((extension) => {
    const directory = join(root, 'Assets', extension);
    return listAssets(directory, (name) => name.endsWith('.' + extension))
        .map((name) => ({ name, path: join(directory, name) }));
});
const expected = sourceAssets.map(({ name }) => name).sort();
assert.deepEqual(listAssets(dist, isRuntimeAsset), expected, 'dist JS/CSS file set must match Assets/js and Assets/css');

for (const { name, path } of sourceAssets) {
    const source = readFileSync(path);
    const published = readFileSync(join(dist, name));
    assert.ok(source.equals(published), `dist/${name} differs from its source asset`);
}

const manifest = JSON.parse(readFileSync(join(dist, 'mix-manifest.json'), 'utf8'));
const aliases = expected.flatMap((name) => [name, '/' + name]).sort();
assert.deepEqual(Object.keys(manifest).filter(isRuntimeAsset).sort(), aliases, 'Mix manifest must include both aliases for every runtime asset');

for (const name of expected) {
    for (const alias of [name, '/' + name]) {
        const target = manifest[alias];
        assert.equal(typeof target, 'string', `Mix manifest alias ${alias} must point to an asset URL`);
        assert.equal(target.split(/[?#]/, 1)[0], '/' + name, `Mix manifest alias ${alias} must point to dist/${name}`);
    }
}

execFileSync(process.execPath, [join(root, 'scripts/set-release-version.mjs'), '--check'], { stdio: ['ignore', 'ignore', 'inherit'] });

console.log('Runtime asset parity checks passed.');
