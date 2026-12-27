#!/usr/bin/env bash
set -euo pipefail

# Builds the site with the guides and the API reference in build/reference. It fails if a doc is
# wrong, a class is missing or a link leads nowhere.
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
if ! shasum -a 256 --check <<<"$sha256  $phar"; then
  echo "::error::$phar is not the expected file. Delete it and try again."
  exit 1
fi
php tools/guides.php . build/guide
php "$phar" --config=phpdoc.dist.xml --force --no-extensions --no-interaction --no-progress 2>&1 |
  tee build/phpDocumentor.log
# phpDocumentor reports success also after a warning, which is any line that is not one of these.
if grep -Evx '(phpDocumentor .*|Parsing source files|Applying transformations .*|All done .*)?' \
  build/phpDocumentor.log; then
  echo "::error::phpDocumentor gave the warnings above."
  exit 1
fi
php tools/reference-links.php src build/reference
