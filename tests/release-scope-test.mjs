import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { copyFileSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { delimiter, join } from 'node:path';

const root = mkdtempSync(join(tmpdir(), 'leanlib-release-scope-'));
const script = join(root, 'scripts', 'check-release-scope.mjs');
const scopeFile = join(root, '.github', 'release-scope.json');
const repo = 'ExampleOrg/example';
const repoUrl = 'https://github.com/' + repo;
const version = '2.10.3';

function git(...args) {
    return execFileSync('git', args, { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
}

function commit(message) {
    git('commit', '--allow-empty', '-m', message);
    return git('rev-parse', 'HEAD');
}

function run(fixture, ...args) {
    const result = spawnSync(process.execPath, [script, ...args], {
        encoding: 'utf8',
        env: {
            ...process.env,
            PATH: join(root, 'bin') + delimiter + process.env.PATH,
            RELEASE_SCOPE_GH_FIXTURE: JSON.stringify(fixture),
        },
    });
    assert.ifError(result.error);
    return result;
}

function expectSuccess(fixture, ...args) {
    const result = run(fixture, ...args);
    assert.equal(result.status, 0, result.stderr);
}

function expectFailure(message, fixture, ...args) {
    const result = run(fixture, ...args);
    assert.equal(result.status, 1, result.stderr);
    assert.match(result.stderr, message);
}

try {
    for (const directory of ['scripts', 'bin', '.github']) mkdirSync(join(root, directory));
    copyFileSync(new URL('../scripts/check-release-scope.mjs', import.meta.url), script);
    writeFileSync(join(root, 'bin', 'gh'), `#!/usr/bin/env node
const assert = require('node:assert/strict');
const fixture = JSON.parse(process.env.RELEASE_SCOPE_GH_FIXTURE);
const args = process.argv.slice(2);
assert.ok(fixture, 'The offline check must not call gh');
if (args[0] === 'repo') {
    assert.deepEqual(args, ['repo', 'view', '--json', 'nameWithOwner,defaultBranchRef,url']);
    console.log(JSON.stringify(fixture.repo));
} else {
    assert.deepEqual(args, ['pr', 'view', args[2], '--repo', fixture.repo.nameWithOwner,
        '--json', 'number,state,baseRefName,mergeCommit,url']);
    assert.ok(fixture.prs[args[2]], 'Unknown fake PR ' + args[2]);
    console.log(JSON.stringify(fixture.prs[args[2]]));
}
`, { mode: 0o755 });

    git('init', '-b', 'trunk');
    git('config', 'user.name', 'Release Scope Test');
    git('config', 'user.email', 'release-test@example.test');
    git('config', 'commit.gpgsign', 'false');
    commit('Initial commit');
    git('switch', '-c', 'unmerged');
    const unmerged = commit('Unmerged change');
    git('switch', 'trunk');
    const first = commit('First accepted change');
    const second = commit('Second accepted change');

    const pr = (number, oid) => ({ number, mergeCommit: { oid }, state: 'MERGED', baseRefName: 'trunk', url: repoUrl + '/pull/' + number });
    const fixture = {
        repo: { nameWithOwner: repo, defaultBranchRef: { name: 'trunk' }, url: repoUrl },
        prs: { 12: pr(12, first), 48: pr(48, second) },
    };
    const record = (...args) => ['record', version, ...args];
    expectFailure(/ENOENT/, null, 'check', version);
    expectFailure(/SemVer/, null, 'record', 'v2.10.3', 'none', 'trunk');
    expectFailure(/Usage/, null, 'check', version, 'unexpected');
    for (const invalid of ['', '12,', '#12', '012', '0', '12, 12', '9007199254740992', 'None']) {
        expectFailure(/distinct PR numbers/, null, ...record(invalid, 'trunk'));
    }
    expectFailure(/not the repository default branch/, fixture, ...record('12', 'unmerged'));

    expectSuccess(fixture, ...record('48, 12', 'trunk'));
    const valid = {
        version,
        base: second,
        requiredPullRequests: [{ number: 12, mergeCommit: first }, { number: 48, mergeCommit: second }],
    };
    assert.deepEqual(JSON.parse(readFileSync(scopeFile, 'utf8')), valid);
    expectSuccess(null, 'check', version);
    expectFailure(/expected 2.10.4/, null, 'check', '2.10.4');

    for (const changes of [
        { state: 'OPEN' },
        { state: 'CLOSED' },
        { baseRefName: 'unmerged' },
        { mergeCommit: null },
        { mergeCommit: { oid: first.slice(0, 7) } },
        { url: 'https://github.com/ExampleOrg/other/pull/12' },
        { number: 48 },
    ]) {
        const invalid = { ...fixture, prs: { ...fixture.prs, 12: { ...fixture.prs[12], ...changes } } };
        expectFailure(/PR #12 must be merged into ExampleOrg\/example:trunk/, invalid, ...record('12', 'trunk'));
    }
    expectFailure(/PR #12 merge commit.*history/, { ...fixture, prs: { 12: pr(12, unmerged) } }, ...record('12', 'trunk'));
    assert.deepEqual(JSON.parse(readFileSync(scopeFile, 'utf8')), valid);

    git('add', '.github/release-scope.json');
    commit('Prepare release');
    expectSuccess(null, 'check', version);
    for (const invalid of [
        'not json',
        JSON.stringify([]),
        JSON.stringify({ ...valid, base: first.slice(0, 7) }),
        JSON.stringify({ ...valid, requiredPullRequests: null }),
        JSON.stringify({ ...valid, requiredPullRequests: [valid.requiredPullRequests[0], valid.requiredPullRequests[0]] }),
        JSON.stringify({ ...valid, requiredPullRequests: [{ number: '12', mergeCommit: first }] }),
    ]) {
        writeFileSync(scopeFile, invalid);
        expectFailure(/JSON|Invalid release scope/, null, 'check', version);
    }

    writeFileSync(scopeFile, JSON.stringify({ ...valid, base: unmerged }));
    expectFailure(/release base.*history/, null, 'check', version);
    writeFileSync(scopeFile, JSON.stringify({ ...valid, base: first }));
    expectFailure(/PR #48 merge commit.*history/, null, 'check', version);

    const current = git('rev-parse', 'HEAD');
    expectSuccess(null, ...record('none', 'trunk'));
    assert.deepEqual(JSON.parse(readFileSync(scopeFile, 'utf8')), { version, base: current, requiredPullRequests: [] });
    expectSuccess(null, 'check', version);
} finally {
    rmSync(root, { recursive: true, force: true });
}

console.log('Release scope checks passed.');
