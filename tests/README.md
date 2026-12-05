# Testing LeanLib

Run the fast suite from a clean checkout with the PHP and Node.js versions in [CI](../.github/workflows/ci.yml).

```sh
php -d phar.readonly=0 tests/run.php
```

PHP tests matching `*.test.php` or `*-test.php` and Node tests matching `*-test.mjs` run in separate processes. The API compatibility checks and package preflight fixtures require no Leantime installation. The documentation check verifies repository-relative inline links and compares the provider guide's API versions with the runtime constants.

Run the browser suite on an isolated Linux development or CI machine with Bash, GNU tar, Docker Compose v2, and the Node.js version above.

```sh
cd tests/smoke
npm ci
npx playwright install --with-deps chromium
./run.sh
```

The runner uses the Leantime and MariaDB images pinned in [`smoke/compose.yaml`](smoke/compose.yaml). It publishes a temporary loopback port, installs the checkout under `app/Plugins/LeanLib`, and disposes of the stack after the run. Browser requests are restricted to that instance, and Leantime and MariaDB run on an internal network. Standalone browser tests matching `tests/*.test.cjs` run before the stack starts. Test accounts and plugin fixtures exist only in the disposable instance. If Chromium is already installed, set `LEANLIB_CHROMIUM_EXECUTABLE` to its path and skip the Playwright browser installation.

Run [`tests/smoke/upgrade/run.sh`](smoke/upgrade/run.sh) from the repository root with the same dependencies and a full Git checkout. The rehearsal saves settings and a Company Settings layout before replacing the package on the same disposable installation. With a published archive baseline, it also saves distinct instance and project To-do layouts, checks that they survive the upgrade, then resets the project and verifies instance inheritance. The pinned historical 0.27.1 baseline retains the existing settings and Company checks because its To-do field restoration does not reliably persist. The Leantime core upgrade rehearsal also runs the To-do persistence and reset checks.

The [LeanLib release workflow](../.github/workflows/release-upgrade.yml) runs a fresh install and a folder upgrade. Automatic releases and manual rehearsals default to the newest published stable version earlier than the candidate. Set `upgrade_from` to a specific published version to rehearse from that archive. Pull requests and runs with no earlier release use the historical checkout pinned in the upgrade runner. The runner verifies a published archive against its release checksum before starting the disposable host.

To use a published archive locally, download it and its `SHA256SUMS` into the same directory. Set `LEANLIB_SMOKE_UPGRADE_VERSION` to the archive version and `LEANLIB_SMOKE_UPGRADE_ARCHIVE` to its path before running the upgrade script.

Run the [Leantime core upgrade rehearsal](../.github/workflows/core-upgrade.yml) to check a core update with the same LeanLib package. It runs on demand and on pull requests that change the fixture or its pinned images. It starts with the [baseline image](smoke/upgrade/core-baseline.compose.yaml), saves the Company Settings and To-do layouts, replaces the web container with the [candidate image](smoke/compose.yaml), and runs Leantime's database migration and plugin load check against the same database. The authenticated browser then checks the saved layouts and manager. This exercises migration and plugin compatibility in the disposable fixture. Deployment, backups, and recovery are handled by the host updater.
