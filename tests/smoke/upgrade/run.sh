#!/usr/bin/env bash
set -euo pipefail

upgrade_dir="$(dirname -- "${BASH_SOURCE[0]}")"
if [[ "${LEANLIB_SMOKE_CORE_UPGRADE:-}" == 1 && -z "${LEANLIB_SMOKE_UPGRADE_ARCHIVE:-}" ]]; then
    printf 'A verified LeanLib archive is required for the core upgrade rehearsal.\n' >&2
    exit 1
fi
if [[ -n "${LEANLIB_SMOKE_UPGRADE_ARCHIVE:-}" || -n "${LEANLIB_SMOKE_UPGRADE_VERSION:-}" ]]; then
    node "$upgrade_dir/baseline.mjs" verify "${LEANLIB_SMOKE_UPGRADE_VERSION:-}" "${LEANLIB_SMOKE_UPGRADE_ARCHIVE:-}"
    LEANLIB_SMOKE_UPGRADE_ARCHIVE="$(realpath -- "$LEANLIB_SMOKE_UPGRADE_ARCHIVE")"
    export LEANLIB_SMOKE_UPGRADE_ARCHIVE LEANLIB_SMOKE_UPGRADE_VERSION
else
    # The checkout before shared settings API v3 and native lifecycle changes.
    export LEANLIB_SMOKE_UPGRADE_FROM=5f2554a228fb257082597dcb311cb23278558bf1
    export LEANLIB_SMOKE_UPGRADE_VERSION=0.27.1
fi
exec "$upgrade_dir/../run.sh" --config upgrade/playwright.config.cjs "$@"
