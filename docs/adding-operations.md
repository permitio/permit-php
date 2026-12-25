# Add an API operation

Each entry of `operations` in [`api-specs/ir.json`](../api-specs/README.md) has one public method
that sends it. This page shows how to write one. `src/Service/UsersService.php` and its test are the
model to follow, so read them first.

## The service

The entry gives the names: `service` is the accessor on `Permit`, and `method` is the method. The
service is a `final readonly class` in `src/Service`, with a constructor that is `@internal`.

```php
final readonly class UsersService
{
    private const string USERS = '/v2/facts/{proj_id}/{env_id}/users';
    private const string USER = self::USERS . '/{user_id}';

    /** @internal */
    public function __construct(private Facts $facts) {}

    public function list(?UserFilter $filter = null, int $page = 1, ?int $perPage = null): Page
    {
        return $this->facts->list(self::listing($filter), UserRead::read(...), $page, $perPage);
    }

    public function all(?UserFilter $filter = null, int $page = 1, ?int $perPage = null): Paged
    {
        return $this->facts->all(self::listing($filter), UserRead::read(...), $page, $perPage);
    }

    public function get(string $user): UserRead
    {
        $call = Call::inScope(Route::get('get_user', self::USER), $user);

        return $this->facts->call($call, UserRead::read(...));
    }

    public function create(UserCreate $user): UserRead
    {
        $call = Call::inScope(Route::post('create_user', self::USERS)->thatWaits())
            ->withBody('user', $user);

        return $this->facts->call($call, UserRead::read(...));
    }

    public function delete(string $user): void
    {
        $this->facts->run(Call::inScope(Route::delete('delete_user', self::USER), $user));
    }

    private static function listing(?UserFilter $filter): Call
    {
        return Call::inScope(Route::get('list_users', self::USERS))
            ->withQuery(($filter ?? new UserFilter())->query());
    }
}
```

A new service also needs its accessor on `Permit`.

## Rules

- **Parameters.** Each has the `name` of its row in `arguments`, in camelCase and in the same order:
  `task_id` gives `$taskId`. `CoverageTest` compares them.
- **Route.** Copy `name`, `http_method` and `path`. Errors and the log show the name. Never put a
  key into a path yourself. `Call::inScope` fills `{proj_id}` and `{env_id}`, and takes the other
  keys in their order. `Call::of` is for a route whose keys all come from the caller.
- **Body.** Take the model of the request. If the body is one list in one field, take the list, and
  send `['operations' => $users]` with the name of that field. PHP cannot give a list a type, so
  check it with `Arguments::texts()` or `Arguments::models()`.
- **Reply.** `call()` reads a value with the reader that it gets, such as `UserRead::read(...)`.
  `answer()` gives the status too. `run()` ignores the body, for a method that returns nothing.
- **Query.** A list with filters has a class in `src/Filter`. A parameter of such a class has the
  default `NotSet::Value`, or `false` for a switch. None takes null: a filter that is null by
  accident would otherwise return everything. An empty list and a blank text are refused for the
  same reason, by `Arguments::filterTexts()` and `Arguments::filterText()`. Only the filter `role`
  of users can be empty, which lists those without a role.
- **Lists.** Offer `list`, which returns one `Page`, and `all`, which returns a `Paged`. Both take
  `(<keys>, ?XFilter $filter = null, int $page = 1, ?int $perPage = null)`. If the query has
  `include_total_count`, `list` ends with `bool $includeTotalCount = false`. Give `all()` the
  largest `per_page` of the list if it is not 100. A `Paged` ends at the first empty page. So
  `elements.listOperationApprovals`, which can give an empty page before the end, has no iterator.
- **PDP.** A service for the PDP gets the caller of the PDP. The scope does not apply there. A call
  that only reads is a `Route::decision`. Add `->onlyInContainer()` to a route that the cloud PDP
  does not serve, so that its error says so.
- **Errors.** Throw nothing yourself, except an `\InvalidArgumentException` for what `refuses` of
  the entry lists. `Caller` turns each failure into an exception of `Permit\Exception`, and a bad
  key into an `\InvalidArgumentException` before it sends anything.
- **Credentials.** No exception, trace, log or dump may show one, also if the server sends it back.
  Give the parameter `#[\SensitiveParameter]`. A `Secret` in the body is known already. Use
  `withBearer()` for a token that replaces the API key, `withSecrets()` for other credentials, and
  `withPossibleSecrets()` for values that are mostly ordinary text, such as headers. Test it with an
  error reply that repeats the credential.
- **Docs.** Start with a sentence that says what the method does. Name what each parameter means,
  and each exception that a caller can act on, then `@throws PermitException If the call fails`. A
  method that returns a `Paged` sends nothing itself, so it has no `@throws` for that. The text of
  its `@return` says that a loop over it throws. For the `stage` `early-access`, say that the API
  can change, and the method with it, also in a minor release. `PublicApiTest` checks most of this.

A public signature names only types of PHP and public types of the SDK. Nothing of `Permit\Internal`
can be in it.

## Models

The classes in `src/Model` are generated from `ir.json`. Do not edit them.

```sh
composer models
```

The emitter decides what null does in a field of a request. It clears the value if `ir.json` says
so. It is left out for the few fields that `LEFT_OUT` in `api-specs/emitter.py` names, such as a
description. Everywhere else it throws a `\TypeError`, because a null for the tenant or the resource
instance of a role would make the role wider. `NULL_REFUSED` names the fields that do so although
the API requires them: the SDK sends null only if the caller leaves the field out. If a field gets
or loses one of these rules, null does something else in the code of customers. That is a break, so
it needs an entry with an ID in [MIGRATION.md](../MIGRATION.md). The snapshot of the public API
shows it, because the type or the default of the parameter changes.

If `refuses` of a field has `blank`, the model refuses a blank text before the SDK sends it. The
emitter stops at any other rule that it does not know.

## Facts

The services for users, tenants, role assignments, resource instances and relationship tuples take
`Facts` in place of `Caller`. It has the same methods. With the option `factsViaPdp` it sends each
call to the PDP container, where the scope does not apply. Write the route and the call as for the
API.

These five services have `waitForSync()`, which returns a copy whose calls wait until the container
has the change. Mark a route with `->thatWaits()` if `waits_for_sync` is true in `ir.json`, and say
in the doc of the method that it can wait. Every other call on such a copy throws a
`\LogicException`. The wait is added to the time limit of the call. Do not add it yourself.

A few methods let the server wait in another way, with an argument `$wait` in seconds. Check it with
`Arguments::wait()`, send it in the query, and add it to the time limit with `withWait()`.

## When to send again

`rule` in `resend` of the entry says it. Each factory of `Route` has the rule that is right for most
operations:

| Rule | Sent again after | Default for |
| --- | --- | --- |
| `Resend::IfFailed` | 429, 500, 502, 503, 504, no complete reply | `get`, `put`, `delete`, `decision` |
| `Resend::IfRefused` | 429 | `post`, `patch` |
| `Resend::IfFailedOrConflict` | The same as `IfFailed`, and 409 | |
| `Resend::Never` | | |

After a failure other than 429, `IfFailed` also repeats a 409, because the server can still be at
work on the first request. A call that ran out of time is never sent again.

Name a rule only if `ir.json` has another one than the factory: it is the last argument of
`Route::post()` and `Route::put()`. An entry can also have `exceptions`, for one value of a field of
the body. Then choose the rule by that value, as `RoleAssignmentsService::assigning()` does. The
rules in `ir.json` come from what the API does with the same request twice. If you are not sure
about a new operation, use `if_refused`.

A DELETE without a body can answer 404 with the error code `NOT_FOUND` after an unclear failure. An
earlier attempt of the call then deleted the object, so the method returns. A 404 to the first
attempt throws.

## The test

A test of a service extends `ServiceTestCase`, which starts a stub server and has a client for it in
`$this->permit`. Check the request, and what the method returns. Use a key that needs encoding:

```php
#[Test]
public function readsAUser(): void
{
    $this->server->then(StubServer::reply(200, self::USER));

    $user = $this->permit->users()->get('a b');

    self::assertSame('a b', $user->key);
    $this->assertSent('GET', '/v2/facts/p/e/users/a%20b');
}
```

The wire cases in `api-specs/conformance` check the request, the reply and the error of every
operation, with the same data for each Permit SDK. `ConformanceTest` plays all of them. So the test
of the service only needs what they cannot check: arguments that are refused, a resend rule of its
own, `waitForSync()`, and credentials that a reply repeats. `CoverageTest` fails if an operation has
no method, no call in the test of its service, or no wire case that is played.

```sh
vendor/bin/phpunit --filter 'plays@users\..*' tests/Conformance
vendor/bin/phpunit --filter 'plays@users.get/keys' tests/Conformance
vendor/bin/phpunit --filter UsersServiceTest
```

The first line plays all cases of one service, and the second one a single case. They need Python
3.11 or later, because the stub server of the spec kit compares the requests and the results. If a
case fails, read it in the file of the service, or search the folder for its ID. Never change a case
to make it pass: all SDKs have the same ones.

A case can be skipped only for a reason that the case itself allows, such as `typed` for a call that
the types of PHP refuse. `tests/Conformance/skipped.txt` has the ID and the reason of each such
case, sorted by ID. A case fails if it is skipped and not in this file, and also if it is there and
PHP can play it. For the reason `null_left_out`, the test makes the call, and compares the request
with the body of the case without its null.

## Before you commit

1. For a new operation, change the [spec kit](../api-specs/README.md) first, and in every SDK in the
   same way. Then run `composer models`.
2. Add a call to the example of the service in `examples/`, or a new example for a new service. An
   example ends with a comment that shows what it prints. Put the requests that it sends into
   `tests/Docs/ExampleCases.php`, and those of a new sample in a page into `SampleCases.php`. Then
   run `vendor/bin/phpunit tests/Docs/ExamplesTest.php tests/Docs/ReadmeTest.php`.
3. Run `composer api`, and read the difference of `api/permit-php.txt`. A line that changed or that
   is gone can break the code of a customer.
4. Run `composer format`, `composer typecheck` and the tests above.
