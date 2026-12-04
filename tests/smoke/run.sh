#!/usr/bin/env bash
set -euo pipefail

package=${LEANLIB_SMOKE_PACKAGE:-}
if [[ -n "$package" ]]; then
    if [[ ! -f "$package" || ! -r "$package" ]]; then
        printf 'Cannot read LeanLib package %s\n' "$package" >&2
        exit 1
    fi
    package="$(realpath -- "$package")"
fi

cd -- "$(dirname -- "${BASH_SOURCE[0]}")"
shopt -s nullglob
browser_tests=(../*.test.cjs)
if [[ -z "${LEANLIB_SMOKE_UPGRADE_VERSION:-}" && -z "$package" ]] && (( ${#browser_tests[@]} > 0 )); then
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
runtime=(Assets Controllers Services Templates dist composer.json register.php routes.php)
if [[ -n "${LEANLIB_SMOKE_UPGRADE_VERSION:-}" ]]; then
    installed="$LEANLIB_SMOKE_OUTPUT/installed"
    candidate="$LEANLIB_SMOKE_OUTPUT/candidate"
    mkdir -p "$installed/LeanLib" "$candidate"
    if [[ -n "${LEANLIB_SMOKE_UPGRADE_ARCHIVE:-}" ]]; then
        tar -xzf "$LEANLIB_SMOKE_UPGRADE_ARCHIVE" -C "$installed/LeanLib" --strip-components=1 LeanLib
    else
        git -C ../.. archive "$LEANLIB_SMOKE_UPGRADE_FROM" "${runtime[@]}" | tar -xf - -C "$installed/LeanLib"
    fi
    if [[ "${LEANLIB_SMOKE_CORE_UPGRADE:-}" == 1 ]]; then
        compose+=(--file upgrade/core-baseline.compose.yaml)
    elif [[ -n "$package" ]]; then
        tar -xzf "$package" -C "$candidate" --strip-components=1 LeanLib
    else
        cp -R "${runtime[@]/#/../../}" "$candidate/"
    fi
    chmod a+x "$LEANLIB_SMOKE_OUTPUT"
    chmod -R a+rX "$installed" "$candidate"
    compose+=(--file upgrade/compose.yaml)
else
    "${compose[@]}" create
    staged="$LEANLIB_SMOKE_OUTPUT/plugins"
    mkdir -p "$staged"
    plugins=(SmokeAbsent SmokeRenderFailure SmokeInvalid)
    cp -R "${plugins[@]/#/fixtures/}" "$staged/"
    web_id="$("${compose[@]}" ps --all --quiet web)"
    if [[ -n "$package" ]]; then
        gzip -dc -- "$package" | docker cp - "$web_id:/var/www/html/app/Plugins"
    else
        mkdir -p "$staged/LeanLib"
        cp -R "${runtime[@]/#/../../}" "$staged/LeanLib/"
        plugins+=(LeanLib)
    fi
    tar -C "$staged" --mode='a+rX' -cf - "${plugins[@]}" |
        docker cp - "$web_id:/var/www/html/app/Plugins"
    rm -rf -- "$staged"
fi

"${compose[@]}" up --detach --wait --wait-timeout 120
host_port="$("${compose[@]}" port gateway 8080)"
if [[ "$host_port" != 127.0.0.1:* ]]; then
    printf 'Unexpected smoke host address %s\n' "$host_port" >&2
    exit 1
fi
export LEANLIB_SMOKE_URL="http://$host_port"
printf 'Leantime fixture ready in %ds\n' "$((SECONDS - fixture_started))"
./node_modules/.bin/playwright test "$@"
