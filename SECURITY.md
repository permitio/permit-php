# Security policy

## Report a vulnerability privately

Use [Report a vulnerability][report] in the **Security** tab of the repository. If the form is
unavailable, write to <support@permit.io>. Keep the details out of public issues and pull requests.

Include the version of the SDK, or the commit from your `composer.lock`, the versions of PHP and of
libcurl (`php -r 'echo curl_version()["version"];'`), the methods that you call, what you expected
and what happened, and the shortest code that shows it. Use synthetic users, resources and tenants.
Remove API keys, authorization headers, whole replies, customer data and private host names from
logs.

If a credential was exposed, contact its owner at once, so that it can be revoked and replaced. The
report needs the file, the line and the commit, and never the credential.

## Supported versions and disclosure

| Version | Security fixes |
| --- | --- |
| 1.x | Yes, in a new version |
| `dev-main` from before 1.0.0, and the branch `legacy` | No. The [migration guide](MIGRATION.md) describes the move to 1.x. |

The maintainers answer a report within 7 days. They confirm the impact privately, and release a fix
or publish an advisory within 90 days of the report. They agree on the date of the disclosure with
you. Keep the details private until then.

## Verify a release

GitHub signs which commit each release has, and nobody can move its tag afterwards. With the [GitHub
CLI](https://cli.github.com) you can check this signature:

```sh
gh release verify 1.0.0 --repo permitio/permit-php
```

The output has the commit of the tag. Compare it with the one that Composer installed:

```sh
composer show permitio/permit-php --format=json | jq -r .source.reference
```

Commit `composer.lock` in your application. It has this commit too, so each `composer install` takes
the same code.

## Protect the client

- Keep API keys on the server, and use a separate environment of Permit for tests.
- Use `https:` for a PDP or an API that is not on the same machine, and keep the check of
  certificates on.
- Take the user and the tenant from the session that your application authenticated.
- A call that fails throws. Deny access if a check throws, and never treat the exception as a
  decision.
- The cloud PDP does not evaluate attribute-based rules, and its reply does not say so. Use the PDP
  container if your policy has such rules.

[report]: https://github.com/permitio/permit-php/security/advisories/new
