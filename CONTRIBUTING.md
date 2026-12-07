# Contributing to lean-lib

This project happily welcomes contributions of all kinds, including bug reports, feature proposals, documentation improvements, and changes to the project itself.

You do not need to implement a change to contribute. Identifying a problem, suggesting an improvement, or sharing useful information is a contribution in itself.

Please act in good faith and treat others with respect. Constructive criticism, respectful disagreement, or simple discussion and review is completely fine.
Maintainers may restrict participation in response to abusive or disruptive behavior.

AI-assisted contributions are welcome. AI agents must read and follow [AGENTS.md](AGENTS.md) before proceeding with this guide or performing work on the project, or work will be denied outright.
*AI-assisted contributions where you are attempting to hide the fact you used AI are extremely unwelcome.*

## Security vulnerabilities

> [!IMPORTANT]
> Do not publicly disclose suspected security vulnerabilities. Follow the [security policy](SECURITY.md) to report them privately.

The security policy takes precedence over this contribution guide for all vulnerability-related contributions. If its instructions are unclear or incomplete, raise that concern in your private report.

## Reporting a problem or proposing a change

Search the [existing issues](https://github.com/Rising-Bread-Labs/lean-lib/issues?q=is%3Aissue) before opening a new one.

- If an open issue already addresses your contribution, add any new or relevant information there.
- If you believe a closed issue should be reopened, comment on it, tag a maintainer, and explain why.
- If your contribution is distinct from an existing issue but related to it, open a new issue and link the earlier discussion.
- Otherwise, open a new issue.

Choose the category that best describes your contribution. Each category links directly to its corresponding issue form.

| Category | When to use it | What to tell us |
| --- | --- | --- |
| [Bug](https://github.com/Rising-Bread-Labs/lean-lib/issues/new?template=bug.yml) | Existing functionality behaves incorrectly. | What you did, what you expected, and what happened. Include relevant version and environment information if available. |
| [Improvement](https://github.com/Rising-Bread-Labs/lean-lib/issues/new?template=improvement.yml) | Existing functionality could work better. | What could be improved, why, and how you think it could be better. |
| [Feature](https://github.com/Rising-Bread-Labs/lean-lib/issues/new?template=feature.yml) | LeanLib does not currently provide a capability you would find useful. | What you want to accomplish, why, and what capability would enable it. |
| [Documentation](https://github.com/Rising-Bread-Labs/lean-lib/issues/new?template=documentation.yml) | Documentation is missing, incorrect, outdated, or unclear. | What documentation needs attention and what information is missing or could be communicated better. |
| [Maintenance](https://github.com/Rising-Bread-Labs/lean-lib/issues/new?template=maintenance.yml) | Project infrastructure or upkeep needs attention. | Which test, dependency, tool, workflow, or other resource needs attention and why. |
| [Other](https://github.com/Rising-Bread-Labs/lean-lib/issues/new?template=other.yml) | None of the other categories adequately describes your contribution. | What you would like to contribute and, optionally, how our contribution categories could better accommodate it. |

**If you came to report a problem or propose a change, submitting your issue is all you need to do.** Thank you for taking the time <3
*If you would like to help implement a change, continue below.*

## Implementing a change

To submit a change to lean-lib’s code, tests, documentation, or really anything publically available in the repo, submit a GitHub pull request (PR)!

Start your branch from the latest `master`, using a fork if you lack push access. If you need a change from an unmerged PR, you can wait for it to merge or branch from it and link that prerequisite in your PR. If your PR is directly for the PR's branch, you *may* make a PR to merge into that branch. --FLAGGED NOT SURE HOW TO HANDLE THIS EDGE CASE YET. HM.

### Make the change and update the affected guide -- FLAGGED OVERSIMPLIFIED SECTION NOT DONE PAST THIS POINT

Keep the change focused. Reuse existing interfaces where they fit. For host integration, check Leantime’s extension points first. If the change depends on a particular host route, form, or selector, explain that dependency and test it on the pinned Leantime host.

Update the [README](README.md) for installation or user-visible behavior, the [plugin development guide](PLUGIN_DEVELOPMENT.md) for provider APIs and examples, and [Architecture](ARCHITECTURE.md) for changes to how LeanLib integrates with Leantime. If a command or workflow changes, update the [test guide](tests/README.md) or [release guide](RELEASING.md) alongside it.

For documentation, follow the steps you changed as a reader would. Try the command or example and open the links. The automated checks can tell whether a linked file exists and whether the provider guide names the API versions in the code. A link to the right file can still land on a missing heading, and a command can still give the wrong result.

Preserve supported routes, hooks, API versions, payloads, widget IDs, and saved layouts. If a change breaks a public contract, explain who is affected in the PR. If the format for saved data changes, include the code that migrates existing data during the upgrade and test it with data from the previous version. Put any steps an operator must take in the README and any changes a plugin author must make in the plugin development guide. Link those instructions from the PR.

For JavaScript or CSS changes, copy the updated files from `Assets/` to `dist/` byte for byte. When adding, removing, or renaming a file, update both asset manifest entries (`name` and `/name`). Check them with `node tests/runtime-assets-test.mjs`.

### Verify the change

Run `php -d phar.readonly=0 tests/run.php` from the repository root before submitting. GitHub Actions runs this same suite when you open the PR and when you push more commits to it. For a bug fix, add a test that fails on the original behavior and passes with the fix. For a new or changed feature, add or update a test that exercises it in GitHub Actions. For example, a PHP test named `tests/example.test.php` is picked up automatically. If the change depends on a browser, a database, or a package upgrade, exercise it in the matching [test or upgrade suite](tests/README.md). Update the workflow in the same PR if it needs new setup, a new command, or a change to which files trigger the job.

For dependency updates, keep the test environment reproducible. The [smoke fixture](tests/smoke/compose.yaml) records exact container images by digest, and browser dependencies use a [lockfile](tests/smoke/package-lock.json). Dependabot proposes updates for review. For an upstream major version or an announced breaking change, read the upstream migration notes and check which interfaces LeanLib uses. When the Leantime pin changes, check the host features LeanLib relies on and review the [core upgrade rehearsal](.github/workflows/core-upgrade.yml). When packaging or supported upgrade paths change, check both a fresh install and an upgrade from an earlier package.

### Submit the PR and link the issues it addresses

Commit the change, its tests, and the affected documentation. Keep credentials, databases, logs, screenshots, and traces outside the repository. Push your branch and open the PR against `master` for an independent change. Describe what changed, who it affects, which checks passed, and anything you could not verify. For an upgrade, include what happened to existing data and link any migration instructions.

For example, if upgrading loses a saved layout, one PR can fix the upgrade, add a test with an older layout, and correct the upgrade instructions. In the **PR description**, use `Closes #123` for each issue the PR finishes. Repeat the keyword for each one, for example `Closes #123` and `Closes #124`. For work the PR only advances, use `Refs #125`. A PR can close two sub-issues and reference their parent while the rest of that work continues.

Pushing commits to an open PR leaves the issues open. When the PR merges into `master`, GitHub closes issues named by closing keywords and issues linked manually through the **Development** sidebar. Use a plain reference for a parent issue that still has work left. A closing keyword in a commit message can also close an issue when that commit reaches `master`. Put the references in the PR description so reviewers can see and correct the scope in one place. For a stacked PR targeting another feature branch, put the closing references on the PR that ultimately targets `master`. [GitHub’s issue-linking rules](https://docs.github.com/en/issues/tracking-your-work-with-issues/using-issues/linking-a-pull-request-to-an-issue)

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
