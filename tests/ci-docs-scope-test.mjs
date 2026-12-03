import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const classifier = fileURLToPath(new URL('../.github/scripts/docs-only.sh', import.meta.url));
const directory = mkdtempSync(join(tmpdir(), 'leanlib-ci-scope-'));
const repository = join(directory, 'repository');
mkdirSync(repository);

function git(cwd, ...args) {
    return execFileSync('git', args, { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
}

function write(file, content) {
    const path = join(repository, file);
    mkdirSync(dirname(path), { recursive: true });
    writeFileSync(path, content);
}

function commit(message, ...flags) {
    git(repository, 'add', '-A');
    git(repository, 'commit', '-qm', message, ...flags);
}

function assertScope(cwd, base, head, expected, scenario, event = 'pull_request', created = '', forced = '') {
    const result = spawnSync('bash', [classifier, event, base, head, created, forced], { cwd, encoding: 'utf8' });
    assert.ifError(result.error);
    assert.equal(result.status, expected ? 0 : 1, scenario);
}

try {
    git(repository, 'init', '-q');
    git(repository, 'config', 'user.name', 'LeanLib CI fixture');
    git(repository, 'config', 'user.email', 'ci-fixture@example.test');
    write('README.md', 'Original documentation');
    write('tests/README.md', 'Original test instructions');
    write('Services/Example.php', '<?php');
    commit('Base');
    const base = git(repository, 'rev-parse', 'HEAD');

    function merge(scenario, change, docsOnly) {
        git(repository, 'switch', '-qc', scenario, base);
        change();
        commit('Proposed change', '--allow-empty');
        const head = git(repository, 'rev-parse', 'HEAD');
        git(repository, 'switch', '--detach', '-q', base);
        git(repository, 'merge', '-q', '--no-ff', scenario, '-m', 'Synthetic PR merge');
        assertScope(repository, base, head, docsOnly, scenario);
        return head;
    }

    const docsHead = merge('docs-only', () => {
        write('README.md', 'New documentation');
        write('tests/README.md', 'New test instructions');
        write('Additional notes\nabout CI.md', 'New notes');
    }, true);
    assertScope(repository, base, base, false, 'mismatched event head');
    assertScope(repository, docsHead, docsHead, false, 'mismatched event base');
    git(repository, 'branch', 'merge-fixture');
    const docsMerge = git(repository, 'rev-parse', 'HEAD');
    assertScope(repository, base, docsMerge, false, 'run the full suite for a merge group', 'merge_group');
    assertScope(repository, base, docsMerge, true, 'one normal docs-only merge push', 'push', 'false', 'false');
    assertScope(repository, base, docsMerge, false, 'force push', 'push', 'false', 'true');
    assertScope(repository, base, docsMerge, false, 'new branch push', 'push', 'true', 'false');
    assertScope(repository, base, docsMerge, false, 'push with unknown flags', 'push');
    assertScope(repository, base, docsHead, false, 'push event mismatches checkout', 'push', 'false', 'false');

    for (const [depth, expected] of [[2, true], [1, false]]) {
        const shallow = join(directory, 'shallow-' + depth);
        git(directory, 'clone', '-q', '--depth=' + depth, '--branch', 'merge-fixture',
            pathToFileURL(repository).href, shallow);
        assertScope(shallow, base, docsHead, expected, 'shallow checkout at depth ' + depth);
    }

    merge('mixed-history', () => {
        write('Services/Example.php', '<?php echo "changed";');
        commit('Product change before the final documentation commit');
        write('README.md', 'Only the final commit is documentation');
    }, false);
    merge('product-rename', () => git(repository, 'mv', 'Services/Example.php', 'Example.md'), false);
    merge('product-deletion', () => git(repository, 'rm', 'Services/Example.php'), false);
    merge('nested-test-markdown', () => write('tests/smoke/output.md', 'Potential fixture'), false);
    merge('workflow-change', () => write('.github/workflows/ci.yml', 'name: CI'), false);
    merge('empty-diff', () => {}, false);

    git(repository, 'switch', '--detach', '-q', docsHead);
    assertScope(repository, base, docsHead, false, 'ordinary branch checkout for a PR');
    assertScope(repository, base, docsHead, true, 'one normal docs-only direct push', 'push', 'false', 'false');
    write('README.md', 'Another documentation commit');
    commit('Second direct change');
    const secondDocsHead = git(repository, 'rev-parse', 'HEAD');
    assertScope(repository, base, secondDocsHead, false, 'push spanning several commits', 'push', 'false', 'false');

    write('Services/Example.php', '<?php echo "changed";');
    commit('Product change');
    const productHead = git(repository, 'rev-parse', 'HEAD');
    assertScope(repository, secondDocsHead, productHead, false, 'one product commit push', 'push', 'false', 'false');
    console.log('Browser CI scope checks passed.');
} finally {
    rmSync(directory, { recursive: true, force: true });
}
