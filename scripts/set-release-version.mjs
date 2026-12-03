import { readFileSync, writeFileSync } from 'node:fs';

const composerFile = new URL('../composer.json', import.meta.url);
const manifestFile = new URL('../dist/mix-manifest.json', import.meta.url);
const stableSemVer = /^(?:0|[1-9][0-9]*)(?:\.(?:0|[1-9][0-9]*)){2}$/;

function validateVersion(version, source) {
    if (typeof version !== 'string' || version !== version.trim() || !stableSemVer.test(version)) {
        throw new Error(`${source} must specify a stable SemVer version (X.Y.Z).`);
    }
    return version;
}

function increasesVersion(next, current) {
    const currentParts = current.split('.').map(BigInt);
    for (const [index, part] of next.split('.').entries()) {
        const value = BigInt(part);
        if (value !== currentParts[index]) return value > currentParts[index];
    }
    return false;
}

function setAssetVersion(target, version, alias, checkOnly) {
    if (typeof target !== 'string') throw new Error(`Mix manifest alias ${alias} must be an asset URL.`);

    const fragmentStart = target.indexOf('#');
    const queryEnd = fragmentStart < 0 ? target.length : fragmentStart;
    const queryStart = target.indexOf('?');
    const entries = queryStart >= 0 && queryStart < queryEnd ? target.slice(queryStart + 1, queryEnd).split('&') : [];
    const revision = entries.findIndex((part) => part === 'v' || part.startsWith('v='));
    if (revision < 0 || entries.slice(revision + 1).some((part) => part === 'v' || part.startsWith('v='))) {
        throw new Error(`Mix manifest alias ${alias} must have exactly one v= parameter.`);
    }
    const recorded = validateVersion(entries[revision].slice(2), `Mix manifest alias ${alias}`);
    if (recorded === version) return target;
    if (checkOnly) throw new Error(`Mix manifest alias ${alias} uses ${recorded}, expected ${version} from composer.json.`);

    entries[revision] = `v=${version}`;
    return target.slice(0, queryStart + 1) + entries.join('&') + target.slice(queryEnd);
}

function syncReleaseVersion(requested, checkOnly) {
    const composerSource = readFileSync(composerFile, 'utf8');
    const composer = JSON.parse(composerSource);
    const currentVersion = validateVersion(composer.version, 'composer.json');
    const version = requested === undefined ? currentVersion : validateVersion(requested, 'The release command');
    if (checkOnly && version !== currentVersion) {
        throw new Error(`composer.json uses ${currentVersion}, expected ${version}.`);
    }
    if (!checkOnly && !increasesVersion(version, currentVersion)) {
        throw new Error(`The release version must be greater than ${currentVersion}.`);
    }

    const manifestSource = readFileSync(manifestFile, 'utf8');
    const manifest = JSON.parse(manifestSource);
    if (manifest === null || typeof manifest !== 'object' || Array.isArray(manifest) || Object.keys(manifest).length === 0) {
        throw new Error('The Mix manifest must contain asset URLs.');
    }
    const assets = Object.fromEntries(Object.entries(manifest).map(([alias, target]) => [alias, setAssetVersion(target, version, alias, checkOnly)]));
    if (checkOnly) return version;

    writeFileSync(composerFile, JSON.stringify({ ...composer, version }, null, 2) + '\n');
    writeFileSync(manifestFile, JSON.stringify(assets, null, 2) + '\n');
    return version;
}

try {
    const args = process.argv.slice(2);
    const checkOnly = args[0] === '--check';
    if ((checkOnly && args.length > 2) || (!checkOnly && args.length !== 1)) {
        throw new Error('Usage: node scripts/set-release-version.mjs <X.Y.Z> | --check [X.Y.Z]');
    }
    console.log(syncReleaseVersion(args[checkOnly ? 1 : 0], checkOnly));
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
}
