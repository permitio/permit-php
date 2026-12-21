#!/usr/bin/env bash
set -euo pipefail

# Return 0 for a clean scan, 1 for advisories, 2 for a missing or incomplete scan.
if [[ $# != 1 || -z $1 ]]; then
  echo 'Usage: bash .github/scripts/audit.sh <report.json>' >&2
  exit 2
fi
report=$1
if ! jq -e '
  any(.packages[]; .name == "guzzlehttp/guzzle") and
  any(."packages-dev"[]; .name == "phpunit/phpunit") and
  all(.packages[], ."packages-dev"[]; (.name | length) > 0 and (.version | length) > 0)
' composer.lock >/dev/null; then
  echo 'Expected locked runtime packages and development tools.' >&2
  exit 2
fi
status=0
export COMPOSER_ROOT_VERSION=${COMPOSER_ROOT_VERSION:-dev-main}
composer audit --locked --abandoned=fail --format=json --no-plugins --no-scripts \
  --no-interaction >"$report" || status=$?
if ! jq -e --argjson status "$status" '
  def groups: . == [] or (type == "object" and length > 0);
  has("error") == false and (.advisories | groups) and (.abandoned | groups) and
  all(.advisories[]; type == "array" and length > 0 and
    all(.[]; (.advisoryId | type == "string" and length > 0))) and
  .filter == [] and .cooldown == [] and
  (."ignored-advisories" // []) == [] and (."unreachable-repositories" // []) == [] and
  all(.abandoned[]; . == null or type == "string") and
  (if .advisories == [] and .abandoned == [] then 0 else 1 end) == $status
' "$report" >/dev/null; then
  echo 'Composer did not return a complete, consistent audit. Check the report and policy.' >&2
  exit 2
fi
if [[ $status != 0 ]]; then
  echo '::error::Composer found vulnerable or abandoned dependencies. Run composer audit --locked.'
  exit 1
fi
echo 'Composer checked runtime and development packages.'
