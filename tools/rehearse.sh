#!/usr/bin/env bash
set -euo pipefail

# Builds the package of a release from the current commit, as GitHub does for Packagist, compares
# its files with the reviewed list, and installs it in an empty project. It changes nothing here.
if [[ $# -gt 1 ]]; then
  echo 'Usage: bash tools/rehearse.sh [<version>]' >&2
  exit 2
fi
cd "$(dirname "${BASH_SOURCE[0]}")/.."
declared=$(php -r 'require "src/Internal/Version.php"; echo Permit\Internal\Version::NUMBER;')
version=${1:-$declared}
work=$(mktemp -d)

# Every class belongs to the package. Any other file has to be in the list.
{
  cat tools/package-files.txt
  git ls-tree -r --name-only HEAD src | sed -n '/\.php$/p'
} | LC_ALL=C sort >"$work/expected"
git archive HEAD | tar -t | sed '/\/$/d' | LC_ALL=C sort >"$work/files"
if ! diff "$work/expected" "$work/files"; then
  echo '::error::The package has other files than src/**/*.php and tools/package-files.txt.'
  exit 1
fi

package=$work/permit-php.zip
git archive --format=zip --prefix=permit-php/ --output="$package" HEAD
mkdir "$work/repository"
git show HEAD:composer.json |
  jq --arg version "$version" --arg url "file://$package" \
    --arg shasum "$(sha1sum <"$package" | cut -d ' ' -f 1)" '
    {packages: {(.name): {($version):
      (. + {version: $version, dist: {type: "zip", url: $url, shasum: $shasum}})}}}
  ' >"$work/repository/packages.json"
bash tools/consumer.sh "$version" "file://$work/repository"
