#!/usr/bin/env bash

# Compare the tested commit to the base recorded by GitHub.
# Run the browser suite when the event or checkout cannot prove the range.
[[ "$#" == 5 ]] || exit 1
event="$1"
base="$2"
head="$3"
parents="$(git show -s --format=%P HEAD)" || exit 1
case "$event" in
    pull_request)
        [[ "$parents" == "$base $head" ]] || exit 1
        ;;
    push)
        [[ "$4 $5" == "false false" && -n "$base" ]] || exit 1
        commit="$(git rev-parse HEAD)" || exit 1
        [[ "$commit" == "$head" ]] || exit 1
        read -r first_parent _ extra_parents <<< "$parents"
        [[ "$first_parent" == "$base" && -z "$extra_parents" ]] || exit 1
        ;;
    *) exit 1 ;;
esac

paths="$(mktemp)" || exit 1
trap 'rm -f -- "$paths"' EXIT
# Keeping rename detection off accounts for the old and new paths.
git diff --no-renames --name-only -z "$base" HEAD -- > "$paths" || exit 1
[[ -s "$paths" ]] || exit 1

while IFS= read -r -d '' path; do
    case "$path" in
        tests/README.md) ;;
        */*) exit 1 ;;
        *.md) ;;
        *) exit 1 ;;
    esac
done < "$paths"
