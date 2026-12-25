#!/usr/bin/env bash
set -euo pipefail

# Compares the published API specs with the pinned ones. The job summary has each change, and the
# output `report` has the result for Slack.
comparison=$RUNNER_TEMP/spec-drift.md
status=0
python3 -B api-specs/kit.py compare >"$comparison" || status=$?
cat "$comparison" >>"$GITHUB_STEP_SUMMARY"
if ((status != 0)); then
  echo '::error::The specs could not all be compared. The job summary says why.'
  exit "$status"
fi
# shellcheck disable=SC2016 # The backticks are for Slack.
report=$(sed -n 's/^\*\*\(.*\)\*\*: changed: /`\1`: /p' "$comparison" |
  jq -Rnc '[inputs] | {result: (if . == [] then "pass" else "found" end), lines: .}')
echo "report=$report" >>"$GITHUB_OUTPUT"
