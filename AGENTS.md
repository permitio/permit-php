# Working on Permit PHP

The Composer package is `permitio/permit-php`. The public PHP namespace is `Permit`, and
everything in `Permit\Internal` can change in any version. Start with
[Contributing](CONTRIBUTING.md) for the pinned tools.

- Test permission checks against a local stub server, for both allowed and denied actions,
  bad bodies and failed requests.
- The [spec kit](api-specs/README.md) lists the operations of the SDK. Other SDKs have the same
  copy, so change a shared file in all of them. Never edit a generated file by hand.
- Use synthetic identities in tests. Never log a bearer token, raw request, response
  body or unfiltered exception. Do not post to Slack or call a real PDP.
- Keep Composer and workflow dependency changes in their respective lockfiles.
  Publishing and credential changes are separate maintainer operations.

Run checks from the project root.

```sh
composer validate --strict
composer install --no-plugins --no-scripts --prefer-dist
composer format:check
composer typecheck
composer test
python3 api-specs/kit.py check
composer audit --locked --abandoned=fail
pnpm run check
pnpm run test
pnpm exec prek run --all-files
```
