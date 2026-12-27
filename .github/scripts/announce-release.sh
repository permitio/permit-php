#!/usr/bin/env bash
set -euo pipefail

# Gives the published release $VERSION its notes. A final version becomes "Latest" on GitHub.
scripts=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
notes=$(bash "$scripts/release-notes.sh" "$VERSION")
marks=()
if [[ $VERSION != *-* ]]; then marks=(--latest); fi
gh release edit "$VERSION" --repo "$GITHUB_REPOSITORY" --notes-file - ${marks[@]+"${marks[@]}"} \
  <<<"$notes"
