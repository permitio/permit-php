# Contributing to Permit PHP

Open a pull request against `main`. Describe the change and include the steps you used
to verify it. Include a test for each bug fix. Follow the [code of conduct](CODE_OF_CONDUCT.md)
and report vulnerabilities [privately](SECURITY.md).

## Set up a checkout

Use PHP 8.3–8.5 with cURL, mbstring, JSON, DOM, XML and tokenizer, plus Composer 2.11.4.
This matches CI and honors the seven-day cooldown in [composer.json](composer.json).
The [workflow tools](.github/scripts/package.json) pin Node.js, pnpm and prek. You also
need Git, Bash, jq and OpenSSL for the workflow tests.

Run these commands from the repository root.

```sh
composer validate --strict
composer audit --locked --abandoned=fail --no-plugins --no-scripts
composer install --prefer-dist --no-plugins --no-scripts
pnpm --dir .github/scripts audit --audit-level=moderate
pnpm --dir .github/scripts install --frozen-lockfile --ignore-scripts
.github/scripts/node_modules/.bin/prek install
```

## Validate a change

```sh
composer lint
composer format:check
composer typecheck
composer test
pnpm --dir .github/scripts run check
pnpm --dir .github/scripts run test
.github/scripts/node_modules/.bin/prek run --all-files
```

Run `composer format` to apply PHP formatting. Composer loads the library from `lib/`
via PSR-4. There is no separate compilation step. The tests run without an API key.

The generated clients and models live under `lib/Api` and `lib/Model`. Check call
signatures and request and response formats when changing them. Keep examples in
[the API reference](docs/README.md) aligned with the generated classes. Use synthetic
fixtures in tests and keep credentials and raw API responses out of diagnostics.

Commit lockfiles with dependency changes. CI checks the locked packages and resolves
the highest and lowest compatible runtime dependencies. A weekly scan checks both
lockfiles, the runtime dependency ranges and the Git history. To preview weekly
notifications locally, run `node .github/scripts/slack-previews.ts`. This command uses
a fake transport and writes ignored JSON files.

## Distribution

Applications install the `dev-main` branch through Composer's VCS support. Merging
changes makes them available to applications when their maintainers update the
dependency. Existing lockfiles continue to select their recorded revision. There is
no package publication workflow or required release step for a pull request.
