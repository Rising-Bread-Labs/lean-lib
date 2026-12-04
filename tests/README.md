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

Run [`tests/smoke/upgrade/run.sh`](smoke/upgrade/run.sh) from the repository root with the same dependencies and a full Git checkout. The rehearsal saves a setting before replacing the package on the same disposable installation. It checks that the setting and Leantime registration survive and that the new package renders and refreshes its metadata. GitHub Actions runs this test and a fresh install in the [Release candidate workflow](../.github/workflows/release-upgrade.yml).
