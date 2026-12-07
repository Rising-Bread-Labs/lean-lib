# Contributing to LeanLib

Submit changes to LeanLib through a GitHub pull request (PR). We welcome bug fixes, features for Leantime users and plugin authors, clearer documentation, and improvements to tests, dependencies, and release tooling. Follow the steps below from your first edit through review.

To report a bug or suggest a feature without submitting a change, [open an issue](https://github.com/Rising-Bread-Labs/lean-lib/issues). For a suspected vulnerability, use the [private reporting channel](SECURITY.md).

## 1. Choose a change and start a branch

Start a branch from the latest `master`. If you lack push access, work in your fork. If your change depends on an unmerged PR, start from its branch and identify the prerequisite in your PR.

| If you are contributing… | Include in the same PR |
| --- | --- |
| A bug fix | Steps that reproduce the problem, the expected result, and a regression test that fails before the fix and passes after it. |
| A new or changed feature | Who needs it, how they will use it, a test of the new behavior, and updated instructions for the user or plugin author. |
| A documentation correction | The instruction or example that was unclear or incorrect, its replacement, and how you verified it. |
| A test, dependency, CI, or release change | What the current setup misses, the check that exercises your change, and any new steps contributors or maintainers need to follow. |

## 2. Make the change and update the guide it affects

Keep the change focused. Reuse existing interfaces where they fit. For host integration, check Leantime’s extension points first. If the change depends on a particular host route, form, or selector, explain that dependency and test it on the pinned Leantime host.

Update the [README](README.md) for installation or user-visible behavior, the [plugin development guide](PLUGIN_DEVELOPMENT.md) for provider APIs and examples, and [Architecture](ARCHITECTURE.md) for changes to how LeanLib integrates with Leantime. If a command or workflow changes, update the [test guide](tests/README.md) or [release guide](RELEASING.md) alongside it.

Preserve supported routes, hooks, API versions, payloads, widget IDs, and saved layouts. Before breaking a public contract, identify who is affected and propose a migration. When a stored format changes, migrate existing data automatically. Test the upgrade with data saved by the previous version. Document any steps an operator or plugin author must take.

For JavaScript or CSS changes, copy the updated files from `Assets/` to `dist/` byte for byte. When adding, removing, or renaming a file, update both asset manifest entries (`name` and `/name`). Check them with `node tests/runtime-assets-test.mjs`.

## 3. Verify the change and make sure CI will exercise it

Run the fast tests from the repository root with `php -d phar.readonly=0 tests/run.php`. For every new or changed behavior, add or update a test that GitHub Actions will run. For example, a PHP test named `tests/example.test.php` is picked up automatically. If the change depends on a browser, a database, or a package upgrade, exercise it in the matching [test or upgrade suite](tests/README.md). Update the workflow in the same PR if it needs new setup, a new command, or a change to which files trigger the job.

For documentation, follow the steps you changed as a reader would. Try the command or example and open the links. The automated checks can tell whether a linked file exists and whether the provider guide names the API versions in the code. A link to the right file can still land on a missing heading, and a command can still give the wrong result.

For dependency updates, keep the test environment reproducible. The [smoke fixture](tests/smoke/compose.yaml) records exact container images by digest, and browser dependencies use a [lockfile](tests/smoke/package-lock.json). Dependabot proposes updates for review. For an upstream major version or an announced breaking change, read the upstream migration notes and check which interfaces LeanLib uses. When the Leantime pin changes, check the host features LeanLib relies on and review the [core upgrade rehearsal](.github/workflows/core-upgrade.yml). When packaging or supported upgrade paths change, check both a fresh install and an upgrade from an earlier package.

## 4. Submit the PR and follow it through review

Commit the change, its tests, and the affected documentation. Keep credentials, databases, logs, screenshots, and traces outside the repository. Push your branch and open the PR against `master` for an independent change. Describe what changed, who it affects, and which checks you ran. For an upgrade, include what happened to existing data and link any migration instructions.

### Releases

When you open the PR, apply exactly one release impact label based on the combined change.

| Label | When to use it |
| --- | --- |
| `release:none` | Documentation, tests, CI, or internal cleanup that preserves behavior. |
| `release:patch` | A compatible bug fix, security fix, or runtime correction. |
| `release:minor` | A new capability for users or plugin authors. |
| `release:major` | An approved breaking change to a public contract. |

If you cannot apply labels, put the proposed label and reason in the description and ask a maintainer to apply it. Confirm that **Check pull request impact** passes and that the CI job covering your change actually ran its tests. For a docs-only PR, the browser job may report success after skipping the browser tests. Address review feedback and recheck the label if the scope changes.

The merge queue checks each PR’s label again. After merge, the highest impact since the last published release determines the next [semantic version](https://semver.org/). A batch containing only `release:none` changes waits for the next release-worthy change. Before 1.0, an approved breaking change still takes `release:major` and produces a minor version bump. Moving to 1.0 is an explicit decision. The [release workflow](RELEASING.md) publishes the package after fresh-install and upgrade checks pass. Each host handles deployment.
