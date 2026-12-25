#!/usr/bin/env bash
set -euo pipefail

# Waits up to 20 minutes until Packagist offers $VERSION, and fails if it has another commit.
url=https://repo.packagist.org/p2/permitio/permit-php.json
for _ in {1..80}; do
  # Each entry holds only what differs from the one before it.
  commit=$(curl --fail --silent --show-error --proto '=https' --retry 3 --max-time 30 "$url" |
    jq -r --arg version "$VERSION" '
      foreach .packages["permitio/permit-php"][] as $entry ({}; . + $entry)
      | select(.version == $version) | .source.reference') || commit=
  if [[ $commit == "$GITHUB_SHA" ]]; then
    echo "Packagist has $VERSION."
    exit 0
  fi
  if [[ -n $commit ]]; then
    echo "::error::Packagist has $VERSION from the commit $commit, and not from $GITHUB_SHA."
    exit 1
  fi
  sleep 15
done
echo "::error::Packagist does not have $VERSION yet. Look at" \
  'https://packagist.org/packages/permitio/permit-php and update the package there if it is old.' \
  'Then run the failed jobs again.'
exit 1
