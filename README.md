# Permit PHP SDK

Use Permit.io to decide whether a user can perform an action in your application.
The SDK checks permissions against a policy decision point (PDP). It also includes
generated clients for managing users, roles, resources and tenants.

This branch has the old code from before 1.0.0: new projects should use version 1 from `main`
(see the [migration guide](https://github.com/permitio/permit-php/blob/main/MIGRATION.md)).

[Management API](docs/README.md) · [Contributing](CONTRIBUTING.md) · [Security](SECURITY.md)

## Install

Use PHP 8.3 or later in the PHP 8 series, with cURL, JSON and mbstring. In an existing
Composer project, add this repository as a VCS source and install the branch `legacy`.

```sh
composer config repositories.permitio vcs https://github.com/permitio/permit-php.git
composer require permitio/permit-php:dev-legacy
```

Commit your application's `composer.lock` to keep the resolved revision reproducible.
See [upgrade notes](MIGRATION.md) if your application already uses the generated client.

## Check a permission

The PHP equivalent of `check()` in other Permit SDKs is `$permit->check()`. Pass a user
key, action, resource type and tenant key, in that order. The tenant defaults to
`default` if you omit it.

For this example, use an environment where the user `alice` belongs to the tenant
`default` and the resource type `document` has a `read` action. Supply the environment
key through `PERMIT_API_KEY` in your server's secret manager. Save the following as
`check.php` alongside your application's `composer.json`.

```php
<?php

declare(strict_types=1);

use OpenAPI\Client\Permit;

require __DIR__ . '/vendor/autoload.php';

$token = getenv('PERMIT_API_KEY');
if ($token === false || trim($token) === '') {
    fwrite(STDERR, "Set PERMIT_API_KEY in the server environment.\n");
    exit(2);
}

try {
    $permit = new Permit($token, 'https://cloudpdp.api.permit.io');
    $allowed = $permit->check('alice', 'read', 'document', 'default');
} catch (Throwable) {
    fwrite(STDERR, "Permission check failed. Access denied.\n");
    exit(2);
}

echo $allowed ? "Allowed\n" : "Denied\n";
exit($allowed ? 0 : 1);
```

Run `php check.php`. The script reports the decision without modifying your policy.

| Result | Exit code | Meaning |
| --- | --- | --- |
| Allowed | 0 | The PDP permitted this action. |
| Denied | 1 | The PDP denied this action. |
| Check failed | 2 | The script could not obtain a decision. Access stays blocked. |

In an application, derive the user and tenant from authenticated server state, then
perform the protected operation only after an explicit `true` result. Set your own
trusted HTTPS base URL as the second constructor argument when using a self-hosted
PDP. HTTP is accepted only on loopback.

If you cloned the SDK, run `php quickstart/quickstart.php` after installing the locked
dependencies. This [example](quickstart/quickstart.php) also reads `PERMIT_PDP_URL`
to select a self-hosted PDP and defaults to the cloud PDP.

## Endpoints

- **Authorization** — `Permit::check()` uses the PDP's `POST /allowed` operation.
  The [generated authorization client](lib/Api/PDP/AuthorizationAPIApi.php) also
  exposes bulk checks through `isAllowedBulkAllowedBulkPost()`.
- **Management** — Use the [management API reference](docs/README.md) to create
  users, assign roles or change resources. The management host is `https://api.permit.io`.

## Models

See the [PDP models](lib/Model/PDP/) for authorization payloads and the
[management model reference](docs/Model/) for API requests and responses.

## Test a checkout

Use Composer 2.11.4 at the repository root to install the locked dependencies and run
the tests. The tests use synthetic responses and require no Permit credentials.

```sh
composer install --no-plugins --no-scripts --prefer-dist
composer test
```

See [Contributing](CONTRIBUTING.md) for the complete development checks. The SDK is
available under the [Apache License 2.0](LICENSE).
