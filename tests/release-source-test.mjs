import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { copyFileSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = mkdtempSync(join(tmpdir(), 'leanlib-release-source-'));
const selector = fileURLToPath(new URL('../scripts/select-release-source.sh', import.meta.url));

function command(executable, ...args) {
    return execFileSync(executable, args, { cwd: root, encoding: 'utf8' }).trim();
}

function commit(message) {
    command('git', 'add', '.');
    command('git', 'commit', '-qm', message);
    return command('git', 'rev-parse', 'HEAD');
}

function select(...args) {
    const result = spawnSync('bash', [selector, ...args], { cwd: root, encoding: 'utf8' });
    assert.ifError(result.error);
    return result;
}

try {
    command('git', 'init', '-q', '-b', 'trunk');
    command('git', 'config', 'user.name', 'Release Source Test');
    command('git', 'config', 'user.email', 'release-test@example.test');
    command('git', 'config', 'commit.gpgsign', 'false');
    command('git', 'config', 'tag.gpgsign', 'false');

    for (const directory of ['Assets', 'Controllers', 'Services', 'Templates', 'dist']) {
        mkdirSync(join(root, directory));
        writeFileSync(join(root, directory, 'marker'), 'reviewed\n');
    }
    for (const path of ['LICENSE', 'register.php', 'routes.php']) {
        writeFileSync(join(root, path), 'reviewed\n');
    }
    mkdirSync(join(root, 'scripts'));
    copyFileSync(new URL('../scripts/package-release.sh', import.meta.url), join(root, 'scripts', 'package-release.sh'));
    writeFileSync(join(root, 'composer.json'), '{"version":"2.3.4"}\n');
    const approved = commit('Approve release source');
    command('git', 'tag', '-am', 'Candidate tag', 'candidate');
    const tagObject = command('git', 'rev-parse', 'candidate');
    command('git', 'switch', '-qc', 'unmerged');
    writeFileSync(join(root, 'Assets', 'marker'), 'unmerged\n');
    const unmerged = commit('Unmerged changes');

    command('git', 'switch', '-q', 'trunk');
    writeFileSync(join(root, 'Assets', 'marker'), 'later change\n');
    const later = commit('Unrelated changes after release review');

    for (const invalid of [approved.slice(0, 12), 'trunk', 'candidate', tagObject, unmerged, '0'.repeat(40)]) {
        const result = select(invalid);
        assert.equal(result.status, 1, result.stderr);
        assert.match(result.stderr, /full release candidate commit SHA|must be a commit in the history/);
        assert.equal(command('git', 'rev-parse', 'HEAD'), later);
    }
    const byDefault = select();
    assert.equal(byDefault.status, 0, byDefault.stderr);
    assert.equal(byDefault.stdout.trim(), later);

    const selected = select(approved);
    assert.equal(selected.status, 0, selected.stderr);
    assert.equal(selected.stdout.trim(), approved);
    assert.equal(command('git', 'rev-parse', 'HEAD'), approved);
    assert.equal(command('git', 'rev-parse', 'trunk'), later);
    assert.equal(readFileSync(join(root, 'Assets', 'marker'), 'utf8'), 'reviewed\n');

    command('bash', 'scripts/package-release.sh', '2.3.4', 'candidate.tar.gz');
    assert.equal(command('tar', '-xOzf', 'candidate.tar.gz', 'LeanLib/Assets/marker'), 'reviewed');
} finally {
    rmSync(root, { recursive: true, force: true });
}

console.log('Release source checks passed.');
