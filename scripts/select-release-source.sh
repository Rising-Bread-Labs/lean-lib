#!/usr/bin/env bash
set -euo pipefail

dispatch_commit="$(git rev-parse --verify 'HEAD^{commit}')"
candidate="${1:-$dispatch_commit}"

if [[ ! "$candidate" =~ ^[0-9a-f]{40}$ ]]; then
    printf 'Use a full release candidate commit SHA.\n' >&2
    exit 1
fi

if [[ "$(git rev-parse --verify --quiet "$candidate^{commit}")" != "$candidate" ]] ||
    ! git merge-base --is-ancestor "$candidate" "$dispatch_commit"; then
    printf 'Release candidate %s must be a commit in the history of %s.\n' "$candidate" "$dispatch_commit" >&2
    exit 1
fi

if [[ "$candidate" != "$dispatch_commit" ]]; then
    git switch --detach --quiet "$candidate"
fi

printf '%s\n' "$candidate"
