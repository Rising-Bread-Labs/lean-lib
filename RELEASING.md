# Releasing LeanLib

`composer.json` is the source of the package version. The asset manifest uses that version in its cache parameters. Release versions are stable SemVer (`X.Y.Z`) and increase with each release.

## Prepare a release

1. In GitHub Actions, run **Prepare release** with the new `version` from the default branch. It updates the Composer version and asset cache parameters together and opens a release pull request.
2. Review the version changes and wait for the PR checks. Approve pending workflow runs if GitHub requires approval for the automation-created PR. Merge the release pull request through the repository's normal process.

Under **Settings → Actions → General → Workflow permissions**, enable **Allow GitHub Actions to create and approve pull requests** for the preparation workflow. It uses the repository's GitHub Actions token. To prepare the version in an existing branch, run `node scripts/set-release-version.mjs X.Y.Z` and open a pull request with both updated files.

For a local check, run `node scripts/set-release-version.mjs --check` from the checkout. Add an expected version after `--check` to verify it matches the package and asset manifest.

## Verify and publish

1. After the release PR merges, run **Release candidate** on the default branch. Leave `publish` off to rehearse. If you supply `version`, it must match Composer.
2. Run **Release candidate** with `publish` enabled and `version` set to the intended release. That run builds one archive and tests it on disposable Leantime with a fresh install and a folder upgrade. GitHub publishes the archive and its SHA-256 checksum from that run after both checks pass.

If publication fails after creating the tag, retry the same workflow run so the tested commit stays fixed. Check for an incomplete GitHub release draft before retrying.

Deployment is separate from publication.
