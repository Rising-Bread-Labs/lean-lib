#!/usr/bin/env bash
set -euo pipefail

if [[ $# != 2 || -z "$1" || -z "$2" ]]; then
    printf 'Usage: %s VERSION ARCHIVE.tar.gz\n' "$0" >&2
    exit 2
fi

repo="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
revision="$(git -C "$repo" rev-parse --verify 'HEAD^{commit}')"
version="$(git -C "$repo" show "$revision:composer.json" | node -e '
    const { version } = JSON.parse(require("node:fs").readFileSync(0, "utf8"));
    if (typeof version !== "string" || version === "") throw new Error("Missing composer.json version");
    console.log(version);
')"
if [[ "$1" != "$version" ]]; then
    printf 'Requested version %s does not match composer.json version %s in %s\n' "$1" "$version" "$revision" >&2
    exit 1
fi

archive="$2"
directory="$(dirname -- "$archive")"
mkdir -p -- "$directory"
temporary="$(mktemp -- "$directory/.leanlib-package.XXXXXX")"
trap 'rm -f -- "$temporary"' EXIT
git -C "$repo" -c tar.umask=0022 archive --format=tar --prefix=LeanLib/ "$revision" -- \
    Assets Controllers Services Templates dist composer.json register.php routes.php LICENSE |
    gzip -n > "$temporary"
chmod 0644 "$temporary"
mv -T -- "$temporary" "$archive"
