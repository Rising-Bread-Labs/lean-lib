#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")"
shopt -s nullglob
browser_tests=(../*.test.cjs)
if (( ${#browser_tests[@]} > 0 )); then
    NODE_PATH="$PWD/node_modules" CHROMIUM_EXECUTABLE="${LEANLIB_CHROMIUM_EXECUTABLE:-}" \
        node --test "${browser_tests[@]}"
fi

export LEANLIB_SMOKE_PROJECT="leanlib-smoke-$(date +%s)-$$"
export LEANLIB_SMOKE_OUTPUT
LEANLIB_SMOKE_OUTPUT="$(mktemp -d)"
compose=(docker compose --file compose.yaml --project-name "$LEANLIB_SMOKE_PROJECT")

cleanup() {
    local status=$?
    if (( status != 0 )); then
        "${compose[@]}" logs --tail=180 || true
    fi
    "${compose[@]}" down --volumes --remove-orphans || status=1
    rm -rf -- "$LEANLIB_SMOKE_OUTPUT"
    exit "$status"
}
trap cleanup EXIT

# Stage plugin packages before Leantime can cache its view namespaces.
fixture_started=$SECONDS
"${compose[@]}" create
staged="$LEANLIB_SMOKE_OUTPUT/plugins"
mkdir -p "$staged/LeanLib"
cp -R ../../{Assets,Controllers,Services,Templates,dist,composer.json,register.php,routes.php} "$staged/LeanLib/"
cp -R fixtures/{SmokeAbsent,SmokeRenderFailure,SmokeInvalid} "$staged/"
web_id="$("${compose[@]}" ps --all --quiet web)"
tar -C "$staged" --mode='a+rX' -cf - LeanLib SmokeAbsent SmokeRenderFailure SmokeInvalid |
    docker cp - "$web_id:/var/www/html/app/Plugins"
rm -rf -- "$staged"

"${compose[@]}" up --detach --wait --wait-timeout 120
host_port="$("${compose[@]}" port gateway 8080)"
if [[ "$host_port" != 127.0.0.1:* ]]; then
    printf 'Unexpected smoke host address %s\n' "$host_port" >&2
    exit 1
fi
export LEANLIB_SMOKE_URL="http://$host_port"
printf 'Leantime fixture ready in %ds\n' "$((SECONDS - fixture_started))"
./node_modules/.bin/playwright test "$@"
