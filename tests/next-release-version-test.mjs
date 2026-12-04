import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { copyFileSync, mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { delimiter, join } from 'node:path';

const root = mkdtempSync(join(tmpdir(), 'leanlib-next-version-'));
const repository = 'Example/LeanLib';

function git(...args) {
    return execFileSync('git', args, { cwd: root, encoding: 'utf8' }).trim();
}

function commit(message) {
    git('add', 'composer.json');
    git('commit', '-qm', message, '--allow-empty');
    return git('rev-parse', 'HEAD');
}

function published(version) {
    return { tagName: 'v' + version, isDraft: false, isPrerelease: false };
}

function pr(number, commitSha, ...labels) {
    return { number, merge_commit_sha: commitSha, baseRef: 'trunk', baseRepo: repository, labels };
}

function resolve(release, pullRequests) {
    const result = spawnSync(process.execPath, [join(root, 'scripts/next-release-version.mjs')], {
        cwd: root,
        encoding: 'utf8',
        env: { ...process.env, PATH: join(root, 'bin') + delimiter + process.env.PATH,
            RELEASE_FIXTURE: JSON.stringify({ release, pullRequests }) },
    });
    assert.ifError(result.error);
    return result;
}

function expectVersion(expected, release, pullRequests) {
    const result = resolve(release, pullRequests);
    assert.equal(result.status, 0, result.stderr);
    assert.equal(result.stdout.trim(), expected);
}

function expectFailure(message, release, pullRequests) {
    const result = resolve(release, pullRequests);
    assert.equal(result.status, 1, result.stderr);
    assert.match(result.stderr, message);
    assert.equal(result.stdout, '');
}

try {
    mkdirSync(join(root, 'scripts'));
    mkdirSync(join(root, 'bin'));
    copyFileSync(new URL('../scripts/next-release-version.mjs', import.meta.url), join(root, 'scripts/next-release-version.mjs'));
    writeFileSync(join(root, 'bin/gh'), `#!/usr/bin/env node
const fixture = JSON.parse(process.env.RELEASE_FIXTURE);
const args = process.argv.slice(2);
if (args[0] === 'repo') {
    console.log(JSON.stringify({ nameWithOwner: ${JSON.stringify(repository)}, defaultBranchRef: { name: 'trunk' } }));
} else if (args[0] === 'release') {
    if (!fixture.release) {
        console.error('release not found');
        process.exit(1);
    }
    console.log(JSON.stringify(fixture.release));
} else {
    const endpoint = args.find((argument) => argument.startsWith('repos/'));
    const [, commit] = new RegExp('/commits/([0-9a-f]{40})/pulls').exec(endpoint || '');
    for (const pr of fixture.pullRequests[commit] || []) console.log(JSON.stringify(pr));
}
`, { mode: 0o755 });
    git('init', '-q', '-b', 'trunk');
    git('config', 'user.name', 'Release Version Test');
    git('config', 'user.email', 'release-test@example.test');
    git('config', 'commit.gpgsign', 'false');
    git('config', 'tag.gpgsign', 'false');
    const composer = join(root, 'composer.json');
    writeFileSync(composer, '{"version":"0.28.0"}\n');
    commit('Publish LeanLib');
    git('tag', '-am', 'Published release', 'v0.28.0');

    const release = published('0.28.0');
    expectVersion('', release, {});
    expectFailure(/first release/, null, {});
    expectFailure(/stable vX.Y.Z/, published('0.28.1-rc.1'), {});
    const docs = commit('Improve the docs');
    const runtime = commit('Improve runtime behavior');
    git('tag', 'v0.28.1');
    expectVersion('', release, {
        [docs]: [pr(10, docs, 'release:none')],
        [runtime]: [pr(11, runtime, 'release:none')],
    });
    expectVersion('0.28.1', release, {
        [docs]: [pr(10, docs, 'release:none')],
        [runtime]: [pr(11, runtime, 'release:patch', 'bug')],
    });
    expectVersion('0.29.0', release, {
        [docs]: [pr(10, docs, 'release:patch')],
        [runtime]: [pr(11, runtime, 'release:minor')],
    });
    expectVersion('0.29.0', release, {
        [docs]: [pr(10, docs, 'release:patch')],
        [runtime]: [pr(11, runtime, 'release:major')],
    });
    expectVersion('0.29.0', release, {
        [docs]: [pr(11, runtime, 'release:minor')],
        [runtime]: [pr(11, runtime, 'release:minor')],
    });
    for (const labels of [[], ['release:patch', 'release:minor'], ['release:unknown']]) {
        expectFailure(/PR #11 needs exactly one release impact label/, release, { [runtime]: [pr(11, runtime, ...labels)] });
    }
    expectFailure(new RegExp(runtime + ' has no unique merged pull request'), release, {});
    expectFailure(/no unique merged pull request/, release, {
        [runtime]: [{ ...pr(11, runtime, 'release:patch'), baseRef: 'feature' }],
    });
    expectFailure(/no unique merged pull request/, release, {
        [runtime]: [pr(11, runtime, 'release:patch'), pr(12, runtime, 'release:minor')],
    });

    git('switch', '-qc', 'other', 'v0.28.0');
    commit('Off-branch revision');
    git('tag', 'v0.29.0');
    git('switch', '-q', 'trunk');
    expectFailure(/outside the (?:first-parent )?history/, published('0.29.0'), {});
    writeFileSync(composer, '{"version":"1.0.0"}\n');
    commit('Prepare a version');
    expectFailure(/pending or mismatched version/, release, {});
    git('tag', 'v1.0.0');
    const replacement = commit('Break an approved API');
    expectVersion('2.0.0', published('1.0.0'), { [replacement]: [pr(13, replacement, 'release:major')] });

    git('switch', '-qc', 'release-branch');
    writeFileSync(composer, '{"version":"1.1.0"}\n');
    commit('Prepare an approved source for publishing');
    git('tag', '-am', 'Published side-parent release', 'v1.1.0');
    git('switch', '-q', 'trunk');
    const intervening = commit('Merge an unrelated PR while preparing the release');
    git('merge', '--no-ff', '-qm', 'Merge the version PR', 'release-branch');
    const releaseMerge = git('rev-parse', 'HEAD');
    const sideParentRelease = published('1.1.0');
    const remaining = {
        [intervening]: [pr(14, intervening, 'release:none')],
        [releaseMerge]: [pr(15, releaseMerge, 'release:none')],
    };
    // The published source already contains the breaking change and excludes the intervening PR.
    expectVersion('', sideParentRelease, remaining);
    expectVersion('1.1.1', sideParentRelease, {
        ...remaining,
        [intervening]: [pr(14, intervening, 'release:patch')],
    });
    const laterPatch = commit('Merge another fix after the version PR');
    expectVersion('1.1.1', sideParentRelease, {
        ...remaining,
        [laterPatch]: [pr(16, laterPatch, 'release:patch')],
    });
} finally {
    rmSync(root, { recursive: true, force: true });
}

console.log('Automatic release version checks passed.');
