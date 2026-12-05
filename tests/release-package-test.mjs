import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { chmodSync, copyFileSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const root = mkdtempSync(join(tmpdir(), 'leanlib-release-package-'));

function command(executable, ...args) {
    return execFileSync(executable, args, { cwd: root, encoding: 'utf8' }).trim();
}

try {
    command('git', 'init', '-q', '-b', 'trunk');
    command('git', 'config', 'user.name', 'Release Source Test');
    command('git', 'config', 'user.email', 'release-test@example.test');
    command('git', 'config', 'commit.gpgsign', 'false');
    for (const directory of ['Assets', 'Controllers', 'Services', 'Templates', 'dist']) {
        mkdirSync(join(root, directory));
        writeFileSync(join(root, directory, 'marker'), 'reviewed\n');
    }
    for (const path of ['LICENSE', 'register.php', 'routes.php']) {
        writeFileSync(join(root, path), 'reviewed\n');
    }
    mkdirSync(join(root, 'scripts'));
    copyFileSync(new URL('../scripts/package-release.sh', import.meta.url), join(root, 'scripts', 'package-release.sh'));
    copyFileSync(new URL('../scripts/set-release-version.mjs', import.meta.url), join(root, 'scripts', 'set-release-version.mjs'));
    writeFileSync(join(root, 'composer.json'), '{"version":"2.3.4"}\n');
    writeFileSync(join(root, 'dist', 'mix-manifest.json'), '{"app.js":"/app.js?mode=full&v=2.3.4#anchor"}\n');
    chmodSync(join(root, 'Assets', 'marker'), 0o755);
    command('git', 'add', '.');
    command('git', 'commit', '-qm', 'Release source');
    const source = command('git', 'rev-parse', 'HEAD');

    writeFileSync(join(root, 'Assets', 'marker'), 'uncommitted\n');
    writeFileSync(join(root, 'composer.json'), '{"version":"9.9.9"}\n');
    writeFileSync(join(root, 'dist', 'mix-manifest.json'), '{}\n');
    command('bash', 'scripts/package-release.sh', '2.3.4', 'candidate.tar.gz');
    assert.equal(command('tar', '-xOzf', 'candidate.tar.gz', 'LeanLib/Assets/marker'), 'reviewed');
    assert.equal(JSON.parse(command('tar', '-xOzf', 'candidate.tar.gz', 'LeanLib/composer.json')).version, '2.3.4');

    command('bash', 'scripts/package-release.sh', '--stamp', '2.4.0', 'stamped.tar.gz');
    command('bash', 'scripts/package-release.sh', '--stamp', '2.4.0', 'stamped-again.tar.gz');
    assert.deepEqual(readFileSync(join(root, 'stamped.tar.gz')), readFileSync(join(root, 'stamped-again.tar.gz')));
    assert.equal(command('git', 'rev-parse', 'HEAD'), source);
    assert.equal(readFileSync(join(root, 'composer.json'), 'utf8'), '{"version":"9.9.9"}\n');
    assert.equal(readFileSync(join(root, 'dist', 'mix-manifest.json'), 'utf8'), '{}\n');
    assert.equal(command('tar', '-xOzf', 'stamped.tar.gz', 'LeanLib/Assets/marker'), 'reviewed');
    assert.match(command('tar', '-tvzf', 'stamped.tar.gz', 'LeanLib/Assets/marker'), /^-rwxr-xr-x /);
    assert.equal(JSON.parse(command('tar', '-xOzf', 'stamped.tar.gz', 'LeanLib/composer.json')).version, '2.4.0');
    assert.deepEqual(JSON.parse(command('tar', '-xOzf', 'stamped.tar.gz', 'LeanLib/dist/mix-manifest.json')), {
        'app.js': '/app.js?mode=full&v=2.4.0#anchor',
    });
    assert.deepEqual(command('tar', '-tzf', 'stamped.tar.gz').split('\n').sort(),
        command('tar', '-tzf', 'candidate.tar.gz').split('\n').sort());

    const invalid = spawnSync('bash', ['scripts/package-release.sh', '--stamp', '2.3.3', 'stamped.tar.gz'], {
        cwd: root, encoding: 'utf8',
    });
    assert.ifError(invalid.error);
    assert.equal(invalid.status, 1, invalid.stderr);
    assert.match(invalid.stderr, /version must be greater than 2\.3\.4/);
    assert.deepEqual(readFileSync(join(root, 'stamped.tar.gz')), readFileSync(join(root, 'stamped-again.tar.gz')));
} finally {
    rmSync(root, { recursive: true, force: true });
}

console.log('Release package checks passed.');
