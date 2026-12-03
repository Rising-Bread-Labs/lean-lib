import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));
const scopeFile = new URL('../.github/release-scope.json', import.meta.url);
const stableVersion = /^(?:0|[1-9][0-9]*)(?:\.(?:0|[1-9][0-9]*)){2}$/;

function command(executable, ...args) {
    return execFileSync(executable, args, { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
}

function validCommit(commit) {
    return typeof commit === 'string' && commit.length === 40 && /^[0-9a-f]+$/.test(commit);
}

function validNumber(number) {
    return Number.isSafeInteger(number) && number > 0;
}

function hasKeys(value, ...keys) {
    return value !== null && typeof value === 'object' && !Array.isArray(value) &&
        Object.keys(value).length === keys.length && keys.every((key) => Object.hasOwn(value, key));
}

function parseRequirements(requirements) {
    if (requirements.trim() === 'none') return [];

    const entries = requirements.split(',').map((entry) => entry.trim());
    const numbers = entries.map(Number);
    if (entries.some((entry, index) => !validNumber(numbers[index]) || String(numbers[index]) !== entry) ||
        new Set(numbers).size !== numbers.length) {
        throw new Error('Specify distinct PR numbers separated by commas, or use none.');
    }
    return numbers.sort((first, second) => first - second);
}

function requireAncestor(commit, descendant, description) {
    try {
        if (command('git', 'cat-file', '-t', commit) === 'commit') {
            command('git', 'merge-base', '--is-ancestor', commit, descendant);
            return;
        }
    } catch {
        // Missing objects and unrelated history both fail the release prerequisite check.
    }
    throw new Error(`${description} (${commit}) must be a commit in ${descendant}'s history.`);
}

function record(version, requirements, defaultBranch) {
    const numbers = parseRequirements(requirements);
    if (command('git', 'check-ref-format', '--branch', defaultBranch) !== defaultBranch) {
        throw new Error('Provide the repository default branch name.');
    }
    const base = command('git', 'rev-parse', '--verify', 'HEAD^{commit}');
    let requiredPullRequests = [];
    if (numbers.length > 0) {
        const repository = JSON.parse(command('gh', 'repo', 'view', '--json', 'nameWithOwner,defaultBranchRef,url'));
        if (repository.defaultBranchRef?.name !== defaultBranch ||
            typeof repository.nameWithOwner !== 'string' || typeof repository.url !== 'string') {
            throw new Error(`${defaultBranch} is not the repository default branch.`);
        }

        requiredPullRequests = numbers.map((number) => {
            const pr = JSON.parse(command('gh', 'pr', 'view', String(number), '--repo', repository.nameWithOwner,
                '--json', 'number,state,baseRefName,mergeCommit,url'));
            const mergeCommit = pr.mergeCommit?.oid;
            if (pr.number !== number || pr.url !== `${repository.url}/pull/${number}` ||
                pr.state !== 'MERGED' || pr.baseRefName !== defaultBranch || !validCommit(mergeCommit)) {
                throw new Error(`PR #${number} must be merged into ${repository.nameWithOwner}:${defaultBranch}.`);
            }
            requireAncestor(mergeCommit, base, `PR #${number} merge commit`);
            return { number, mergeCommit };
        });
    }
    writeFileSync(scopeFile, JSON.stringify({ version, base, requiredPullRequests }, null, 2) + '\n');
}

function check(version) {
    const scope = JSON.parse(readFileSync(scopeFile, 'utf8'));
    if (!hasKeys(scope, 'version', 'base', 'requiredPullRequests') || !validCommit(scope.base) ||
        !Array.isArray(scope.requiredPullRequests) || scope.requiredPullRequests.some((pr) =>
            !hasKeys(pr, 'number', 'mergeCommit') || !validNumber(pr.number) || !validCommit(pr.mergeCommit)) ||
        new Set(scope.requiredPullRequests.map((pr) => pr.number)).size !== scope.requiredPullRequests.length) {
        throw new Error('Invalid release scope record.');
    }
    if (scope.version !== version) {
        throw new Error(`Release scope is for ${JSON.stringify(scope.version)}, expected ${version}.`);
    }
    requireAncestor(scope.base, 'HEAD', 'Recorded release base');
    for (const { number, mergeCommit } of scope.requiredPullRequests) {
        requireAncestor(mergeCommit, scope.base, `PR #${number} merge commit`);
    }
}

try {
    const [mode, version, requirements, defaultBranch] = process.argv.slice(2);
    if (!version || version !== version.trim() || !stableVersion.test(version)) {
        throw new Error('Specify a stable SemVer version (X.Y.Z).');
    }
    if (mode === 'record' && process.argv.length === 6) {
        record(version, requirements, defaultBranch);
    } else if (mode === 'check' && process.argv.length === 4) {
        check(version);
    } else {
        throw new Error('Usage: node scripts/check-release-scope.mjs record VERSION REQUIREMENTS DEFAULT_BRANCH | check VERSION');
    }
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
}
