import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));
const stableTag = /^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$/;
const labels = ['release:none', 'release:patch', 'release:minor', 'release:major'];

function command(executable, ...args) {
    return execFileSync(executable, args, { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
}

function releaseBaseline(repository) {
    let release;
    try {
        release = JSON.parse(command('gh', 'release', 'view', '--repo', repository,
            '--json', 'tagName,isDraft,isPrerelease'));
    } catch (error) {
        const explanation = error.stderr?.trim() || error.message;
        throw new Error(`Could not read the published release. Check GitHub access or supply an explicit version for the first release.\n${explanation}`);
    }
    const version = stableTag.exec(release.tagName);
    if (!version || release.isDraft !== false || release.isPrerelease !== false) {
        throw new Error('Automatic version selection needs a published stable vX.Y.Z release. Supply an explicit version for the first release.');
    }

    const releaseCommit = command('git', 'rev-parse', '--verify', `refs/tags/${release.tagName}^{commit}`);
    try {
        command('git', 'merge-base', '--is-ancestor', releaseCommit, 'HEAD');
    } catch (error) {
        if (error.status !== 1) throw error;
        throw new Error(`Published release ${release.tagName} is outside the history of this checkout.`);
    }
    const composer = JSON.parse(command('git', 'show', 'HEAD:composer.json'));
    if (composer.version !== release.tagName.slice(1)) {
        throw new Error(`Composer specifies ${composer.version} and the published release is ${release.tagName}. Resolve the pending or mismatched version before automatic preparation.`);
    }

    // Walk default-branch merges and exclude every commit already in the published source.
    const commits = command('git', 'rev-list', '--first-parent', `${releaseCommit}..HEAD`).split('\n').filter(Boolean);
    return { version: version.slice(1).map(BigInt), commits };
}

function mergedPullRequest(repository, commit, releaseCommits) {
    const rows = command('gh', 'api', '--paginate',
        `repos/${repository.nameWithOwner}/commits/${commit}/pulls?per_page=100`, '--jq',
        '.[] | select(.merged_at) | {number, merge_commit_sha, baseRef: .base.ref, baseRepo: .base.repo.full_name, labels: [.labels[].name]}');
    const merged = rows.split('\n').filter(Boolean).map((row) => JSON.parse(row)).filter((pr) =>
        releaseCommits.has(pr.merge_commit_sha) && pr.baseRef === repository.defaultBranchRef.name &&
        pr.baseRepo === repository.nameWithOwner);
    const exact = merged.filter((pr) => pr.merge_commit_sha === commit);
    const matches = exact.length > 0 ? exact : merged;
    if (matches.length !== 1) {
        throw new Error(`Commit ${commit} has no unique merged pull request in the release range. Review its release impact and supply an explicit version if needed.`);
    }
    return matches[0];
}

function nextVersion() {
    const repository = JSON.parse(command('gh', 'repo', 'view', '--json', 'nameWithOwner,defaultBranchRef'));
    const { version, commits } = releaseBaseline(repository.nameWithOwner);
    const releaseCommits = new Set(commits);
    let impact = 0;

    for (const commit of commits) {
        const pr = mergedPullRequest(repository, commit, releaseCommits);
        const assigned = pr.labels.filter((name) => name.startsWith('release:'));
        if (assigned.length !== 1 || !labels.includes(assigned[0])) {
            throw new Error(`PR #${pr.number} needs exactly one release impact label (${labels.join(', ')}).`);
        }
        impact = Math.max(impact, labels.indexOf(assigned[0]));
    }

    const [major, minor, patch] = version;
    if (impact === 0) return '';
    if (impact === 3 && major > 0n) return `${major + 1n}.0.0`;
    if (impact >= 2) return `${major}.${minor + 1n}.0`;
    return `${major}.${minor}.${patch + 1n}`;
}

try {
    if (process.argv.length !== 2) {
        throw new Error('Usage: node scripts/next-release-version.mjs');
    }
    console.log(nextVersion());
} catch (error) {
    console.error(error.stderr?.trim() || error.message);
    process.exitCode = 1;
}
