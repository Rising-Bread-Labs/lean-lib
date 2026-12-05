import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));
const stableTag = /^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$/;
const commitSha = /^[0-9a-f]{40}$/;
const labels = ['release:none', 'release:patch', 'release:minor', 'release:major'];

function command(executable, ...args) {
    return execFileSync(executable, args, { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
}

function requireAncestor(base, head, message) {
    try {
        command('git', 'merge-base', '--is-ancestor', base, head);
    } catch {
        throw new Error(message);
    }
}

function lines(output) {
    return output ? output.split('\n') : [];
}

function releaseBaseline(repository) {
    let release;
    try {
        release = JSON.parse(command('gh', 'release', 'view', '--repo', repository,
            '--json', 'tagName,isDraft,isPrerelease'));
    } catch (error) {
        const explanation = error.stderr?.trim() || error.message;
        throw new Error(`Could not read the published release. Check GitHub access and the release baseline.\n${explanation}`);
    }
    const version = stableTag.exec(release.tagName);
    if (!version || release.isDraft !== false || release.isPrerelease !== false) {
        throw new Error('Automatic version selection needs a published stable vX.Y.Z release.');
    }

    const releaseCommit = command('git', 'rev-parse', '--verify', `refs/tags/${release.tagName}^{commit}`);
    requireAncestor(releaseCommit, 'HEAD', `Published release ${release.tagName} is outside the history of this checkout.`);
    const commits = lines(command('git', 'rev-list', '--first-parent', `${releaseCommit}..HEAD`));
    return { version: version.slice(1).map(BigInt), baselineTag: release.tagName, commits };
}

function associatedPullRequests(repository, commit) {
    const rows = command('gh', 'api', '--paginate',
        `repos/${repository.nameWithOwner}/commits/${commit}/pulls?per_page=100`, '--jq',
        '.[] | {number, state, merged: (.merged_at != null), merge_commit_sha, headSha: .head.sha, baseRef: .base.ref, baseRepo: .base.repo.full_name, labels: [.labels[].name]}');
    return lines(rows).map((row) => JSON.parse(row)).filter((pr) =>
        pr.baseRef === repository.defaultBranchRef.name && pr.baseRepo === repository.nameWithOwner);
}

function mergedPullRequest(repository, commit, releaseCommits) {
    const merged = associatedPullRequests(repository, commit).filter((pr) => pr.merged && releaseCommits.has(pr.merge_commit_sha));
    const exact = merged.filter((pr) => pr.merge_commit_sha === commit);
    const matches = exact.length > 0 ? exact : merged;
    if (matches.length !== 1) {
        throw new Error(`Commit ${commit} has no unique merged pull request in the release range. Review the published baseline and the merge history.`);
    }
    return matches[0];
}

function releaseImpact(pullRequest) {
    const assigned = pullRequest.labels.filter((name) => name.startsWith('release:'));
    if (assigned.length !== 1 || !labels.includes(assigned[0])) {
        throw new Error(`PR #${pullRequest.number} needs exactly one release impact label (${labels.join(', ')}).`);
    }
    return labels.indexOf(assigned[0]);
}

function checkImpact() {
    const event = JSON.parse(readFileSync(process.env.GITHUB_EVENT_PATH, 'utf8'));
    if (process.env.GITHUB_EVENT_NAME === 'pull_request') {
        const { number } = event.pull_request;
        const assigned = JSON.parse(command('gh', 'api', `repos/${event.repository.full_name}/pulls/${number}`,
            '--jq', '[.labels[].name]'));
        releaseImpact({ number, labels: assigned });
        return;
    }
    if (process.env.GITHUB_EVENT_NAME !== 'merge_group') {
        throw new Error('Check release impact from a pull request or merge queue event.');
    }

    const repository = { nameWithOwner: event.repository.full_name, defaultBranchRef: { name: event.repository.default_branch } };
    const group = event.merge_group;
    if (group.base_ref !== `refs/heads/${repository.defaultBranchRef.name}`) return;
    const { base_sha: base, head_sha: head } = group;
    if (!commitSha.test(base) || !commitSha.test(head) || command('git', 'rev-parse', 'HEAD') !== head) {
        throw new Error('The checked-out commit does not match the merge queue event.');
    }
    requireAncestor(base, head, 'The merge queue base is outside the checked-out history.');
    const commits = lines(command('git', 'rev-list', '--parents', '--first-parent', `${base}..${head}`));
    if (commits.length === 0) throw new Error('The merge queue contains no pull request commits.');
    for (const entry of commits) {
        const [commit, , pullHead, ...otherParents] = entry.split(' ');
        if (!pullHead || otherParents.length > 0) {
            throw new Error(`Queued commit ${commit} must be a two-parent pull request merge.`);
        }
        const candidates = associatedPullRequests(repository, pullHead).filter((pr) =>
            pr.headSha === pullHead && (pr.state === 'open' || (pr.merged && pr.merge_commit_sha === commit)));
        if (candidates.length !== 1) {
            throw new Error(`Queued commit ${commit} has no unique pull request for head ${pullHead}.`);
        }
        releaseImpact(candidates[0]);
    }
}

function releasePlan() {
    const repository = JSON.parse(command('gh', 'repo', 'view', '--json', 'nameWithOwner,defaultBranchRef'));
    const { version, baselineTag, commits } = releaseBaseline(repository.nameWithOwner);
    const releaseCommits = new Set(commits);
    let impact = 0;

    for (const commit of commits) {
        impact = Math.max(impact, releaseImpact(mergedPullRequest(repository, commit, releaseCommits)));
    }

    const [major, minor, patch] = version;
    let next = '';
    if (impact === 3 && major > 0n) next = `${major + 1n}.0.0`;
    else if (impact >= 2) next = `${major}.${minor + 1n}.0`;
    else if (impact === 1) next = `${major}.${minor}.${patch + 1n}`;

    return { version: next, baselineTag };
}

try {
    const args = process.argv.slice(2);
    if (args.length === 0) console.log(releasePlan().version);
    else if (args.length === 1 && args[0] === '--plan') console.log(JSON.stringify(releasePlan()));
    else if (args.length === 1 && args[0] === '--check-impact') checkImpact();
    else throw new Error('Usage: node scripts/next-release-version.mjs [--plan|--check-impact]');
} catch (error) {
    console.error(error.stderr?.trim() || error.message);
    process.exitCode = 1;
}
