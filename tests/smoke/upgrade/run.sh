#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."
# The 0.27.1 checkout before shared settings API v3 and native lifecycle changes.
export LEANLIB_SMOKE_UPGRADE_FROM=5f2554a228fb257082597dcb311cb23278558bf1
exec ./run.sh --config upgrade/playwright.config.cjs
