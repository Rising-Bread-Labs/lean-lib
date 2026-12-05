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
    return { number, merged: true, merge_commit_sha: commitSha, baseRef: 'trunk', baseRepo: repository, labels };
}

function invoke(args, fixture, environment = {}) {
    const result = spawnSync(process.execPath, [join(root, 'scripts/next-release-version.mjs'), ...args], {
        cwd: root,
        encoding: 'utf8',
        env: { ...process.env, PATH: join(root, 'bin') + delimiter + process.env.PATH,
            RELEASE_FIXTURE: JSON.stringify(fixture), ...environment },
    });
    assert.ifError(result.error);
    return result;
}

function resolve(release, pullRequests) {
    return invoke([], { release, pullRequests });
}

function checkEvent(name, event, pullRequests = {}, liveLabels = []) {
    const eventPath = join(root, 'event.json');
    writeFileSync(eventPath, JSON.stringify(event));
    return invoke(['--check-impact'], { pullRequests, liveLabels }, { GITHUB_EVENT_NAME: name, GITHUB_EVENT_PATH: eventPath });
}

function expectCheck(result, error) {
    if (error) {
        assert.equal(result.status, 1, result.stderr);
        assert.match(result.stderr, error);
    } else {
        assert.equal(result.status, 0, result.stderr);
    }
}

function queueMerge(number) {
    git('switch', '-qc', `pr-${number}`);
    const head = commit(`Changes in PR ${number}`);
    git('switch', '-q', 'trunk');
    git('merge', '--no-ff', '-qm', `Queued PR ${number}`, head);
    return { head, merge: git('rev-parse', 'HEAD') };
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
    if (endpoint === ${JSON.stringify(`repos/${repository}/pulls/17`)}) {
        console.log(JSON.stringify(fixture.liveLabels));
    } else {
        const [, commit] = new RegExp('/commits/([0-9a-f]{40})/pulls').exec(endpoint || '');
        for (const pr of fixture.pullRequests[commit] || []) console.log(JSON.stringify(pr));
    }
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
    expectFailure(/published release/, null, {});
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
    const plan = invoke(['--plan'], { release, pullRequests: {
        [docs]: [pr(10, docs, 'release:none')],
        [runtime]: [pr(11, runtime, 'release:patch')],
    } });
    assert.equal(plan.status, 0, plan.stderr);
    assert.deepEqual(JSON.parse(plan.stdout), { version: '0.28.1', baselineTag: 'v0.28.0' });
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
    expectFailure(/outside the history/, published('0.29.0'), {});
    writeFileSync(composer, '{"version":"1.0.0"}\n');
    const versionStamp = commit('Change the tracked package version');
    expectVersion('', published('0.28.1'), { [versionStamp]: [pr(14, versionStamp, 'release:none')] });
    git('tag', 'v1.0.0');
    const replacement = commit('Break an approved API');
    expectVersion('2.0.0', published('1.0.0'), { [replacement]: [pr(13, replacement, 'release:major')] });

    git('switch', '-qc', 'approved-release-source');
    const releasedSource = commit('Approve this exact commit for release');
    git('tag', '-am', 'Published side-parent release', 'v2.0.0');
    git('switch', '-q', 'trunk');
    const nextFix = commit('Fix the next release');
    git('merge', '--no-ff', '-qm', 'Merge release bookkeeping', releasedSource);
    const versionMerge = git('rev-parse', 'HEAD');
    expectVersion('2.0.1', published('2.0.0'), {
        [nextFix]: [pr(15, nextFix, 'release:patch')],
        [versionMerge]: [pr(16, versionMerge, 'release:none')],
    });

    const pullEvent = (names) => ({
        repository: { full_name: repository },
        pull_request: { number: 17, labels: names.map((name) => ({ name })) },
    });
    expectCheck(checkEvent('pull_request', pullEvent([]), {}, ['release:none', 'documentation']));
    expectCheck(checkEvent('pull_request', pullEvent(['release:none'])), /PR #17 needs exactly one/);
    expectCheck(checkEvent('pull_request', pullEvent(['release:patch']), {}, ['release:patch', 'release:minor']),
        /PR #17 needs exactly one/);

    const first = queueMerge(18);
    const second = queueMerge(19);
    const event = {
        repository: { full_name: repository, default_branch: 'trunk' },
        merge_group: { base_ref: 'refs/heads/trunk', base_sha: versionMerge, head_sha: second.merge },
    };
    const firstPull = { ...pr(18, null, 'release:patch'), merged: false, state: 'open', headSha: first.head };
    const secondPull = { ...pr(19, second.merge, 'release:none'), state: 'closed', headSha: second.head };
    const queued = { [first.head]: [firstPull], [second.head]: [secondPull] };
    expectCheck(checkEvent('merge_group', event, queued));
    expectCheck(checkEvent('merge_group', event, { ...queued, [first.head]: [{ ...firstPull, labels: [] }] }),
        /PR #18 needs exactly one/);
    expectCheck(checkEvent('merge_group', event, { ...queued, [second.head]: [{ ...secondPull, headSha: first.head }] }),
        /no unique pull request/);
    expectCheck(checkEvent('merge_group', { ...event, merge_group: { ...event.merge_group, head_sha: first.merge } }, queued),
        /checked-out commit does not match/);
} finally {
    rmSync(root, { recursive: true, force: true });
}

console.log('Automatic release version checks passed.');
