#!/usr/bin/env bash
set -euo pipefail

stamp=false
if [[ "${1:-}" == --stamp ]]; then
    stamp=true
    shift
fi
if [[ $# != 2 || -z "$1" || -z "$2" ]]; then
    printf 'Usage: %s [--stamp] VERSION ARCHIVE.tar.gz\n' "$0" >&2
    exit 2
fi

repo="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
revision="$(git -C "$repo" rev-parse --verify 'HEAD^{commit}')"
archive="$2"
directory="$(dirname -- "$archive")"
mkdir -p -- "$directory"
work="$(mktemp -d -- "$directory/.leanlib-package.XXXXXX")"
trap 'rm -rf -- "$work"' EXIT
temporary="$work/package.tar.gz"
source_archive=(git -C "$repo" -c tar.umask=0022 archive --format=tar --prefix=LeanLib/ "$revision" --
    Assets Controllers Services Templates dist composer.json register.php routes.php LICENSE)

if [[ "$stamp" == true ]]; then
    "${source_archive[@]}" | tar --extract --same-permissions --directory "$work"
    node "$repo/scripts/set-release-version.mjs" --stage "$1" "$work/LeanLib" >/dev/null
    timestamp="$(git -C "$repo" show -s --format=%ct "$revision")"
    tar --create --format=gnu --sort=name --mtime="@$timestamp" --owner=0 --group=0 --numeric-owner \
        --directory "$work" LeanLib | gzip -n > "$temporary"
else
    version="$(git -C "$repo" show "$revision:composer.json" | node -e '
        const { version } = JSON.parse(require("node:fs").readFileSync(0, "utf8"));
        if (typeof version !== "string" || version === "") throw new Error("Missing composer.json version");
        console.log(version);
    ')"
    if [[ "$1" != "$version" ]]; then
        printf 'Requested version %s does not match composer.json version %s in %s\n' "$1" "$version" "$revision" >&2
        exit 1
    fi
    "${source_archive[@]}" | gzip -n > "$temporary"
fi
chmod 0644 "$temporary"
mv -T -- "$temporary" "$archive"
