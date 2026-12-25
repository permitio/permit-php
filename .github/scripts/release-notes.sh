#!/usr/bin/env bash
set -euo pipefail

# Prints the notes of a version in CHANGELOG.md. A release candidate has those of its final version.
heading="## ${1%%-*}"
notes=$(awk -v heading="$heading" '/^## / {inside = ($0 == heading); next} inside' CHANGELOG.md)
if [[ ! $notes =~ [^[:space:]] ]]; then
  echo "::error::CHANGELOG.md needs notes under the heading '$heading'." >&2
  exit 1
fi
sed '/./,$!d' <<<"$notes"
