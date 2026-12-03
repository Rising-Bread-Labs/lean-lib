# Releasing LeanLib

`composer.json` is the source of the package version. The asset manifest uses that version in its cache parameters. Release versions are stable SemVer (`X.Y.Z`) and increase with each release.

## Prepare a release

1. Identify the pull requests that must ship in the release. Merge them into the default branch before preparing the version.
2. In GitHub Actions, run **Prepare release** on the default branch with the new `version`. Enter the required PR numbers separated by commas, or enter `none` if there are no prerequisites. The workflow verifies the listed merges, records their commits in `.github/release-scope.json`, and opens a release pull request.
3. Review the recorded scope and version changes, then wait for the PR checks. Approve pending workflow runs if GitHub requires approval for the automation-created PR. Merge the release pull request through the repository's normal process.

Under **Settings → Actions → General → Workflow permissions**, enable **Allow GitHub Actions to create and approve pull requests** to have the workflow open the PR. To prepare a PR manually, start from the current default branch with full Git history and authenticated GitHub CLI access. Run `node scripts/set-release-version.mjs X.Y.Z` and `node scripts/check-release-scope.mjs record X.Y.Z 123,124 DEFAULT_BRANCH`, substituting the new version, required PR numbers or `none`, and the default branch name. Open a pull request with the updated Composer file, asset manifest, and release scope.

## Verify and publish

1. After the release PR merges, run **Release candidate** on the default branch. Leave `publish` off to rehearse. If you supply `version`, it must match Composer. Before building the archive, the workflow checks that the release scope matches that version and that the checked-out commit includes the recorded base and required merges.
2. Review the rehearsal results and the source commit shown in the run summary. Run **Release candidate** again with `publish` enabled, the intended `version`, and that full commit SHA in `candidate_sha`. If the default branch advances before you dispatch the publish run, review and rehearse the new commit. The publish run builds one archive and tests it on disposable Leantime with a fresh install and a folder upgrade. GitHub publishes that archive and its SHA-256 checksum after both checks pass.

If publication fails after creating the tag, retry the same workflow run so the tested commit stays fixed. Check for an incomplete GitHub release draft before retrying.

Deployment is separate from publication.
