#!/usr/bin/env bash
set -euo pipefail

# Exit 2 for an incomplete scan, 1 for fixable high or critical findings.
trap 'echo "Trivy could not finish the dependency scan." >&2; exit 2' ERR
report="${1:?Pass the path for the Trivy JSON report}"
scan=$(mktemp -d "$RUNNER_TEMP/locks.XXXXXXXX")
mkdir -p "$scan/.github/scripts"
cp composer.lock composer.json "$scan/"
cp .github/scripts/{pnpm-lock.yaml,package.json} "$scan/.github/scripts/"

# Consumers inherit the published ranges, without this project's dev tools or cooldown.
for resolution in lowest highest; do
  target="$scan/$resolution"
  mkdir "$target"
  jq --arg resolution "$resolution" -f .github/scripts/runtime.jq composer.json |
    jq '{require, config: {platform: .config.platform, "allow-plugins": false}}' \
      >"$target/composer.json"
  composer update --working-dir "$target" --no-install --no-audit --no-plugins --no-scripts \
    --no-progress --no-interaction
done
trivy fs --scanners vuln --pkg-types library --list-all-pkgs --include-dev-deps \
  --format json --output "$report" --ignorefile /dev/null --ignore-unfixed=false "$scan"

if ! jq -e '
  .SchemaVersion == 2 and (.Results | length == 4) and
  ([.Results[] | select(.Type == "composer" and any(.Packages[];
    .Name == "guzzlehttp/guzzle")) | .Target] | sort ==
    ["composer.lock", "highest/composer.lock", "lowest/composer.lock"]) and
  any(.Results[]; .Target == "composer.lock" and any(.Packages[]; .Name == "phpunit/phpunit")) and
  any(.Results[]; .Type == "pnpm" and .Target == ".github/scripts/pnpm-lock.yaml" and
    any(.Packages[]; .Name == "typescript")) and
  all(.Results[]; .Vulnerabilities == null or (.Vulnerabilities | type == "array"))
' "$report" >/dev/null; then
  echo 'Trivy did not scan all package trees. Check the lockfiles and runtime ranges.' >&2
  exit 2
fi
jq '.Results[] | {Target, packages: (.Packages | length), findings: (.Vulnerabilities | length)}' \
  "$report"
if jq -e 'any(.Results[].Vulnerabilities[]?;
  (.Severity == "HIGH" or .Severity == "CRITICAL") and (.FixedVersion | length > 0))' \
  "$report" >/dev/null; then
  echo '::error::Fixable high or critical vulnerabilities found.' >&2
  marker=$(uuidgen)
  echo "::stop-commands::$marker"
  jq '.Results[].Vulnerabilities[]? | {PkgName,VulnerabilityID,Severity,FixedVersion}' "$report"
  echo "::$marker::"
  exit 1
fi
