# Releasing LeanLib

`composer.json` is the source of the package version. The asset manifest uses that version in its cache parameters. Release versions are stable SemVer (`X.Y.Z`) and increase with each release.

## Prepare a release

1. Identify the pull requests that must ship in the release. Merge them into the default branch before preparing the version.
2. Run [**Prepare release**](.github/workflows/prepare-release.yml) on the default branch. Leave `version` blank to calculate it from the highest [release impact](CONTRIBUTING.md#releases) since the latest published stable release. If every change has `release:none`, the workflow finishes without a version PR. If it reports a missing or conflicting label, correct the PR's label and run it again. Supply an explicit version for the first release or an approved exception such as `1.0.0`.
3. When specific PRs must ship, enter their numbers in `required_prs`. The default is `none`. Preparation verifies the listed merges and records their commits in `.github/release-scope.json`.
4. Review the recorded scope and version changes, then wait for the PR checks. Approve pending workflow runs if GitHub requires approval for the automation-created PR. Merge the release pull request through the repository's normal process. Review the resulting commit on the default branch and save its full SHA as the release candidate.

Under **Settings → Actions → General → Workflow permissions**, enable **Allow GitHub Actions to create and approve pull requests** to have the workflow open the PR. To prepare a PR manually, start from the current default branch with full Git history and authenticated GitHub CLI access. Run `node scripts/next-release-version.mjs` to print the next version, then run `node scripts/set-release-version.mjs X.Y.Z` and `node scripts/check-release-scope.mjs record X.Y.Z 123,124 DEFAULT_BRANCH`, substituting the new version, required PR numbers or `none`, and the default branch name. Open a pull request labeled `release:none` with the updated Composer file, asset manifest, and release scope.

## Verify and publish

1. Run **Release candidate** on the default branch with the intended `version` and the reviewed commit's full SHA in `candidate_sha`. Leave `publish` off. The workflow checks that the commit is in the default branch's history and includes the recorded release base and required merges. It checks the version against Composer and builds and tests the archive using that commit's source and smoke fixtures. A rehearsal with no SHA uses the branch tip at dispatch.
2. Review the rehearsal results and the source commit shown in the run summary. Run **Release candidate** again with `publish` enabled and the same `version` and `candidate_sha`. Later merges on the default branch do not change the selected source. The publish run retests the archive on a fresh install and folder upgrade before publishing it and its SHA-256 checksum.

If publication fails after creating the tag, retry the same workflow run so the tested commit stays fixed. Check for an incomplete GitHub release draft before retrying.

Deployment is separate from publication.
