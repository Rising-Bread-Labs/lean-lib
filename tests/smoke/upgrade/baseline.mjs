import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { basename, dirname, join } from 'node:path';

const stableVersion = /^(?:0|[1-9]\d*)(?:\.(?:0|[1-9]\d*)){2}$/;

function requireVersion(version) {
    if (!stableVersion.test(version) || version !== version.trim()) {
        throw new Error('Specify a stable upgrade version (X.Y.Z).');
    }
}

function compareVersions(left, right) {
    const rightParts = right.split('.').map(BigInt);
    for (const [index, part] of left.split('.').map(BigInt).entries()) {
        if (part !== rightParts[index]) return part < rightParts[index] ? -1 : 1;
    }
    return 0;
}

function select(version, requested) {
    const releases = JSON.parse(readFileSync(0, 'utf8'));
    const published = releases
        .filter((release) => !release.draft && !release.prerelease && /^v/.test(release.tag_name))
        .map((release) => release.tag_name.slice(1))
        .filter((tag) => stableVersion.test(tag) && tag === tag.trim());
    if (requested) {
        requireVersion(requested);
        if (compareVersions(requested, version) > 0 || !published.includes(requested)) {
            throw new Error(`Upgrade source v${requested} must be a published stable release no later than v${version}.`);
        }
        return requested;
    }
    return published.filter((tag) => compareVersions(tag, version) < 0).sort(compareVersions).at(-1) ?? '';
}

function verify(version, archive) {
    const filename = `LeanLib-${version}.tar.gz`;
    if (basename(archive) !== filename) {
        throw new Error(`Expected upgrade archive ${filename}.`);
    }
    const checksum = readFileSync(join(dirname(archive), 'SHA256SUMS'), 'utf8').trimEnd();
    const match = /^([a-f0-9]{64})  (.+)$/.exec(checksum);
    if (match?.[2] !== filename) {
        throw new Error(`Expected a SHA-256 checksum for ${filename}.`);
    }
    if (createHash('sha256').update(readFileSync(archive)).digest('hex') !== match[1]) {
        throw new Error(`SHA-256 checksum mismatch for ${filename}.`);
    }
}

try {
    const [command, version = '', input = ''] = process.argv.slice(2);
    requireVersion(version);
    if (command === 'select') {
        console.log(select(version, input));
    } else if (command === 'verify') {
        verify(version, input);
    } else {
        throw new Error('Use baseline.mjs select VERSION [REQUESTED] or verify VERSION ARCHIVE.');
    }
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
}
