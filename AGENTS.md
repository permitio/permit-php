# Working on Permit PHP

The Composer package is `permitio/permit-php`. The public PHP namespace is
`OpenAPI\Client`. Start with [Contributing](CONTRIBUTING.md) for the pinned tools.

- Keep the PDP and management clients separate. Test permission checks with mocked
  HTTP responses for both allowed and denied actions, bad bodies and failed requests.
- Keep the wire format and generated namespaces compatible. Update related reference
  pages when a public method or model changes.
- Use synthetic identities in tests. Never log a bearer token, raw request, response
  body or unfiltered exception. Do not send Slack previews or call a real PDP.
- Keep Composer and workflow dependency changes in their respective lockfiles.
  Publishing and credential changes are separate maintainer operations.

Run checks from the project root.

```sh
composer validate --strict
composer install --no-plugins --no-scripts --prefer-dist
composer lint
composer format:check
composer typecheck
composer test
composer audit --locked --abandoned=fail
pnpm --dir .github/scripts run check
pnpm --dir .github/scripts run test
.github/scripts/node_modules/.bin/prek run --all-files
```
