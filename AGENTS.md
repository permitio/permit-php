# Working on the Permit.io PHP SDK

The Composer package is `permitio/permit-php` and the namespace is `Permit`. Everything in
`Permit\Internal` can change in any version. [Contributing](CONTRIBUTING.md) has the tools and their
versions. Run the checks from the root of the repository:

```sh
composer install --no-plugins --no-scripts
composer format
composer typecheck
vendor/bin/phpunit tests/Service/UsersServiceTest.php
pnpm run check && pnpm run test
pnpm exec prek run --all-files
```

- The SDK needs PHP 8.3 and no other package. Do not use a function that only a later PHP has.
- A failed call always throws. Never turn a failure or an unclear reply into a decision. See
  [Decisions](docs/decisions.md).
- Follow [Add an API operation](docs/adding-operations.md) to add a method. The [spec
  kit](api-specs/README.md) lists the operations. Other SDKs have the same copy, so change a shared
  file in all of them.
- Never edit `src/Model` or `tests/Generated`. Change the spec kit, run `composer models`, and
  commit both together.
- Within a major version, keep every public name, type and parameter name. After an intended change,
  run `composer api` and commit `api/permit-php.txt`.
- Test calls against the local stub server: allowed and denied decisions, bad bodies and failed
  requests. Use synthetic users. Never log an API key, a whole reply or an exception that is not
  cleaned.
- Do not call a real PDP or the Permit API, and do not post to Slack.
- A tag is a release on Packagist. Never create one, and never start or approve a release without
  the word of a maintainer. See [Publishing](PUBLISHING.md).
- Commit lockfiles with a change of the development tools.
- To move an application to version 1.0.0, follow [MIGRATION.md](MIGRATION.md).
