# Permit.io PHP SDK

Use the PHP SDK to check whether a user may do an action on a resource. The client asks your Permit
policy decision point (PDP) for each decision. It can also save users, assign roles and manage the
rest of your environment through the Permit API.

[Install](#install) · [First check](#check-your-first-permission) ·
[Permission checks](#permission-checks) · [Failures](#when-a-call-fails) ·
[Users and roles](#users-and-roles) · [Settings](#settings) ·
[Laravel, Symfony and workers](#laravel-symfony-and-workers) · [Examples](#examples) ·
[API reference][reference] · [Changelog](CHANGELOG.md) · [Migration guide](MIGRATION.md)

## Install

The SDK needs PHP 8.3 or later in a 64-bit build, with the extensions `curl` and `json`. It is
tested on PHP 8.3, 8.4, 8.5 and 8.6, and adds no other package to your application.

The package is `permitio/permit-php`, and its first release is version 1.0.0. As soon as this
release is on [Packagist][packagist], install it with [Composer][composer]:

```sh
composer require permitio/permit-php
```

If your application already uses code of this repository from before version 1.0.0, follow the
[migration guide](MIGRATION.md). A coding agent can apply the guide with the
[migration skill](.agents/skills/permit-php-migrate/SKILL.md).

## Check your first permission

1. **Say who may do what.** In the [Permit dashboard][dashboard], create a resource `document` with
   an action `read`, and a role `viewer` that may do it. Create a user with the key `alice`, and
   give this user the role in the tenant `default`.

2. **Set the API key.** Copy the API key of the environment from the dashboard. It is a secret, so
   keep it on your server and out of your code:

   ```sh
   export PERMIT_API_KEY='<the API key>'
   ```

3. **Start a PDP.** It runs next to your application, and holds a copy of your policy and data:

   ```sh
   docker run --detach --publish 127.0.0.1:7766:7000 \
     --env PDP_API_KEY="$PERMIT_API_KEY" permitio/pdp-v2:latest
   ```

   It needs some seconds to load them, and a check before that fails. To try the SDK without Docker,
   run `export PERMIT_PDP_URL=https://cloudpdp.api.permit.io` instead. This PDP
   [does less](#choose-a-pdp).

4. **Ask for a decision.** Save this as `check.php`, next to the folder `vendor` that Composer made:

   ```php
   <?php

   declare(strict_types=1);

   use Permit\Permit;

   require __DIR__ . '/vendor/autoload.php';

   $permit = new Permit();

   echo $permit->check('alice', 'read', 'document') ? 'Allowed' : 'Denied', "\n";
   ```

5. **Run it** with `php check.php`. It prints `Allowed`. Take the role from the user, and it prints
   `Denied` as soon as the PDP has the change.

`new Permit()` reads the API key from `PERMIT_API_KEY`, and looks for the PDP at
`http://localhost:7766` if `PERMIT_PDP_URL` is not set. You can also pass both, as in
`new Permit($apiKey, $pdpUrl)`. [Settings](#settings) has the others.

In an application, create one client and keep it, because it holds the connections. Take the key of
the user from the session that you authenticated, and not from the request.

These words are in all of the SDK:

| Word | Meaning | In the examples |
| --- | --- | --- |
| User | Somebody or something that acts, with a key that your application chooses | `alice` |
| Action | What a user can do | `read` |
| Resource | What the user does it to: a type, or one object of the type | `document`, `document:report-7` |
| Tenant | A customer or a team of your application, whose data is separate from that of others. A new environment has one with the key `default`. | `acme` |
| Role | A set of permissions. A user has it in a tenant or on one object. | `viewer` |
| Environment | A policy and data of its own, such as one for tests and one for production | `staging` |
| PDP | The policy decision point, which answers the checks for one environment | |

## Permission checks

`check` answers with `true` or `false`. A user is a key or a `CheckUser`. A resource is a text or a
`CheckResource`:

```php
use Permit\CheckResource;
use Permit\CheckUser;

$alice = new CheckUser('alice', attributes: ['department' => 'finance']);
$report = new CheckResource('document', 'report-7', tenant: 'acme');

if ($permit->check($alice, 'read', $report, context: ['ip' => '192.0.2.7'])) {
    echo "Alice may read the report\n";
}
```

| Resource | What the check is about |
| --- | --- |
| `'document'` | The resource type, in the default tenant |
| `'document:report-7'` | One object, in the default tenant |
| `new CheckResource('document', tenant: 'acme')` | The resource type, in the tenant `acme` |
| `new CheckResource('document', 'report-7', tenant: 'acme')` | One object, in the tenant `acme` |

- **Tenant.** A resource that names no tenant is in the default tenant of the client. That is
  `default`, unless you set another one. If your application has several tenants, build the client
  with `defaultTenant: null`. A check without a tenant then throws an `\InvalidArgumentException`,
  so you notice one that you forgot. The PDP counts the roles that the user has in the tenant that
  you name, and does not check that the object is in it. Take the tenant from your own data, and not
  from the request.
- **Attributes** of the user and the resource count for this check only, and don't change what
  Permit has stored. Take them from data that you trust. The rules for the values are in
  [Attributes](#attributes).
- **Context** is what your policy can read about the request, such as an IP address. The option
  `context` of the client adds the same values to every check.

The optional arguments of the SDK are for named use, as `tenant:` and `context:` above. Their order
can change in any version.

### Many objects

`filterObjects` takes any list, and returns the entries that the user may act on. It sends one
request. The function says which resource each entry is:

```php
use Permit\CheckResource;

$reports = [
    ['id' => 'report-7', 'title' => 'Budget'],
    ['id' => 'report-8', 'title' => 'Salaries'],
];

$readable = $permit->filterObjects(
    'alice',
    'read',
    $reports,
    static fn(array $report): CheckResource
        => new CheckResource('document', $report['id'], tenant: 'acme'),
);

echo implode(', ', array_column($readable, 'title')), "\n"; // Budget
```

`bulkCheck` makes different checks with one request. The answers are in the order of the checks:

```php
use Permit\CheckRequest;

[$mayRead, $mayDelete] = $permit->bulkCheck([
    new CheckRequest('alice', 'read', 'document:report-7'),
    new CheckRequest('alice', 'delete', 'document:report-7'),
]);
```

If one answer can't be read, the whole call throws. The PDP limits the size of a request, so split a
list with many thousands of entries.

### Other questions

What a user may do, and where:

```php
// All tenants and objects, or only some of them.
foreach ($permit->getUserPermissions('alice', tenants: ['acme']) as $object => $allowed) {
    echo $object, ': ', implode(', ', $allowed->permissions), "\n"; // __tenant:acme: document:read
}

// The tenants in which alice has a role.
foreach ($permit->getUserTenants('alice') as $tenant) {
    echo $tenant->key, "\n"; // acme
}

// The tenants in which alice may read documents. Only the PDP container answers this.
foreach ($permit->checkInAllTenants('alice', 'read', 'document') as $tenant) {
    echo $tenant->key, "\n"; // acme
}
```

Who may do something:

```php
use Permit\CheckResource;

$report = new CheckResource('document', 'report-7', tenant: 'acme');

foreach ($permit->getAuthorizedUsers('read', $report)->users as $user) {
    echo $user->key, "\n"; // alice
}
```

Whether a user may send an HTTP request. The URL mapping rules of your environment say which action
and resource it is, and the PDP denies a URL without a rule. Only the PDP container answers this:

```php
$url = 'https://app.example.com/documents/report-7';

if (!$permit->checkUrl('alice', 'GET', $url, tenant: 'acme')) {
    http_response_code(403);
}
```

`$permit->authZen()` asks the same kinds of questions in the terms of the AuthZEN standard, as in
[this example](examples/auth-zen.php). It never uses the default tenant of the client, so name the
tenant of each `AuthZenResource`.

`getLocalRoleAssignments` and `getAllLocalRoleAssignments` read the role assignments that the PDP
container holds. They are data and not a decision, so use `check` to allow something.

[Decisions](docs/decisions.md) says how the client reads each reply of the PDP, and what the PDP
leaves out.

## When a call fails

**Every call that fails throws an exception.** `false` always means that the PDP denied the action.
If the PDP can't be reached, or its reply is not a decision, `check` throws and does not return
`false`. Keep the data protected then. To treat a failed check as a denial, catch `PermitException`:

```php
use Permit\Exception\PermitException;

try {
    $allowed = $permit->check('alice', 'read', 'document:report-7');
} catch (PermitException $e) {
    error_log("Access denied, because the check failed: {$e->getMessage()}");
    $allowed = false;
}
```

The exceptions are in the namespace `Permit\Exception`:

| Exception | Meaning |
| --- | --- |
| `PermitException` | Any failed call. All exceptions below extend it. `$operation` names the call. |
| `ApiException` | An error reply. It has `$status`, `$errorCode`, `$detail`, `$requestId` and, for some errors, more in `$additionalInfo`. |
| `UnauthorizedException`, `ForbiddenException`, `NotFoundException`, `ConflictException` | An `ApiException` with status 401, 403, 404 or 409 |
| `ValidationException` | An `ApiException` with status 422. `$errors` names the fields that were not accepted. |
| `RateLimitedException` | An `ApiException` with status 429. `$retryAfter` has the seconds to wait, if the server says so. |
| `ServerException` | An `ApiException` with a status from 500 to 599 |
| `ConnectionException` | No complete reply. The server can still have carried out the request. |
| `TimeoutException` | A `ConnectionException`, because the call reached its time limit |
| `UnexpectedResponseException` | A reply that the client can't use, such as a redirect or a decision that is missing |

Catch the ones that your application can act on:

```php
use Permit\Exception\NotFoundException;
use Permit\Exception\ValidationException;
use Permit\Model\UserCreate;
use Permit\Model\UserUpdate;

try {
    $permit->users()->update('alice', new UserUpdate(email: 'alice@example.com'));
} catch (NotFoundException) {
    $permit->users()->create(new UserCreate('alice', email: 'alice@example.com'));
} catch (ValidationException $e) {
    foreach ($e->errors as $error) {
        echo $error->location, ': ', $error->message, "\n";
    }
}
```

A mistake in the call itself throws a class of PHP: an `\InvalidArgumentException`, such as for a
blank filter or a blank key in a check, a `\LogicException` for a call on a closed client, or a
`\TypeError`. These are not a `PermitException`, so a `catch` for failed calls does not hide them.
No exception has the API key in its message or its trace.

Start your files with `declare(strict_types=1);`. Without it, PHP throws no `\TypeError` if you pass
a whole user in place of its key. It passes the text form of the object.

### Time limits and repeats

A call takes at most 30 seconds, with all of its attempts and waits. Set a shorter limit for the PDP
where a user waits for the check:

```php
use Permit\ClientOptions;
use Permit\Permit;
use Permit\RetryPolicy;

$permit = new Permit(options: new ClientOptions(
    timeout: 10.0,
    pdpTimeout: 2.0,
    retry: new RetryPolicy(retries: 2, maxWait: 1.0),
));

// The same connections, with another limit for these calls.
$allowed = $permit->withTimeout(0.5)->check('alice', 'read', 'document');
```

Before it throws, the client sends a request again up to 3 times if that is safe. A check, a read, a
delete, assigning a role and creating a relationship tuple are safe to repeat, also after a server
error or a lost reply. Any other `create`, and an `update`, are repeated only after status 429, when
the server refused them. `RetryPolicy::none()` turns the repeats off. The
[complete rules](docs/http-client.md#what-is-sent-again) are in the page about the HTTP client.

If a request to delete one object fails without a clear answer, and the next attempt finds no such
object, the delete succeeds.

## Users and roles

Save a user when they log in, and give them a role in a tenant:

```php
use Permit\Model\TenantCreate;
use Permit\Model\UserCreate;
use Permit\Model\UserRoleCreate;
use Permit\Model\UserRoleRemove;

// Once for each customer. It throws a ConflictException if there is already a tenant acme.
$permit->tenants()->create(new TenantCreate('acme', 'Acme Inc.'));

// At each login.
$permit->users()->sync(new UserCreate('alice', email: 'alice@example.com', firstName: 'Alice'));
$permit->users()->assignRole('alice', new UserRoleCreate('viewer', tenant: 'acme'));

foreach ($permit->users()->getAssignedRoles('alice') as $assignment) {
    echo $assignment->role, ' in ', $assignment->tenant, "\n"; // viewer in acme
}

// When alice leaves the team.
$permit->users()->unassignRole('alice', new UserRoleRemove('viewer', 'acme'));
```

`sync` creates the user, or updates the one with the same key. A field that you leave out stays as
it is, and `sync` never removes a role. The classes that such calls take and return are in the
namespace `Permit\Model`. The dates of a reply are `\DateTimeImmutable`, and its enum values are
plain strings.

### Resources and roles in code

You can set up the resources and roles in the dashboard, as for the first check, or in code:

```php
use Permit\Model\ActionBlockEditable;
use Permit\Model\ResourceCreate;
use Permit\Model\RoleCreate;

$permit->resources()->create(new ResourceCreate('invoice', 'Invoice', [
    'read' => new ActionBlockEditable(),
    'pay' => new ActionBlockEditable(),
]));

$permit->roles()->create(
    new RoleCreate('accountant', 'Accountant', permissions: ['invoice:read']),
);
$permit->roles()->assignPermissions('accountant', ['invoice:pay']);
```

A permission is a resource and one of its actions. `assignPermissions` and `removePermissions`
change some permissions of a role, and an `update` with `permissions` replaces all of them.
[Examples](#examples) has the other parts of a policy, such as roles on single objects and rules on
attributes.

### Lists

`list` reads one page, and `all` reads all of them. The loop asks for the next page when it gets
there, so each step can throw:

```php
use Permit\Filter\UserFilter;

$page = $permit->users()->list(new UserFilter(role: 'viewer'), page: 1, perPage: 50);
echo count($page), ' of ', $page->totalCount, "\n"; // 2 of 2
foreach ($page as $user) {
    echo $user->key, "\n";
}

foreach ($permit->users()->all() as $user) {
    echo $user->key, ': ', $user->email ?? 'no email', "\n";
}
```

A page has 30 items if you don't say `perPage`. `$page->totalCount` and `$page->pageCount` are null
for a list whose reply has no counts. The filters are in the namespace `Permit\Filter`.

If a list changes while a loop over `all` reads it, the loop can miss an item or give it twice. To
delete what a list gives, read all of it first, as in
`foreach (iterator_to_array($permit->users()->all()) as $user)`. Without that, each deleted item
moves the later ones towards the pages that the loop has already read, and some of them stay.

### Null, and a value that is not set

In an update, a field that you leave out stays as it is, and `null` clears it:

```php
use Permit\Model\UserUpdate;

// The first name changes, the last name is cleared, and the email stays as it is.
$permit->users()->update('alice', new UserUpdate(firstName: 'Ann', lastName: null));
```

What null does depends on where it is, and the doc of each parameter says it:

| Null in | Does |
| --- | --- |
| The email or a name in `new UserCreate('alice', email: null)`, or the description in a create of one object, such as a `RoleCreate` | It is left out, so you can pass a value that may be missing. |
| Another field of a create, such as the tenant of a `UserRoleCreate`, the resource instance of a `UserInviteCreate` or the description of a `RoleCreateBulk` | It throws a `\TypeError`. |
| A field of an update that can be cleared | It clears the stored value. |
| A field of an update that can't be cleared | It throws a `\TypeError`. |
| A filter, or the key or tenant of a `CheckResource` | It throws a `\TypeError`. |

The `\TypeError` protects you from a lookup that found nothing. Without it,
`new UserFilter(role: null)` would list every user, and a role that is meant for one resource
instance would count in the whole tenant. To leave out a value on purpose, use the default of the
parameter, `Permit\NotSet::Value`.

A blank text in a filter throws an `\InvalidArgumentException`. Only the `role` of a `UserFilter`
and of a `TenantUserFilter` can be empty: `role: ''` lists the users without a role. So this sample
leaves out the empty choice of a form:

```php
use Permit\Filter\UserFilter;
use Permit\NotSet;

$role = $_GET['role'] ?? '';
$users = $permit->users()->list(new UserFilter(role: $role === '' ? NotSet::Value : $role));
```

### Attributes

Attributes are arrays with names. A value can be a text, a number, a boolean, null, a list, or
another array with names:

```php
use Permit\Model\UserCreate;

$permit->users()->sync(new UserCreate('alice', attributes: [
    'level' => 3,
    'teams' => ['finance', 'audit'],
    'address' => ['country' => 'NL'],
]));

$level = $permit->users()->get('alice')->attributes['level']; // 3
```

- New attributes in a `sync` or an `update` replace all old ones, so send every one that has to
  stay.
- An empty array is an empty list. For an empty object, write `new \stdClass()`.
- `array_filter` leaves gaps in the keys of a list, and PHP then takes it for an array with names.
  Put `array_values` around it.
- Send an ID with more than 18 digits as a text, because PHP makes a float of a larger number, and
  its last digits are lost. An integer of more than 64 bits in a reply is a text too.
- Numbers with a fraction are exact with the default of `serialize_precision` in `php.ini`, which is
  `-1`.

### See a change in the next check

A PDP gets each change from Permit a moment after the API call returns. A check right after a write
can still use the old data. If your application needs the change at once, send facts through the PDP
container and let it wait:

```php
use Permit\ClientOptions;
use Permit\Model\UserRoleCreate;
use Permit\Permit;
use Permit\SyncPolicy;
use Permit\SyncWait;

$permit = new Permit(options: new ClientOptions(
    factsViaPdp: true,
    waitForSync: new SyncWait(5.0, SyncPolicy::Fail),
));

$permit->users()->assignRole('alice', new UserRoleCreate('viewer', tenant: 'acme'));
$allowed = $permit->check('alice', 'read', 'document'); // The PDP knows the role now.
```

- **What goes through the PDP:** calls for users, tenants, role assignments, resource instances and
  relationship tuples, except `users()->getAssignedRoles`. The container sends each one on to the
  API. All other calls go to the API directly.
- **What waits:** creating, updating or syncing a user, assigning or unassigning a role, creating a
  tenant, creating or updating a resource instance, and creating a relationship tuple. No other call
  waits. For a user with role assignments, the wait is for the user, and a role can come later. To
  wait for a role, assign it by itself.
- **How long:** the wait is added to the time limit of the call. For another wait in one place, use
  `$permit->users()->waitForSync(10.0)`, which returns a copy of the service. Without
  `waitForSync`, the container waits up to 10 seconds by default, and the time limit stays the same.
  Keep the wait well below 60 seconds: by default, the container then ends the call with status 502,
  also if Permit made the change.
- **If the change takes longer:** with `SyncPolicy::Fail` the call throws an `ApiException` with
  status 424, although Permit has made the change. With `SyncPolicy::Ignore` it returns as usual.
  Without a policy, the settings of the container decide. By default that is `Ignore`.
- **Other PDPs:** the writes above reach the container, and others with the same PDP configuration.
  Except for the removal of a role, Permit does not send them to PDPs of the environment with
  another configuration, which can use the old data until they read all their data again. If you
  have such PDPs, leave `factsViaPdp` off.
- **Which environment:** always that of the API key that the container has. The scope of the client
  does not apply.
- **Which PDP:** only the container. The cloud PDP does not serve these calls. A container before
  version 0.9.17 uses only the last value of a filter with several values, such as `users` of a
  `RoleAssignmentFilter`, and gives no error. With such a container, make one call for each value.

### Another project or environment

The client acts on the project and environment of its API key. If the key can reach others,
`withScope` returns a client for one of them, on the same connections:

```php
$staging = $permit->withScope('my-project', 'staging');

echo $staging->users()->get('alice')->key, "\n";
```

**The scope is only for calls to the Permit API.** It does not change decisions:
`$staging->check(...)` asks the same PDP, which decides with the data of its own environment. To
check permissions in another environment, create a client with the URL of a PDP for it.

With `factsViaPdp`, the calls for facts of a client from `withScope` throw a `\LogicException`,
because the PDP would act on the wrong environment. Use a client without `factsViaPdp` for them.

## Settings

A value in code wins over the environment variable, and an empty variable counts as not set. The
client checks all settings when you create it, and sends nothing then.

| Argument of `Permit` | Environment variable | Default |
| --- | --- | --- |
| `apiKey` | `PERMIT_API_KEY` | None, required |
| `pdpUrl` | `PERMIT_PDP_URL` | `http://localhost:7766` |
| `apiUrl` | `PERMIT_API_URL` | `https://api.permit.io` |
| `options` | | `new ClientOptions()` |

| Argument of `ClientOptions` | Default |
| --- | --- |
| `timeout`, or `apiTimeout` and `pdpTimeout` | 30 seconds for a whole call |
| `retry` | `new RetryPolicy(retries: 3, maxWait: 5.0)` |
| `scope` | The project and environment of the API key |
| `factsViaPdp`, `waitForSync` | Off. See [See a change in the next check](#see-a-change-in-the-next-check). |
| `defaultTenant` | `default`. With null, a check without a tenant is refused. |
| `context` | None. Every decision sends it to the policy. |
| `logger` | None |
| `caFile` | The certificates of the system. See [Certificates](docs/http-client.md#certificates). |

The first call that needs the project and environment asks the API which ones the key has. That is
one more request for each client. With the option `scope`, the client does not have to ask. Checks
never need it.

A client can't change. `withTimeout` and `withScope` return another one on the same connections.
[The HTTP client](docs/http-client.md) describes connections, proxies, certificates and limits.

### Log

The client logs nothing by default. The option `logger` takes a function, which gets an event for
each request. With a PSR-3 logger, such as Monolog:

```php
use Permit\ClientOptions;
use Permit\LogEvent;
use Permit\Permit;

$permit = new Permit(options: new ClientOptions(
    logger: static function (LogEvent $event) use ($logger): void {
        $logger->log($event->level, $event->message, $event->context);
    },
));
```

A request is an event with the level `debug`, such as
`GET /v2/facts/{proj_id}/{env_id}/users/{user_id} 200 in 12 ms (attempt 1)`. The context has the
same values as `method`, `route`, `status`, `duration_ms` and `attempt`. No event has a key, a
header or a body. Settings that look wrong give a `warning`. An exception from the logger does not
change the call.

### Personal data and secrets

The text form of a model hides emails, names and attributes. It is one line, for a log:

```php
$alice = $permit->users()->get('alice');

echo "Read {$alice}\n"; // Read UserRead{"createdAt":"...","email":"[REDACTED]",...}
```

It still has the keys, so use keys that say nothing about a person. `var_dump` and `print_r` hide
the same fields. They also hide the context of a client, and in a filter the attributes, the users
of audit logs, and the search text for users, invites and groups. **`json_encode`, `var_export` and
an array cast show everything**, and so do Monolog and the functions `dump()` and `dd()`, which use
these forms. Pass them the text form, or single fields.

The message of an `ApiException` quotes what the API says, so it can repeat a value that your
application sent, such as an email.

If the API refuses to approve an invite with status 400, `$detail` and `$additionalInfo` of the
`ApiException` can have personal data. Its message, its trace and `var_dump` do not show them, so
log the message there.

A credential in a reply, such as the secret of an API key, is a `Permit\Secret`. No form shows it,
and `reveal()` returns it. That of a proxy config is a `Permit\ProxyConfigSecret`, and has
`revealText()` and `revealHeaders()`.

## Laravel, Symfony and workers

Share one client in the whole application, and pass it the key from the configuration of your
framework. The client itself reads environment variables with `getenv()`. That does not see what
Symfony loads from a `.env` file, nor what Laravel loads from one after `config:cache`.

**Laravel.** Add the settings to `config/services.php`:

```php
return [
    'permit' => [
        'key' => env('PERMIT_API_KEY'),
        'pdp_url' => env('PERMIT_PDP_URL'),
    ],
];
```

Register the client in `app/Providers/AppServiceProvider.php`:

```php
<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Permit\Permit;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Permit::class, static fn(): Permit => new Permit(
            config('services.permit.key'),
            config('services.permit.pdp_url'),
        ));
    }
}
```

**Symfony.** Add the service to `config/services.yaml`:

```yaml
services:
    Permit\Permit:
        arguments:
            $apiKey: '%env(PERMIT_API_KEY)%'
            $pdpUrl: '%env(PERMIT_PDP_URL)%'
```

Symfony needs a value for both variables. In both frameworks, name `Permit` as the type of a
constructor argument, and the framework passes the client.

- **PHP-FPM** starts each web request without objects, so a client and its connections live for one
  web request. Run the PDP close to the application. If a web request calls the Permit API, set the
  option `scope` to save the question for the project and environment. By default, PHP-FPM hides the
  environment variables of its container or shell from your code. If the client has to read them,
  name them in the settings of the pool, as in `env[PERMIT_PDP_URL] = $PERMIT_PDP_URL`. A client
  that does not get this one uses `http://localhost:7766`.
- **Workers**, such as RoadRunner, FrankenPHP in worker mode or a queue worker, keep the client.
  Later calls use its open connections, and it replaces one that the server closed.
- **Laravel Octane** forgets what a web request made. To keep the client, add `Permit::class` to the
  list `warm` in `config/octane.php`.
- **Fork:** create the client after `pcntl_fork()`, in each process. A child opens its own
  connections, but when it ends, PHP also ends the `https:` connections that its parent had open.
- **Queued jobs:** a client can't be serialized. Get it where the job runs, and don't put it into
  the data of the job.

### Tests of your application

The classes of the SDK are final, so PHPUnit can't make mocks of them. Put your questions behind an
interface of your own, and give your tests another implementation:

```php
use Permit\CheckResource;
use Permit\Permit;

interface ReportAccess
{
    public function mayRead(string $user, string $report, string $tenant): bool;
}

final readonly class PermitReportAccess implements ReportAccess
{
    public function __construct(private Permit $permit) {}

    public function mayRead(string $user, string $report, string $tenant): bool
    {
        $resource = new CheckResource('document', $report, tenant: $tenant);

        return $this->permit->check($user, 'read', $resource);
    }
}
```

Or use a real client, and set `pdpUrl` to a local HTTP server that answers `{"allow": true}`.

## Examples

The client has a method for each part of the API, and each has a short program to start from. The
tests of this repository run these programs against a local server that stands in for Permit.
[check.php](examples/check.php) shows the permission checks.

| | Methods, each with its example |
| --- | --- |
| People | [`users()`](examples/users.php), [`tenants()`](examples/tenants.php), [`roleAssignments()`](examples/role-assignments.php), [`groups()`](examples/groups.php), [`userInvites()`](examples/user-invites.php), [`userAttributes()`](examples/user-attributes.php) |
| Objects | [`resourceInstances()`](examples/resource-instances.php), [`relationshipTuples()`](examples/relationship-tuples.php) |
| Policy | [`resources()`](examples/resources.php), [`resourceActions()`](examples/resource-actions.php), [`resourceActionGroups()`](examples/resource-action-groups.php), [`resourceAttributes()`](examples/resource-attributes.php), [`resourceRelations()`](examples/resource-relations.php), [`roles()`](examples/roles.php), [`resourceRoles()`](examples/resource-roles.php), [`conditionSets()`](examples/condition-sets.php), [`conditionSetRules()`](examples/condition-set-rules.php), [`policyGuards()`](examples/policy-guards.php) |
| Account | [`projects()`](examples/projects.php), [`environments()`](examples/environments.php), [`apiKeys()`](examples/api-keys.php) |
| PDPs | [`authZen()`](examples/auth-zen.php), [`auditLogs()`](examples/audit-logs.php), [`pdps()`](examples/pdps.php), [`proxyConfigs()`](examples/proxy-configs.php) |
| Permit Elements | [`elements()`](examples/elements.php), [`elementsConfigs()`](examples/elements-configs.php), [`accessRequests()`](examples/access-requests.php) |

Some parts are early access: the API may change, and this client with it, also in a minor release.
These are `policyGuards()`, `accessRequests()`, `elementsConfigs()`, `elements()` apart from
`loginAs`, and the calls of `groups()` that list the users, roles, children or parents of a group.

## Choose a PDP

The PDP container runs next to your application. The cloud PDP, `https://cloudpdp.api.permit.io`,
needs no setup and does less:

| | Container | Cloud PDP |
| --- | --- | --- |
| `check`, `bulkCheck`, `filterObjects`, `getUserPermissions`, `getUserTenants`, `getAuthorizedUsers`, `authZen()` | Yes | Yes |
| `checkInAllTenants`, `checkUrl`, `getLocalRoleAssignments` | Yes | No. They throw a `NotFoundException`. |
| Attribute-based rules (ABAC) | Yes | **No, and the reply does not say so.** A check then ignores these rules. |
| `factsViaPdp` and `waitForSync` | Yes | No. The client gives the logger a warning when you create it. |

The container needs the API key of the same environment as your client. Use `https:` for a PDP on
another machine, because each request holds the API key. The [PDP guide][pdp] shows how to run it in
production.

## Help

- The [API reference][reference] describes every class and method.
- Read the [Permit documentation][docs], or [report a bug][issues]. Report a security issue
  [privately](SECURITY.md).
- To change the SDK, see [Contributing](CONTRIBUTING.md).

Licensed under [Apache 2.0](LICENSE).

[composer]: https://getcomposer.org/
[dashboard]: https://app.permit.io/
[docs]: https://docs.permit.io/
[issues]: https://github.com/permitio/permit-php/issues
[packagist]: https://packagist.org/packages/permitio/permit-php
[pdp]: https://docs.permit.io/how-to/deploy/deploy-to-production/
[reference]: https://permitio.github.io/permit-php/namespaces/permit.html
