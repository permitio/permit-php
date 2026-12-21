# Upgrading an existing checkout

## PHP and dependencies

Use PHP 8.3 or later in the PHP 8 series with the cURL, JSON and mbstring extensions.
Check your application's compatibility with `guzzlehttp/guzzle` 8 and `guzzlehttp/psr7` 3
before updating its Composer lockfile. Use `composer why-not` to inspect conflicts.

The SDK uses a single Composer project at the repository root. Install dependencies
there and load `vendor/autoload.php` from that project. Existing applications can
continue to use the `OpenAPI\Client` namespace.

## Permission checks

Use the [check example](README.md#check-a-permission) for a resource-type decision.
If you previously called `AuthorizationAPIApi::isAllowedAllowedPost()` directly, pass
the same user key, action, resource type and tenant key to `$permit->check()`. It returns
a boolean. Keep the generated client when your request needs additional context or a
bulk decision.

Use a trusted PDP host for checks and a separate configuration for management calls.
Test allowed and denied actions and confirm your application blocks access on a timeout
or malformed response before deploying a new revision.
