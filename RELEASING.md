# Releasing LeanLib

Merging a PR with a release-worthy [impact](CONTRIBUTING.md#releases) approves automatic publication. The [LeanLib release workflow](.github/workflows/release-upgrade.yml) serializes runs for the default branch. Each run selects the current tip once and uses the highest impact among changes since the last published stable release. Internal changes ship with the next release-worthy batch.

The workflow builds the package from that commit and writes the calculated version into the archive's Composer manifest and asset URLs. Both disposable checks use that archive. One installs it fresh and one upgrades from the previous published package. When both pass, the workflow tags the tested source commit and publishes the archive and its SHA-256 checksum.

Download the versioned archive under **Assets** on the GitHub release page. The tag identifies the source revision. The packaged files carry the release version.

## Rehearse or recover

Run **LeanLib release** manually to rehearse an archive. The optional `version` sets the package version for that run. See the [test guide](tests/README.md) for the upgrade baseline. Manual runs only rehearse.

If release verification fails, fix the reported issue on the default branch or re-run the failed jobs when the cause was transient. If a publish step fails after creating the tag, re-run its failed job so it keeps the same source and verified artifact. Publication checks that the previous release is still the one used to calculate the version. Inspect any existing draft or tag before retrying publication under that version.

Deployment is separate from GitHub publication.
