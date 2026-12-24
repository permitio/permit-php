# Contributing to Permit PHP

Open a pull request against `main`. Describe the change and include the steps you used
to verify it. Include a test for each bug fix. Follow the [code of conduct](CODE_OF_CONDUCT.md)
and report vulnerabilities [privately](SECURITY.md).

## Set up a checkout

Use PHP 8.3–8.5 with cURL, mbstring, JSON, DOM, XML, tokenizer and pcntl, plus Composer 2.11.4
and Python 3.11 or later.
This matches CI and honors the seven-day cooldown in [composer.json](composer.json).
The [private Node package](package.json) pins Node.js, pnpm and prek for
[workflow scripts](.github/scripts/). Run pnpm at the repository root. The workflow
tests also use Git, Bash, jq and OpenSSL.

Run these commands from the repository root.

```sh
composer validate --strict
composer audit --locked --abandoned=fail --no-plugins --no-scripts
composer install --prefer-dist --no-plugins --no-scripts
pnpm audit --audit-level=moderate
pnpm install --frozen-lockfile --ignore-scripts
pnpm exec prek install
```

## Validate a change

```sh
composer format:check
composer typecheck
composer test
python3 api-specs/kit.py check
pnpm run check
pnpm run test
pnpm exec prek run --all-files
```

Run `composer format` to apply PHP formatting. Composer loads the library from `src/`
via PSR-4. There is no separate compilation step. The tests run without an API key.

The [spec kit](api-specs/README.md) in `api-specs/` describes the operations of the API and the
PDP. Other SDKs have the same copy. Use synthetic fixtures in tests and keep credentials and raw
API responses out of diagnostics.

The library needs no Composer package at run time. Commit lockfiles with dependency changes. A
weekly scan checks both lockfiles and the Git history.

The workflows post to Slack with the shared action `slack-notify` of
[permitio/actions](https://github.com/permitio/actions). The `config` of the step says what
the message reports. With `dry-run: true` the action posts nothing and has the message in
its output `payload`. Do not print the message of the security scan in a public log.

## Distribution

Applications install the `dev-main` branch through Composer's VCS support. Merging
changes makes them available to applications when their maintainers update the
dependency. Existing lockfiles continue to select their recorded revision. There is
no package publication workflow or required release step for a pull request.
