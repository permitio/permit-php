#!/usr/bin/env bash
set -euo pipefail

# Prints the commit of the tag $VERSION, or nothing if there is no such tag.
tags=$(gh api "repos/$GITHUB_REPOSITORY/git/matching-refs/tags/$VERSION")
jq -r --arg ref "refs/tags/$VERSION" '.[] | select(.ref == $ref) | .object.sha' <<<"$tags"
