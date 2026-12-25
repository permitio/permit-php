#!/usr/bin/env bash
set -euo pipefail

# Builds the API reference in build/reference. It fails if a doc is wrong or a class is missing.
cd "$(dirname "${BASH_SOURCE[0]}")/.."
version=3.10.0
sha256=fe1e7c23ba3329aa6f19ac3c807446159a431a195ec5d9163b0c281a15105207
phar=build/phpDocumentor-$version.phar
if [[ ! -e $phar ]]; then
  mkdir -p build
  curl --fail --silent --show-error --location --proto '=https' --retry 3 --max-time 120 \
    --output "$phar" \
    "https://github.com/phpDocumentor/phpDocumentor/releases/download/v$version/phpDocumentor.phar"
fi
if [[ $(php -r 'echo hash_file("sha256", $argv[1]);' "$phar") != "$sha256" ]]; then
  echo "::error::$phar is not the expected file. Delete it and try again."
  exit 1
fi
php "$phar" --config=phpdoc.dist.xml --force --no-extensions --no-interaction --no-progress
php tools/reference-links.php src build/reference
