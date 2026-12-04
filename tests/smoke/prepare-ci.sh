#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")"

(
    started=$SECONDS
    docker compose pull --policy missing --quiet
    printf 'Pinned host images ready in %ds\n' "$((SECONDS - started))"
) &
image_pull=$!

started=$SECONDS
browser_status=0
(npm ci && ./install-ci-browser.sh) || browser_status=$?
printf 'Browser preparation finished in %ds (exit %d)\n' "$((SECONDS - started))" "$browser_status"

wait "$image_pull"
exit "$browser_status"
