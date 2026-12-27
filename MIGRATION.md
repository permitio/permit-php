# Upgrade the PHP SDK

Version 1.0.0 is the first release of this SDK, and its public API is new. This guide is for code
that was written before it. Each change has an ID that stays the same, such as `PHP-1-01`.

| Your application uses | Read |
| --- | --- |
| The classes `OpenAPI\Client\Api\*Api` | Everything up to [From raw HTTP calls](#from-raw-http-calls) |
| `OpenAPI\Client\Permit` with its method `check()` | [Changes that PHP does not report](#changes-that-php-does-not-report), [PHP-1-20](#php-1-20--install), [PHP-1-21](#php-1-21--one-client) and [PHP-1-23](#php-1-23--permission-checks) |
| Requests to the Permit API or the PDP with an HTTP library | [From raw HTTP calls](#from-raw-http-calls) |

An agent can apply this guide with the [migration skill][skill].

## Before you start

1. Run the application on PHP 8.3 or later, in a 64-bit build.
2. Make sure that a test covers each call to Permit: what it sends, what your code does with the
   result, and what happens if the call fails. PHP reports a wrong class or method only when the
   line runs.
3. Read [the changes that PHP does not report](#changes-that-php-does-not-report) first. Search your
   code for each of them.
4. Change the dependency and all calls in one step. The package has the same name as before, so an
   application can't have both versions.

A static analyser, such as PHPStan, finds old class names, old methods and wrong types without
running the code. It is worth using for this upgrade, also if your project has none.

The samples show the new code under "1.0:", with `$permit` as the client of
[PHP-1-21](#php-1-21--one-client). These are the namespaces of the SDK:

| Namespace | Holds |
| --- | --- |
| `Permit` | The client, its settings, `CheckUser`, `CheckResource`, `CheckRequest`, `Page` and `Secret` |
| `Permit\Exception` | What a failed call throws |
| `Permit\Model` | What calls to the Permit API take and return |
| `Permit\Filter` | The filters of lists |

## Changes that PHP does not report

### PHP-1-01 · Failed calls throw other classes

In 1.0 every call that fails throws a `PermitException`. PHP does not check the name of the class in
a `catch`, so a block with an old name stays in the code and never runs. The exception then goes up
to the caller. If the block denies access, look at what the caller does with an exception.

Look at every `catch` around a call to the SDK, and keep the operation protected when a call fails.
`false` always means that the PDP denied the action.

Before:

```php
use OpenAPI\Client\ApiException;

try {
    $allowed = $pdp->isAllowedAllowedPost($query)->getAllow();
} catch (ApiException $e) {
    $reason = $e->getMessage();
    $allowed = false;
}
```

1.0:

```php
use Permit\Exception\PermitException;

try {
    $allowed = $permit->check('alice', 'read', 'document');
} catch (PermitException $e) {
    $reason = $e->getMessage();
    $allowed = false;
}
```

| Before | 1.0 |
| --- | --- |
| `OpenAPI\Client\ApiException` for an error reply | `ApiException`, or its subclass for the status |
| `OpenAPI\Client\ApiException` for a call without a reply | `ConnectionException`, or its subclass `TimeoutException` |
| `\RuntimeException` from `check()` | The same block still runs, because `PermitException` extends `\RuntimeException`. |
| `\UnexpectedValueException` from `check()` | `UnexpectedResponseException` |
| `\InvalidArgumentException` from `check()` | The same class, also for all other calls. It is not a `PermitException`. |
| `GuzzleHttp\Exception\GuzzleException` | None. A failed call throws only a `PermitException`. |
| `$e->getCode()` | `$e->getCode()` or `$e->status` |
| `$e->getResponseBody()`, `$e->getResponseObject()` | `$e->errorCode`, `$e->detail`, `$e->requestId` and `$e->additionalInfo`. The raw body is not available. |
| `$e->getResponseHeaders()` | `$e->requestId`, and `$e->retryAfter` of a `RateLimitedException` |

The subclasses of `ApiException` are `UnauthorizedException` (401), `ForbiddenException` (403),
`NotFoundException` (404), `ConflictException` (409), `ValidationException` (422),
`RateLimitedException` (429) and `ServerException` (500 to 599). Use the class, `status` and
`errorCode`, and not the text of the message. It can change.

### PHP-1-02 · A text such as `document:doc-1` names one object

In 1.0 the part before the first colon is the resource type, and the rest is the key of the object.
So `check('alice', 'read', 'document:doc-1')` asks about the object `doc-1`, and the answer can be
another one than before. A type can't have a colon.

Before:

```php
$allowed = $permit->check('alice', 'read', 'document:doc-1', 'acme');
```

1.0:

```php
use Permit\CheckResource;

$document = new CheckResource('document', 'doc-1', tenant: 'acme');
$allowed = $permit->check('alice', 'read', $document);
```

`new CheckResource('document:doc-1')` throws an `\InvalidArgumentException`, because there the type
and the key are separate arguments. `CheckResource::of('document:doc-1')` reads the text. A text
that ends with the colon, such as `document:`, also throws. Your code can build it from an empty ID.

### PHP-1-03 · The PDP is on localhost unless you name another one

In 1.0 the client asks the PDP at `http://localhost:7766` if neither the argument `pdpUrl` nor the
environment variable `PERMIT_PDP_URL` names another one. Pass the URL to go on with the cloud PDP.
If no PDP answers at the URL, a check throws a `ConnectionException`.

Before:

```php
$permit = new \OpenAPI\Client\Permit($apiKey);
```

1.0:

```php
use Permit\Permit;

$permit = new Permit($apiKey, 'https://cloudpdp.api.permit.io');
```

The cloud PDP does not evaluate attribute-based rules. For these, run the PDP container. See
[Choose a PDP](README.md#choose-a-pdp).

### PHP-1-04 · The client reads three environment variables

| Variable | Used if this argument is not given |
| --- | --- |
| `PERMIT_API_KEY` | `apiKey` |
| `PERMIT_PDP_URL` | `pdpUrl` |
| `PERMIT_API_URL` | `apiUrl` |

Check that these variables hold the right values where the application runs. An empty variable
counts as not set. An empty text in code is an error.

The client reads them with `getenv()`, and does not see a value that is only in `$_ENV` or
`$_SERVER`, as some loaders of `.env` files do. In Laravel and Symfony, pass the settings from the
configuration of the framework. See
[Laravel, Symfony and workers](README.md#laravel-symfony-and-workers).

Before:

```php
use OpenAPI\Client\Configuration;

$config = Configuration::getDefaultConfiguration()
    ->setAccessToken(getenv('PERMIT_API_KEY'))
    ->setHost('https://api.permit.io');
```

1.0:

```php
use Permit\Permit;

$permit = new Permit();
```

### PHP-1-05 · One time limit for a call, and repeats

In 1.0 each call has one limit of 30 seconds, for connecting, every attempt, the waits between them
and reading the reply. Before a call throws, the client sends the request again up to 3 times:

- After status 429 it does this for every request except `apiKeys()->rotateSecret`.
- After status 500, 502, 503 or 504 or a lost connection it does so only if sending twice is safe.
  That includes reads, deletes and checks, `users()->sync`, assigning a role and creating a
  relationship tuple. It excludes any other `create`, and an `update`.
- It never does this when the time is over.

[What is sent again](docs/http-client.md#what-is-sent-again) has the complete rules. If the PDP is
down, a check takes longer to throw than one attempt does. Where a user waits for the answer, set a
short `pdpTimeout`.

Before:

```php
use OpenAPI\Client\Api\PDP\AuthorizationAPIApi;

$http = new \GuzzleHttp\Client(['timeout' => 3]);
$pdp = new AuthorizationAPIApi($http, $config);
```

1.0:

```php
use Permit\ClientOptions;
use Permit\Permit;
use Permit\RetryPolicy;

$permit = new Permit($apiKey, $pdpUrl, options: new ClientOptions(
    apiTimeout: 10.0,
    pdpTimeout: 3.0,
    retry: new RetryPolicy(retries: 1, maxWait: 0.5),
));
```

`RetryPolicy::none()` turns the repeats off. `$permit->withTimeout(1.0)` returns a client with
another limit, on the same connections.

### PHP-1-06 · A resource without a tenant is in the default tenant

In 1.0 `check`, `bulkCheck`, `filterObjects` and `getAuthorizedUsers` send the tenant `default` for
a resource that names none. They also put the tenant into the context of the resource, where your
own policy code can read it as `input.resource.context.tenant`.

Name the tenant of each resource. If your application has several tenants, build the client with
`defaultTenant: null`. A check without a tenant then throws an `\InvalidArgumentException`, so you
find the calls that name none.

Before:

```php
use OpenAPI\Client\Model\PDP\Query;

$query = new Query([
    'user' => ['key' => 'alice'],
    'action' => 'read',
    'resource' => ['type' => 'document', 'key' => 'doc-1'],
]);
$allowed = $pdp->isAllowedAllowedPost($query)->getAllow();
```

1.0:

```php
use Permit\CheckResource;
use Permit\ClientOptions;
use Permit\Permit;

$permit = new Permit($apiKey, $pdpUrl, options: new ClientOptions(defaultTenant: null));
$document = new CheckResource('document', 'doc-1', tenant: 'acme');
$allowed = $permit->check('alice', 'read', $document);
```

### PHP-1-07 · A list is one page, with 30 items by default

In 1.0 `list` returns a `Page`. It has 30 items if you don't say `perPage`. To read every item, use
`all`, which asks for the next page when the loop gets there.

A `Page` is an object, so it is true also when it has no items: `if (!$roles)` and `empty($roles)`
never find an empty one. Use `count()`, or compare `$page->items` with `[]`.

Before:

```php
$roles = $rolesApi->listRoles($project, $environment, 1, 100);
$hasRoles = !empty($roles);
foreach ($roles as $role) {
    $names[] = $role->getName();
}
```

1.0:

```php
$roles = $permit->roles()->list(perPage: 100);
$hasRoles = count($roles) > 0;
foreach ($permit->roles()->all() as $role) {
    $names[] = $role->name;
}
```

[PHP-1-26](#php-1-26--lists) has more about lists.

### PHP-1-08 · Null in an update clears the field

In 1.0 an update tells three things apart:

| In `new UserUpdate(...)` | Does |
| --- | --- |
| `email: 'alice@example.com'` | Sets the email |
| `email: null` | Clears the email |
| Nothing, or `email: NotSet::Value` | Keeps the email |

So a variable that is null when there is nothing to change now clears the stored value. Pass
`NotSet::Value` in its place. Null for a field that can't be cleared throws a `\TypeError`.

In a create, null is left out for `email`, `firstName` and `lastName` of a `UserCreate`, and for the
`description` in a create of one object, such as a `RoleCreate`. Null in any other optional field of
a create throws a `\TypeError`, also for the `description` of a `RoleCreateBulk`, which
`roles()->bulkReplace` takes. Without a value, pass `NotSet::Value`, as in
`new UserRoleCreate('editor', tenant: $tenant ?? NotSet::Value)`. A role without a resource instance
counts in the whole tenant, so check first that this is what you mean.

Before:

```php
use OpenAPI\Client\Model\UserUpdate;

$changes = new UserUpdate(['email' => $email, 'first_name' => $firstName]);
$usersApi->updateUser($project, $environment, 'alice', $changes);
```

1.0:

```php
use Permit\Model\UserUpdate;
use Permit\NotSet;

$changes = new UserUpdate(
    email: $email ?? NotSet::Value,
    firstName: $firstName ?? NotSet::Value,
);
$permit->users()->update('alice', $changes);
```

### PHP-1-09 · Attributes are arrays at every depth

In 1.0 an object inside the attributes of a reply is an array with names. An integer of more than 64
bits is a text with all of its digits. An empty object is a `\stdClass`, and an empty list is `[]`.
The same applies to other free-form data, such as the `context` of an audit log.

Before:

```php
$city = $tenant->getAttributes()['address']->city ?? null;
```

1.0:

```php
$address = $tenant->attributes['address'] ?? null;
$city = is_array($address) ? $address['city'] ?? null : null;
```

What you send follows the same rules. Inside the attributes, `[]` is an empty list. For an empty
object, write `new \stdClass()`. `array_filter` leaves gaps in the keys of a list, and PHP then
takes it for an array with names, so put `array_values` around it.

### PHP-1-10 · Enum values of a reply are texts

In 1.0 a value such as the type of an attribute is a text in a reply. The enums, such as
`AttributeType`, are for what you send, and `AttributeType::Number` is an object. So
`$attribute->type === AttributeType::Number` is always false. Compare with its `value`.

Before:

```php
use OpenAPI\Client\Model\AttributeType;

$isNumber = $attribute->getType() === AttributeType::NUMBER;
```

1.0:

```php
use Permit\Model\AttributeType;

$isNumber = $attribute->type === AttributeType::Number->value;
```

The API can add a value, and a reply then has its text. `AttributeType::tryFrom($attribute->type)`
gives the case, or null for a value that this version does not know. A request takes the case or the
text.

| Before | 1.0 |
| --- | --- |
| `AttributeType::BOOL`, `NUMBER`, `STRING`, `TIME`, `_ARRAY`, `JSON` | `AttributeType::Bool`, `AttributeType::Number`, `AttributeType::String`, `AttributeType::Time`, `AttributeType::Array`, `AttributeType::Json` |
| `ConditionSetType::USERSET`, `RESOURCESET` | `ConditionSetType::Userset`, `ConditionSetType::Resourceset` |
| `ElementsType::USER_MANAGEMENT`, `AUDIT_LOG`, `APPROVAL_FLOW` | `ElementsType::UserManagement`, `ElementsType::AuditLog`, `ElementsType::ApprovalFlow` |
| `MemberAccessLevel::ADMIN`, `WRITE`, `READ` | `MemberAccessLevel::Admin`, `MemberAccessLevel::Write`, `MemberAccessLevel::Read` |
| `MemberAccessObj::ORG`, `PROJECT`, `ENV` | `ApiKeyObjectType::Org`, `ApiKeyObjectType::Project`, `ApiKeyObjectType::Env` |
| `APIKeyOwnerType::PDP_CONFIG`, `MEMBER`, `ELEMENTS` | `ApiKeyOwnerType::PdpConfig`, `ApiKeyOwnerType::Member`, `ApiKeyOwnerType::Elements` |

### PHP-1-11 · Redirects and proxies

In 1.0 a redirect throws an `UnexpectedResponseException`, and the client does not follow it. Use
the final address as the URL of the PDP and of the API.

For an `https:` URL, the client uses the proxy that the environment of the PHP process names. An
`http:` URL never uses a proxy, and neither do `localhost`, `127.x.x.x` and `[::1]`. The client has
no setting for a proxy. See [Proxies](docs/http-client.md#proxies).

Before:

```php
$http = new \GuzzleHttp\Client(['proxy' => 'http://proxy.example.com:8080']);
```

1.0:

```sh
export https_proxy=http://proxy.example.com:8080
```

### PHP-1-12 · A repeated delete succeeds when the object is gone

If a request to delete one object ends without a clear answer, the client sends it again, see
[PHP-1-05](#php-1-05--one-time-limit-for-a-call-and-repeats). If the next attempt finds no such
object, the call succeeds, because the first one can have deleted it. It also succeeds then if the
key was wrong, because the client can't tell the difference.

Without such an earlier attempt, a delete of an object that does not exist throws a
`NotFoundException`. A removal that names several things, such as `users()->unassignRole` and
`roleAssignments()->unassign`, throws it in both cases. Code that tries a failed removal again later
has to take this exception as done.

Before:

```php
try {
    $usersApi->deleteUser($project, $environment, 'alice');
} catch (\OpenAPI\Client\ApiException $e) {
    if ($e->getCode() !== 404) {
        throw $e;
    }
}
```

1.0:

```php
use Permit\Exception\NotFoundException;

try {
    $permit->users()->delete('alice');
} catch (NotFoundException) {
    // The user is gone already.
}
```

### PHP-1-13 · Text forms hide personal data and credentials

In 1.0 `(string) $user`, `"{$user}"`, `var_dump($user)` and `print_r($user)` are for logs. They show
`[REDACTED]` in place of names, email addresses, attributes and other free-form data. The text is
one line that starts with the name of the class, and is not JSON. Do not read values from it, also
not in a test. The properties have the values.

`json_encode($user)` has all data except credentials, with the names of the API, such as
`first_name`. A field without a value is null there, and a time has microseconds.

A credential, such as the secret of a new API key or the URL of a login, is a `Secret`. No form
shows it. Read it with `reveal()`.

Before:

```php
$json = (string) $usersApi->getUser($project, $environment, 'alice');
$secret = $keysApi->createApiKey($newKey)->getSecret();
```

1.0:

```php
$json = json_encode($permit->users()->get('alice'), JSON_THROW_ON_ERROR);
$secret = $permit->apiKeys()->create($newKey)->secret?->reveal();
```

### PHP-1-14 · PHP ignores arguments that a method does not have

In 1.0 the calls take no project and no environment, see
[PHP-1-22](#php-1-22--project-and-environment). PHP runs a call that still passes them, and drops
the arguments at the end. `$permit->users()->delete($project, $environment, 'alice')` would delete
the user whose key is that of the project.

Take both arguments out in the same step in which you change the name of the method. This concerns
the methods that take only keys: `get`, `delete` and `tenants()->removeUser`. The others throw a
`\TypeError`.

The project and the environment are not always the first two arguments. The old
`listTenantUsers($project, 'acme', $environment)` has the tenant between them. If you keep the
environment and take out the tenant, PHP does not report it, and the list is empty when there is no
tenant with that key.

Before:

```php
$usersApi->deleteUser($project, $environment, 'alice');
$tenantsApi->deleteTenantUser($project, $environment, 'acme', 'alice');
```

1.0:

```php
$permit->users()->delete('alice');
$permit->tenants()->removeUser('acme', 'alice');
```

### PHP-1-15 · Blank keys and empty filters throw

In 1.0 these values throw before anything is sent:

| Value | Throws |
| --- | --- |
| A blank key of a user, a resource or a tenant in a check, and a blank action | `\InvalidArgumentException` |
| A blank key as an argument of a method, such as in `users()->get('')` | `\InvalidArgumentException` |
| A blank tenant or resource instance of a role or an invite | `\InvalidArgumentException` |
| A blank text in a filter. Only the `role` of a `UserFilter` and of a `TenantUserFilter` can be empty. | `\InvalidArgumentException` |
| A `resourceId` in a `ConditionSetCreate` without the type `resourceset` | `\InvalidArgumentException` |
| A blank credential in a `ProxyConfigSecret` | `\InvalidArgumentException` |
| Null as `key` or `tenant` of a `CheckResource`, in a filter, or in most fields of a create | `\TypeError` |
| An empty list in `getUserPermissions`, or in a `RoleAssignmentFilter` | `\InvalidArgumentException` |
| A key in a URL that has a slash or a control character, or is `.` or `..` | `\InvalidArgumentException` |
| An empty API key, and a URL with a user, a password, a query or a fragment | `\InvalidArgumentException`, when you create the client |

Neither class is a `PermitException`, so a `catch` for failed calls does not handle them. Check
values that come from a request before you use them. If your list of tenants is empty because the
user may see none, do not make the call. If the key of an object has a slash, use its ID.

Before:

```php
$resource = ['type' => 'document', 'key' => $id, 'tenant' => 'acme'];
$query = new Query(['user' => ['key' => 'alice'], 'action' => 'read', 'resource' => $resource]);
$allowed = $pdp->isAllowedAllowedPost($query)->getAllow();
```

1.0:

```php
use Permit\CheckResource;

$allowed = $id !== null && $permit->check(
    'alice',
    'read',
    new CheckResource('document', $id, tenant: 'acme'),
);
```

### PHP-1-16 · Dates do not change

In 1.0 a date is a `\DateTimeImmutable`. Its methods, such as `modify`, `add` and `setTimezone`,
return a new date and leave the old one as it is. PHP does not report a result that nobody uses.

Before:

```php
$expires = $role->getCreatedAt();
$expires->modify('+90 days');
```

1.0:

```php
$expires = $role->createdAt->modify('+90 days');
```

A function of your own with the type `\DateTime` throws a `\TypeError` for such a date. Use
`\DateTimeInterface`.

## Setup

### PHP-1-20 · Install

1.0 needs PHP 8.3 or later in a 64-bit build, with the extensions `curl` and `json`. It brings no
other package.

Before:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/permitio/permit-php.git" }
    ],
    "require": {
        "permitio/permit-php": "*@dev"
    }
}
```

1.0:

```json
{
    "require": {
        "permitio/permit-php": "^1.0"
    }
}
```

1. Delete the entry for this SDK from `repositories` in `composer.json`. The package comes from
   Packagist.
2. Run `composer require permitio/permit-php:^1.0`.
3. If your own code uses Guzzle, declare it with `composer require guzzlehttp/guzzle`. Do the same
   for `guzzlehttp/psr7`.

With `dev-main` or `*@dev`, `composer install` keeps the commit of your `composer.lock`, and
`composer update` takes the newest one. So an update also brings the new API. If you can't migrate
yet, keep the entry in `repositories` and run `composer require permitio/permit-php:dev-legacy`. The
branch `legacy` has the old code and gets no changes. It needs PHP 8.3 and Guzzle 8. An application
with Guzzle 7, such as one on Laravel 12, can't install it. There, keep the commit of your
`composer.lock`, and update other packages by name, such as `composer update vendor/package`.

### PHP-1-21 · One client

In 1.0 the class `Permit` is the client for the PDP and for the Permit API. The groups of calls are
its methods.

Before:

```php
use OpenAPI\Client\Api\PDP\AuthorizationAPIApi;
use OpenAPI\Client\Api\UsersApi;
use OpenAPI\Client\Configuration;

$apiConfig = (new Configuration())->setAccessToken($apiKey)->setHost('https://api.permit.io');
$pdpConfig = (new Configuration())->setAccessToken($apiKey)->setHost($pdpUrl);
$usersApi = new UsersApi(new \GuzzleHttp\Client(), $apiConfig);
$pdp = new AuthorizationAPIApi(new \GuzzleHttp\Client(), $pdpConfig);
```

1.0:

```php
use Permit\Permit;

$permit = new Permit($apiKey, $pdpUrl);
$users = $permit->users();
```

Create one client for the application and keep it, because it holds the connections. It can't
change: `withScope` and `withTimeout` return another client on the same connections.

| Before | 1.0 |
| --- | --- |
| `setAccessToken($apiKey)` | The argument `apiKey` |
| `setHost($url)` for the PDP | The argument `pdpUrl`, without the path of a call |
| `setHost($url)` for the Permit API | The argument `apiUrl`. Leave it out for `https://api.permit.io`. |
| `Configuration::getDefaultConfiguration()` | None. Pass the client to the code that needs it. |
| `setDebug(true)`, `setDebugFile($path)` | The option `logger`, see [PHP-1-28](#php-1-28--your-own-http-client-and-the-debug-switch) |
| `setUserAgent`, `setTempFolderPath`, `setBooleanFormatForQueryString` | None |
| `setApiKey`, `setApiKeyPrefix`, `setUsername`, `setPassword` | None. The API key is the only credential. |

### PHP-1-22 · Project and environment

In 1.0 the client looks up the project and the environment of the API key by itself, and no call
takes them as its first arguments. With the option `scope` it does not have to ask.

Before:

```php
$scope = $keysApi->getApiKeyScope();
$project = $scope->getProjectId();
$environment = $scope->getEnvironmentId();
$user = $usersApi->getUser($project, $environment, 'alice');
$inStaging = $usersApi->getUser($project, 'staging', 'alice');
```

1.0:

```php
$user = $permit->users()->get('alice');
$inStaging = $permit->withScope('my-project', 'staging')->users()->get('alice');
```

- `$permit->getScope()` returns the project and the environment, as `project` and `environment`. It
  has no organization. A reply has it, such as `$user->organizationId`.
- `withScope` is only for calls to the Permit API. A check always uses the data of the environment
  that the PDP holds.
- The calls about projects and environments still name them: `projects()`, `environments()` and
  `apiKeys()->getEnvironmentKey`. See [PHP-1-24](#php-1-24--calls-to-the-permit-api).

### PHP-1-27 · One form for each call

Before 1.0, a call has five forms. In 1.0 it has one, which waits for the reply and returns it.

| Before | 1.0 |
| --- | --- |
| `getUser(...)` | `users()->get($user)` |
| `getUserWithHttpInfo(...)` | The same. The status and the ID of a failed request are `status` and `requestId` of an `ApiException`. |
| `getUserAsync(...)`, `getUserAsyncWithHttpInfo(...)` | The same, without a promise |
| `getUserRequest(...)` | None |

Where promises made several checks at the same time, use `bulkCheck` or `filterObjects`, which send
one request. For many users, tenants, role assignments, resource instances or relationship tuples,
use the methods that start with `bulk`, such as `users()->bulkCreate`.

Before:

```php
$first = $pdp->isAllowedAllowedPostAsync($mayRead);
$second = $pdp->isAllowedAllowedPostAsync($mayDelete);
$canRead = $first->wait()->getAllow();
$canDelete = $second->wait()->getAllow();
```

1.0:

```php
use Permit\CheckRequest;

[$canRead, $canDelete] = $permit->bulkCheck([
    new CheckRequest('alice', 'read', 'document:doc-1'),
    new CheckRequest('alice', 'delete', 'document:doc-1'),
]);
```

### PHP-1-28 · Your own HTTP client and the debug switch

1.0 sends its requests with the extension `curl`, and takes no HTTP client of yours.

| Before, in `new GuzzleHttp\Client([...])` | 1.0 |
| --- | --- |
| `timeout`, `connect_timeout`, `read_timeout` | `timeout`, `apiTimeout` and `pdpTimeout` of `ClientOptions` |
| `verify` with the path of a file | The option `caFile` |
| `verify` with `false` | None. The client always checks the certificate. |
| `proxy` | None. See [PHP-1-11](#php-1-11--redirects-and-proxies). |
| `handler` with a middleware that repeats requests | The option `retry` |
| `handler` with a middleware that logs | The option `logger` |
| `handler` with a `MockHandler` in a test | None. Use an interface of your own, or a local server. See [Tests of your application](README.md#tests-of-your-application). |

The logger gets an event for each request. It has no key, no header and no body.

Before:

```php
$config->setDebug(true);
$config->setDebugFile('/tmp/permit.log');
```

1.0:

```php
use Permit\ClientOptions;
use Permit\LogEvent;
use Permit\Permit;

$permit = new Permit($apiKey, $pdpUrl, options: new ClientOptions(
    logger: static function (LogEvent $event) use ($logger): void {
        $logger->log($event->level, $event->message, $event->context);
    },
));
```

Here `$logger` is a PSR-3 logger, such as Monolog.

## Calls and models

### PHP-1-23 · Permission checks

Before:

```php
use OpenAPI\Client\Model\PDP\Query;

$query = new Query([
    'user' => ['key' => 'alice', 'attributes' => ['level' => 3]],
    'action' => 'read',
    'resource' => ['type' => 'document', 'key' => 'doc-1', 'tenant' => 'acme'],
    'context' => ['ip' => '192.0.2.7'],
]);
$allowed = $pdp->isAllowedAllowedPost($query)->getAllow();
```

1.0:

```php
use Permit\CheckResource;
use Permit\CheckUser;

$allowed = $permit->check(
    new CheckUser('alice', attributes: ['level' => 3]),
    'read',
    new CheckResource('document', 'doc-1', tenant: 'acme'),
    context: ['ip' => '192.0.2.7'],
);
```

A user without attributes can be its key, such as `'alice'`. The fourth argument of `check` was the
tenant, and is the context now. A text there throws a `\TypeError`.

| Before | 1.0 |
| --- | --- |
| `check($user, $action, $type)` of `OpenAPI\Client\Permit` | `$permit->check($user, $action, $type)` |
| `check($user, $action, $type, $tenant)` of `OpenAPI\Client\Permit` | `$permit->check($user, $action, new CheckResource($type, tenant: $tenant))` |
| `isAllowedAllowedPost($query)->getAllow()` | `$permit->check(...)` |
| `isAllowedBulkAllowedBulkPost($queries)->getAllow()` | `$permit->bulkCheck($checks)` with a list of `CheckRequest`. It returns a list of true and false. |
| `isAllowedAllTenantsAllowedAllTenantsPost($query)` | `$permit->checkInAllTenants($user, $action, $resource)`. It returns the tenants that allow the action. |
| `isAllowedUrlAllowedUrlPost($query)->getAllow()` | `$permit->checkUrl($user, $httpMethod, $url, $tenant)` |
| `getUserPermissionsUserPermissionsPost($query)` | `$permit->getUserPermissions($user, tenants: ['acme'])`. It returns an array by object, such as `__tenant:acme`. |
| `getUserTenantsUserTenantsPost($query)` | `$permit->getUserTenants($user)` |
| `authorizedUsersAuthorizedUsersPost($query)` | `$permit->getAuthorizedUsers($action, $resource)` |
| `listRoleAssignmentsLocalRoleAssignmentsGet(...)` | `$permit->getLocalRoleAssignments($filter)`, with a `LocalRoleAssignmentFilter` |

`$permit->filterObjects` is new. It returns the objects of a list that a user may act on. See
[Permission checks](README.md#permission-checks) and [Decisions](docs/decisions.md).

### PHP-1-24 · Calls to the Permit API

Each class `OpenAPI\Client\Api\*Api` is a method of the client. `createX`, `getX`, `updateX` and
`deleteX` are `create`, `get`, `update` and `delete`, and `listXs` is `list` for one page and `all`
for all of them. For example, `ProjectsApi::getProject` is `projects()->get`. The table names the
methods with another name.

| Before | 1.0 | Other names |
| --- | --- | --- |
| `APIKeysApi` | `apiKeys()` | `getEnvironmentApiKey` is `getEnvironmentKey` |
| `AuditLogsApi` | `auditLogs()` | `getDetailedAuditLog` is `get` |
| `AuthenticationApi` | `elements()` | `elementsLoginAs` is `loginAs` |
| `ConditionSetRulesApi` | `conditionSetRules()` | `assignSetPermissions` is `create`, `unassignSetPermissions` is `delete`, `listSetPermissions` is `list` |
| `ConditionSetsApi` | `conditionSets()` | |
| `ElementsConfigsApi` | `elementsConfigs()` | |
| `EnvironmentsApi` | `environments()` | `statsEnvironments` is `stats` |
| `PolicyDecisionPointsApi` | `pdps()` | `listPdpConfigs` is `list` |
| `ProjectsApi` | `projects()` | |
| `ResourceActionsApi` | `resourceActions()` | |
| `ResourceAttributesApi` | `resourceAttributes()` | |
| `ResourceInstancesApi` | `resourceInstances()` | |
| `ResourceRolesApi` | `resourceRoles()` | `assignPermissionsToResourceRole` is `assignPermissions`, `removePermissionsFromResourceRole` is `removePermissions` |
| `ResourcesApi` | `resources()` | `replaceResource` is `replace` |
| `RoleAssignmentsApi` | `roleAssignments()` | `assignRole` is `assign`, `unassignRole` is `unassign` |
| `RolesApi` | `roles()` | `assignPermissionsToRole` is `assignPermissions`, `removePermissionsFromRole` is `removePermissions` |
| `TenantsApi` | `tenants()` | `deleteTenantUser` is `removeUser`, `listTenantUsers` is `listTenantUsers` or `allTenantUsers` |
| `UserAttributesApi` | `userAttributes()` | |
| `UsersApi` | `users()` | `replaceUser` is `sync`, `assignRoleToUser` is `assignRole`, `unassignRoleFromUser` is `unassignRole` |

`APIKeysApi::getApiKeyScope` is `$permit->getScope()`. Calls that are not here are in
[PHP-1-29](#php-1-29--calls-without-a-replacement).

Before:

```php
use OpenAPI\Client\Model\AddRolePermissions;
use OpenAPI\Client\Model\UserRoleCreate;

$role = new UserRoleCreate(['role' => 'viewer', 'tenant' => 'acme']);
$usersApi->assignRoleToUser($project, $environment, 'alice', $role);
$permissions = new AddRolePermissions(['permissions' => ['document:read']]);
$rolesApi->assignPermissionsToRole($project, $environment, 'viewer', $permissions);
```

1.0:

```php
use Permit\Model\UserRoleCreate;

$permit->users()->assignRole('alice', new UserRoleCreate('viewer', tenant: 'acme'));
$permit->roles()->assignPermissions('viewer', ['document:read']);
```

These arguments and results are not the same as before:

| Before | 1.0 |
| --- | --- |
| The first arguments `$proj_id` and `$env_id` | None. In `environments()` the first argument is the project, and the second one the environment. |
| `deleteElementsConfig($config, $proj_id, $env_id)`, and `updateElementsConfig`, which have the ID first | `elementsConfigs()->delete($config)` and `elementsConfigs()->update($config, $update)` |
| `listTenantUsers($proj_id, $tenant_id, $env_id, $search)`, which has the tenant between them | `tenants()->listTenantUsers($tenant, $filter)`. Take out the first and the third argument. |
| `replaceUser($proj_id, $env_id, 'alice', $user)` | `users()->sync($user)`, which takes the key from the `UserCreate`. It returns a `UserSyncResult` with `user` and `created`. |
| `unassignRoleFromUser(...)` returns the user | `users()->unassignRole($user, $role)` returns nothing |
| `assignSetPermissions(...)` returns an array of rules | `conditionSetRules()->create($rule)` also returns a list. It can be empty. |
| `elementsLoginAs($input)` with a `UserLoginRequestInput` | `elements()->loginAs($user, $tenant)`. The `redirectUrl` of the result is a `Secret`. |
| `AddRolePermissions`, `RemoveRolePermissions` | A list of texts |

Filters of a list are an object:

| Before | 1.0 |
| --- | --- |
| `listUsers(..., $search)` | `new UserFilter(search: $search)` |
| `listTenants(..., $search)` | `new TenantFilter(search: $search)` |
| `listTenantUsers(..., $search)` | `new TenantUserFilter(search: $search)` |
| `listResources(..., $include_built_in)` | `new ResourceFilter(includeBuiltIn: true)` |
| `listConditionSets(..., $type)` | `new ConditionSetFilter(type: $type)` |
| `listSetPermissions(..., $user_set, $permission, $resource_set)` | `new ConditionSetRuleFilter(userSet: $userSet)`, and `permission` and `resourceSet` |
| `listRoleAssignments(..., $user, $role, $tenant)` | `new RoleAssignmentFilter(users: [$user])`, and `roles` and `tenants`, each a list |
| `listAuditLogs(..., $pdp_id, $users, $decision, $resources, $tenant, $action, $timestamp_from, $timestamp_to)` | `new AuditLogFilter(pdpId: $pdpId)`, and `users`, `decision`, `resources`, `tenant`, `action`, `from` and `to` |

The methods of `PDP\LocalFactsAPIApi` write facts through the PDP container. In 1.0 these are the
usual calls, on a client with the option `factsViaPdp`.

Before:

```php
$localFactsApi->createUserFactsUsersPost();
```

1.0:

```php
use Permit\ClientOptions;
use Permit\Model\UserCreate;
use Permit\Permit;
use Permit\SyncWait;

$permit = new Permit($apiKey, $pdpUrl, options: new ClientOptions(
    factsViaPdp: true,
    waitForSync: new SyncWait(5.0),
));
$permit->users()->create(new UserCreate('alice'));
```

See [See a change in the next check](README.md#see-a-change-in-the-next-check).

### PHP-1-25 · Models

In 1.0 the constructor of a model takes named arguments, and its properties have the values. The
names are in camel case, such as `firstName` for `first_name`. A model can't change after it is
made.

Before:

```php
use OpenAPI\Client\Model\UserCreate;

$new = new UserCreate(['key' => 'alice', 'first_name' => 'Alice']);
$new->setEmail('alice@example.com');
$user = $usersApi->createUser($project, $environment, $new);
$name = $user->getFirstName() ?? $user['key'];
```

1.0:

```php
use Permit\Model\UserCreate;

$new = new UserCreate('alice', firstName: 'Alice', email: 'alice@example.com');
$user = $permit->users()->create($new);
$name = $user->firstName ?? $user->key;
```

- The required values come first, without a name. Name the others, because their order can change.
- `$user['key']` and `isset($user['email'])` throw an `\Error`. When you replace them, use the new
  name of the property. PHP does not report the old one inside `isset` and before `??`, so
  `$user->first_name ?? ''` is always the empty text.
- To compare two models, use `$a->equals($b)`.

| Before | 1.0 |
| --- | --- |
| `$user->getFirstName()`, `$user['first_name']` | `$user->firstName` |
| `$user->setFirstName(...)` | None. Pass the value to the constructor. |
| `$user->valid()`, `$user->listInvalidProperties()` | None. A required value that is missing is a `\TypeError`. |

These models have another name:

| Before | 1.0 |
| --- | --- |
| `APIKeyCreate`, `APIKeyRead` | `ApiKeyCreate`, `ApiKeyRead` |
| `APIKeyOwnerType`, `MemberAccessObj` | `ApiKeyOwnerType`, `ApiKeyObjectType` |
| `APIKeyScopeRead` | `Scope` |
| `AuditLog`, `DetailedAuditLog` | `AuditLogRead`, `AuditLogDetailedRead` |
| `EmbeddedLoginRequestOutput` | `ElementsLogin` |
| `EnvironmentStats`, `Statistics` | `EnvironmentWithStatistics`, `EnvironmentStatistics` |
| `PDPConfigRead` | `PdpConfigRead` |
| `WebhookCreate` | `WebhookCreateWithElements` |
| `PaginatedResultUserRead` and the others with this start | `Page` |

These fields have another name, or are not there:

| Before | 1.0 |
| --- | --- |
| `extends` of a role | `extendedRoles` |
| `env_id`, `org_id` of an audit log | `environmentId`, `organizationId` |
| `reason` of an audit log | None |
| `autogenerated` of a condition set | None |
| `created_by_member` of an API key | None |
| `client_secret` of a PDP configuration | None |

### PHP-1-26 · Lists

Before:

```php
$page = $usersApi->listUsers($project, $environment, 'ali', 1, 50);
$total = $page->getTotalCount();
foreach ($page->getData() as $user) {
    $keys[] = $user->getKey();
}
```

1.0:

```php
use Permit\Filter\UserFilter;

$page = $permit->users()->list(new UserFilter(search: 'ali'), page: 1, perPage: 50);
$total = $page->totalCount;
foreach ($page as $user) {
    $keys[] = $user->key;
}
```

| Before | 1.0 |
| --- | --- |
| `getData()` | `$page->items`, or a loop over the page |
| `getTotalCount()`, `getPageCount()` | `$page->totalCount` and `$page->pageCount`. They are null for a list whose reply has no counts. |
| An array, such as from `listRoles` | A `Page`. For functions such as `array_map`, use `$page->items`. |
| A loop that counts up `$page` | A loop over `all()`. Each page is a call that can throw. |

`all()` reads until a page is empty, so it sends one request more than there are pages. A fake
server in a test has to answer `page=2` with an empty list.

### PHP-1-29 · Calls without a replacement

1.0 has the calls that an application needs at run time and to manage its policy. These calls have
no method in it:

| Before | What to do |
| --- | --- |
| `AuthenticationApi`: `login`, `devLogin`, `loginElements`, `logoutGet`, `logoutPost`, `me`, `switchOrganization` | These are for the session of a browser. To log a user in to Permit Elements, use `elements()->loginAs`. |
| `UsersElementsDataApi`, `AuditElementsDataApi`, `ElementsConfigsApi::getElementsConfigRuntime` | These are for the session of a Permit Element. Use `users()`, `roles()`, `roleAssignments()` and `auditLogs()` on your server. |
| `ElementsConfigsApi`: `getElementsTypeConfig`, `updateElementsTypePermissions` | Use `elementsConfigs()`. |
| `RolesApi`: `addParentRole`, `removeParentRole` | Set `extendedRoles` with `roles()->update`. |
| `ResourceRolesApi`: `addParentResourceRole`, `removeParentResourceRole` | Set `extendedRoles` with `resourceRoles()->update`. |
| `DecisionLogsApi`, `DecisionLogsIngressApi` | Read `auditLogs()`. |
| `MembersApi`, `OrganizationsApi`, `PolicyGitRepositoriesApi` | Use the dashboard. The [documentation][docs] describes the REST API. |
| `PolicyDecisionPointsApi`: `getPdpConfigValues`, `rotatePdpApiKey`, `getAuthenticatingPdpConfigValues`, `getAuthenticatingPdpConfigValuesLegacy` | Use the dashboard. |
| `OPALDataApi`, `PolicyApi` | The PDP uses these calls. An application does not need them. |
| `PDP\CallbacksApi`, `PDP\CloudAPIProxyApi`, `PDP\DataUpdaterApi`, `PDP\PolicyUpdaterApi`, `PDP\PolicyStoreApi` | These are for the operator of the PDP container. To make PDPs read their data again, use `pdps()->refresh`. |
| `PDP\AuthorizationAPIApi`: `isAllowedKongKongPost`, `isAllowedNginxNginxAllowedPost` | The plugins for Kong and NGINX call these. In PHP, use `$permit->check`. |
| `DefaultApi`, `InstructionsApi` | None |

A class without the name of a method stands for all of its methods.

Before:

```php
$rolesApi->addParentRole($project, $environment, 'editor', 'viewer');
```

1.0:

```php
use Permit\Model\RoleUpdate;

$permit->roles()->update('editor', new RoleUpdate(extendedRoles: ['viewer']));
```

The list replaces the stored one, so name every role that the role extends.

## From raw HTTP calls

### PHP-1-30 · Routes and their methods

If your application sends requests with Guzzle, curl or another HTTP library, replace them one by
one. The client adds the headers, finds the project and the environment, and reads the reply. Read
also [the changes that PHP does not report](#changes-that-php-does-not-report), because they
describe how the client behaves.

Before:

```php
$response = $http->post('http://localhost:7766/allowed', [
    'headers' => ['Authorization' => "Bearer {$apiKey}"],
    'json' => [
        'user' => ['key' => 'alice'],
        'action' => 'read',
        'resource' => ['type' => 'document', 'tenant' => 'acme'],
    ],
]);
$allowed = json_decode((string) $response->getBody(), true)['allow'];
```

1.0:

```php
use Permit\CheckResource;

$allowed = $permit->check('alice', 'read', new CheckResource('document', tenant: 'acme'));
```

The calls to the PDP:

| Route | 1.0 |
| --- | --- |
| `POST /allowed` | `$permit->check` |
| `POST /allowed/bulk` | `$permit->bulkCheck` or `$permit->filterObjects` |
| `POST /allowed/all-tenants` | `$permit->checkInAllTenants` |
| `POST /allowed_url` | `$permit->checkUrl` |
| `POST /user-permissions` | `$permit->getUserPermissions` |
| `POST /user-tenants` | `$permit->getUserTenants` |
| `POST /authorized_users` | `$permit->getAuthorizedUsers` |
| `GET /local/role_assignments` | `$permit->getLocalRoleAssignments` or `$permit->getAllLocalRoleAssignments` |
| `/access/v1/*` | `$permit->authZen()` |
| `/facts/*` | The same methods as for the Permit API, with the option `factsViaPdp` |

For the Permit API, find the longest route in this table that yours starts with. `{p}` is the
project, and `{e}` the environment.

| Route | 1.0 |
| --- | --- |
| `/v2/api-key/scope` | `$permit->getScope()` |
| `/v2/api-key` | `apiKeys()` |
| `/v2/auth/elements_login_as` | `elements()` |
| `/v2/projects` | `projects()` |
| `/v2/projects/{p}/envs` | `environments()` |
| `/v2/policy_guards` | `policyGuards()` |
| `/v2/facts/{p}/{e}/users`, `/v2/facts/{p}/{e}/bulk/users` | `users()` |
| `/v2/facts/{p}/{e}/tenants`, `/v2/facts/{p}/{e}/bulk/tenants` | `tenants()` |
| `/v2/facts/{p}/{e}/role_assignments` | `roleAssignments()` |
| `/v2/facts/{p}/{e}/resource_instances`, `/v2/facts/{p}/{e}/bulk/resource_instances` | `resourceInstances()` |
| `/v2/facts/{p}/{e}/relationship_tuples` | `relationshipTuples()` |
| `/v2/facts/{p}/{e}/set_rules` | `conditionSetRules()` |
| `/v2/facts/{p}/{e}/user_invites` | `userInvites()` |
| `/v2/facts/{p}/{e}/access_requests` | `accessRequests()` |
| `/v2/facts/{p}/{e}/proxy_configs` | `proxyConfigs()` |
| `/v2/schema/{p}/{e}/resources` | `resources()` |
| `/v2/schema/{p}/{e}/resources/{resource}/actions` | `resourceActions()` |
| `/v2/schema/{p}/{e}/resources/{resource}/action_groups` | `resourceActionGroups()` |
| `/v2/schema/{p}/{e}/resources/{resource}/attributes` | `resourceAttributes()` |
| `/v2/schema/{p}/{e}/resources/{resource}/relations` | `resourceRelations()` |
| `/v2/schema/{p}/{e}/resources/{resource}/roles` | `resourceRoles()` |
| `/v2/schema/{p}/{e}/roles`, `/v2/schema/{p}/{e}/bulk/roles` | `roles()` |
| `/v2/schema/{p}/{e}/groups` | `groups()` |
| `/v2/schema/{p}/{e}/condition_sets` | `conditionSets()` |
| `/v2/schema/{p}/{e}/users/attributes` | `userAttributes()` |
| `/v2/pdps/{p}/{e}/configs` | `pdps()` |
| `/v2/pdps/{p}/{e}/audit_logs` | `auditLogs()` |
| `/v2/elements/{p}/{e}` | `elementsConfigs()` |
| `/v2/elements/{p}/{e}/config/{config}/access_requests`, `/v2/elements/{p}/{e}/config/{config}/operation_approval` | `elements()` |

In most groups, the HTTP method says which call it is:

| Request | 1.0 |
| --- | --- |
| `GET` of a collection, such as `/users` | `list` for one page, and `all` for all of them |
| `POST` to a collection | `create`, and `assign` for a role assignment |
| `GET` of one object, such as `/users/alice` | `get` |
| `PATCH` of one object | `update` |
| `PUT` of one object | `sync` for a user, and `replace` for a resource |
| `DELETE` of one object | `delete`, and `unassign` for a role assignment |

The other methods are in the [API reference][reference].

## Verify the upgrade

Run the tests of the application. Test a user who is allowed, a user who is denied, and a PDP that
can't be reached. The last one must not give access. Search the code for `OpenAPI\Client`,
`GuzzleHttp` and `permitio/permit-php`.

[docs]: https://docs.permit.io/
[reference]: https://permitio.github.io/permit-php/namespaces/permit.html
[skill]: https://github.com/permitio/permit-php/blob/main/.agents/skills/permit-php-migrate/SKILL.md
