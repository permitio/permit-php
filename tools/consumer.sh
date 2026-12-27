#!/usr/bin/env bash
set -euo pipefail

# Installs one version of the package in an empty project, and runs examples/check.php there against
# a stand-in for the PDP. The installed files have to be those that a release of this commit has.
if [[ $# -lt 1 || $# -gt 2 ]]; then
  echo 'Usage: bash tools/consumer.sh <version> [<URL of a repository in place of Packagist>]' >&2
  exit 2
fi
version=$1
repository=${2:-}
cd "$(dirname "${BASH_SOURCE[0]}")/.."
work=$(mktemp -d)
project=$work/project
mkdir -p "$project/examples" "$work/expected"

jq -n --arg version "$version" --arg repository "$repository" '
  {require: {"permitio/permit-php": $version}} + if $repository == "" then {} else
    {repositories: [{type: "composer", url: $repository}, {"packagist.org": false}]} end
' >"$project/composer.json"
# Settings of this machine must not count, and the version can be some seconds old.
export COMPOSER_HOME=$work/composer COMPOSER_POLICY_COOLDOWN_PERIOD=0
composer update --working-dir="$project" --no-cache --prefer-dist --optimize-autoloader \
  --no-interaction --no-progress --no-plugins --no-scripts

if ! jq -e --arg version "$version" '
  [.packages[] | [.name, .version, ."installation-source"]] ==
    [["permitio/permit-php", $version, "dist"]]
' "$project/vendor/composer/installed.json" >/dev/null; then
  echo "::error::The project has other packages than permitio/permit-php $version."
  exit 1
fi
git archive HEAD | tar -x -C "$work/expected"
diff -r "$work/expected" "$project/vendor/permitio/permit-php"

# Any value works, because the key goes only to the process below.
export PERMIT_API_KEY=example
: >"$work/pdp.log"
php -S 127.0.0.1:0 tools/stub-pdp.php >"$work/pdp.log" 2>&1 &
server=$!
trap 'kill "$server"' EXIT
for _ in {1..50}; do
  url=$(sed -n 's|.*(\(http://[0-9.:]*\)) started.*|\1|p' "$work/pdp.log")
  if [[ -n $url ]]; then break; fi
  sleep 0.1
done
if [[ -z $url ]]; then
  cat "$work/pdp.log"
  echo '::error::The stand-in for the PDP did not start.'
  exit 1
fi

cp examples/check.php "$project/examples/check.php"
PERMIT_PDP_URL=$url php -d display_errors=1 -d error_reporting=-1 \
  "$project/examples/check.php" >"$work/output"
sed '1,/^\/\/ Output:$/d; s|^// ||' examples/check.php >"$work/expected-output"
diff "$work/expected-output" "$work/output"
echo "Installed permitio/permit-php $version on PHP $(php -r 'echo PHP_VERSION;') and used it"
