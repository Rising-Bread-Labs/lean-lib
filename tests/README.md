# Testing LeanLib

Run the deterministic suite from a clean checkout with PHP 8.3 and Node.js 22.

```sh
php -d phar.readonly=0 tests/run.php
```

PHP tests matching `*.test.php` or `*-test.php` and Node tests matching `*-test.mjs` run in separate processes. The API compatibility checks and package preflight fixtures require no Leantime installation.

Run the browser suite on an isolated Linux development or CI machine with Bash, GNU tar, Docker Compose v2, and Node.js 22.

```sh
cd tests/smoke
npm ci
npx playwright install --with-deps chromium
./run.sh
```

The runner uses the Leantime and MariaDB images pinned in [`smoke/compose.yaml`](smoke/compose.yaml). It publishes a temporary loopback port, installs the checkout under `app/Plugins/LeanLib`, and disposes of the stack after the run. Browser requests are restricted to that instance, and Leantime and MariaDB run on an internal network. Standalone browser tests matching `tests/*.test.cjs` run before the stack starts. Test accounts and plugin fixtures exist only in the disposable instance. If Chromium is already installed, set `LEANLIB_CHROMIUM_EXECUTABLE` to its path and skip the Playwright browser installation.

Run `tests/smoke/upgrade/run.sh` with the same dependencies and a full Git checkout to rehearse a folder upgrade from the historical 0.27.1 source. The rehearsal saves a setting before replacing the package on the same disposable installation. It checks that the setting and Leantime registration survive and that the new package renders and refreshes its metadata. GitHub Actions also offers a manual **Release upgrade rehearsal** workflow.
