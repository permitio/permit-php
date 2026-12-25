#!/usr/bin/env bash
set -euo pipefail

# Finds the release that GitHub marks as "Latest", and checks that its tag is still the released one.
version=$(gh release view --repo "$GITHUB_REPOSITORY" --json tagName --jq .tagName)
if [[ ! $version =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
  echo "::error::The latest release is $version, which is no final version."
  exit 1
fi
gh release verify "$version" --repo "$GITHUB_REPOSITORY"
echo "version=$version" >>"$GITHUB_OUTPUT"
