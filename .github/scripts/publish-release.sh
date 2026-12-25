#!/usr/bin/env bash
set -euo pipefail

# Creates the tag and the GitHub release of $VERSION at this commit. Packagist publishes the tag, so
# this cannot be undone. A second run finds them and changes nothing.
fail() {
  echo "::error::$1"
  exit 1
}
scripts=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)

immutable=$(gh api "repos/$GITHUB_REPOSITORY/immutable-releases" --jq .enabled || true)
if [[ $immutable != true ]]; then
  fail 'Immutable releases are off, or the app cannot read this setting. See PUBLISHING.md.'
fi
commit=$(bash "$scripts/release-tag.sh")
if [[ -n $commit && $commit != "$GITHUB_SHA" ]]; then
  fail "$VERSION is the commit $commit already. A version never changes, so release a new one."
fi

if ! gh release view "$VERSION" --repo "$GITHUB_REPOSITORY" >/dev/null; then
  # The notes and the mark "Latest" follow when the package could be installed.
  mark=--latest=false
  if [[ $VERSION == *-* ]]; then mark=--prerelease; fi
  gh release create "$VERSION" --repo "$GITHUB_REPOSITORY" --target "$GITHUB_SHA" "$mark" \
    --title "$VERSION" --notes 'The notes follow when the package has been checked.'
fi

if [[ $(bash "$scripts/release-tag.sh") != "$GITHUB_SHA" ]]; then
  fail "The tag $VERSION is not at the commit $GITHUB_SHA. Do not announce this version."
fi
state=$(gh release view "$VERSION" --repo "$GITHUB_REPOSITORY" --json isDraft,isImmutable)
if ! jq -e '.isDraft == false and .isImmutable' <<<"$state" >/dev/null; then
  fail "The release $VERSION is a draft or can still change. Do not announce this version."
fi
echo "Published $VERSION"
