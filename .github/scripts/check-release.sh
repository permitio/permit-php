#!/usr/bin/env bash
set -euo pipefail

# Checks that this commit can be released as $VERSION. It changes nothing.
fail() {
  echo "::error::$1"
  exit 1
}
scripts=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)

if [[ $GITHUB_REF != refs/heads/main ]]; then
  fail "Releases come from main, and not from $GITHUB_REF. Start the workflow there."
fi
number='(0|[1-9][0-9]*)'
if [[ ! $VERSION =~ ^$number\.$number\.$number(-rc\.[1-9][0-9]*)?$ ]]; then
  fail 'Give a version such as 1.2.3 or 1.2.3-rc.1, without a v.'
fi
declared=$(sed -n "s/^ *public const string NUMBER = '\(.*\)';$/\1/p" src/Internal/Version.php)
if [[ ${VERSION%%-*} != "$declared" ]]; then
  fail "The version is $VERSION, but src/Internal/Version.php has $declared."
fi
bash "$scripts/release-notes.sh" "$VERSION" >/dev/null

commit=$(bash "$scripts/release-tag.sh")
if [[ -n $commit && $commit != "$GITHUB_SHA" ]]; then
  fail "$VERSION is the commit $commit already. A version never changes, so release a new one."
fi

checks=$(gh api \
  "repos/$GITHUB_REPOSITORY/commits/$GITHUB_SHA/check-runs?check_name=CI&filter=latest")
if ! jq -e '[.check_runs[] | select(.app.slug == "github-actions")]
  | length > 0 and all(.[]; .conclusion == "success")' <<<"$checks" >/dev/null; then
  fail "The check CI has not passed on $GITHUB_SHA. Wait for it or fix it, then run this again."
fi
echo "This commit can be released as $VERSION."
