---
name: permit-php-migrate
description: Upgrade a PHP application to the Permit SDK 1.0, from the earlier OpenAPI\Client code of permitio/permit-php or from raw HTTP calls to Permit.
---

# Upgrade a Permit PHP application

Read the [migration guide][guide]. Apply the entries that concern the application, and report the
results with their IDs.

## Every upgrade

1. Find where `composer.json` and `composer.lock` name the SDK, and run the application's tests
   before you change anything. Do not downgrade.
2. Change the code as described below.
3. Run the tests with fake replies. Review the changes of `composer.lock`. Never use live Permit
   credentials or write to a real environment.
4. Report each ID that you applied, each place that needs a decision of the owner, and what you did
   not test.

## To 1.0

1. Check that the application runs on PHP 8.3 or later, in a 64-bit build.
2. Find every call to Permit: search for `OpenAPI\Client`, `permitio/permit-php`, `api.permit.io`,
   `cloudpdp`, `7766` and `/allowed`. An application can list the package and still send its own
   HTTP requests.
3. Still on the old code, make sure that a test covers each of these calls: what it sends, the
   result, and what happens if the call fails. Add those that are missing. PHP reports a wrong class
   or method only when the line runs, so a call without a test can hide a mistake.
4. PHP-1-03, PHP-1-04 and PHP-1-05 concern every application. Look at the URL of the PDP, at the
   environment variables where the application runs, and at the time limits.
5. Before you change the dependency, search for the changes that PHP does not report:

   | Search for | Entry |
   | --- | --- |
   | `catch (` with `ApiException`, `RuntimeException`, `UnexpectedValueException`, `GuzzleException` or `Exception` around calls to Permit | PHP-1-01 |
   | `getCode()`, `getResponseBody()` and `getMessage()` on a failed call, and tests that compare a message | PHP-1-01 |
   | `->check(` with a colon in the resource, or with a variable that can hold one | PHP-1-02 |
   | `new Permit(` with one argument, and `setHost(` | PHP-1-03 |
   | `getAccessToken`, `setAccessToken(`, `getenv(`, `$_ENV` and `env(` with a name that starts with `PERMIT_` | PHP-1-04 |
   | `timeout` of a Guzzle client, and code that keeps the answer of a failed call | PHP-1-05 |
   | `'resource' =>` without a `tenant`, and policy code that reads `resource.context.tenant` | PHP-1-06 |
   | `->list` followed by `empty(`, `if (!`, `count(` or `is_array(` on the result, and lists without a page size | PHP-1-07 |
   | `new UserUpdate(` and other names that end with `Update(`, with a value that can be null | PHP-1-08 |
   | `getAttributes()`, `getContext()` and `getConditions()` followed by `->`, and large integers in attributes | PHP-1-09 |
   | `AttributeType::`, `ConditionSetType::`, `ElementsType::`, `MemberAccessLevel::`, `MemberAccessObj::` and `APIKeyOwnerType::` | PHP-1-10 |
   | `proxy`, `HTTP_PROXY`, `HTTPS_PROXY` and `allow_redirects` | PHP-1-11 |
   | `404` after a delete or an unassign, and jobs that try a removal again | PHP-1-12 |
   | `(string)`, `echo`, `print_r(`, `var_dump(`, `json_encode(` and `sprintf(` with a model, also in tests | PHP-1-13 |
   | `getSecret()`, `getToken()` and `getRedirectUrl()` | PHP-1-13 |
   | `->delete` and `->get` with a project and an environment as first arguments, and `->listTenantUsers(` | PHP-1-14 |
   | Keys, actions, tenants and filters that can be blank, null or empty, and keys with a slash | PHP-1-15 |
   | `getCreatedAt()`, `getUpdatedAt()`, `getTimestamp()` and `getLastUsedAt()` followed by `modify(`, `add(`, `sub(` or `setTime`, and `\DateTime` as a type | PHP-1-16 |
   | `isset(`, `??` and `[` on a model. The old name of a field finds nothing and is not reported | PHP-1-25 |

6. Change the dependency with PHP-1-20, and then all calls in the same step:
   - the client: PHP-1-21, PHP-1-22 and PHP-1-28
   - permission checks: PHP-1-23. A fourth argument of `->check(` is the tenant in the old code.
   - calls to the Permit API: PHP-1-24, PHP-1-25 and PHP-1-26. Take the project and the environment
     out of each call when you change its name. They are the first two arguments, but not in
     `listTenantUsers`, `deleteElementsConfig` and `updateElementsConfig`.
   - `Async(`, `WithHttpInfo(` and names that end with `Request(`: PHP-1-27
   - calls that 1.0 does not have: PHP-1-29. Ask the owner before you remove what they did.
   - requests with an HTTP library: PHP-1-30
7. Run a static analyser if the project has one. PHPStan reports old classes, old methods, wrong
   types and arguments that a method does not have.
8. Test a user who is allowed, a user who is denied, and a PDP that cannot be reached. The last one
   must not give access. Build the client of the tests with `RetryPolicy::none()`, so that they do
   not wait for repeats. If the application only manages users, roles or other data, test each call
   with a failure instead.
9. Search again for `OpenAPI\Client`. Remove `guzzlehttp/guzzle` and `guzzlehttp/psr7` only if
   nothing else in the application uses them.

[guide]: https://github.com/permitio/permit-php/blob/main/MIGRATION.md
