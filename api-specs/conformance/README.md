# The wire cases

Each case is one call of an SDK: the arguments, the exact HTTP requests that the call has to send,
the scripted replies, and the result or the error that the caller has to get. The tests of every SDK
play the same cases against a server on the local machine, so that all SDKs behave in the same way.

A case never needs the network, an API key or a running PDP. The keys in the files are made up.

The files are generated. Do not edit them: see [Change the cases](#change-the-cases).

## Files

There is one file for each service, with the name that `services` in `ir.json` gives it, such as
`users.json`. `permit.json` has the methods of the client itself. For each method such a file has:

| End of the ID | The case |
| --- | --- |
| `/all` | Every optional argument, filter and field is set |
| `/required` | Only what is required. Left out if the method has no options, because `/all` is the same then. |
| `/keys` | Keys and texts with a space, `+`, `%` and letters outside ASCII |
| `/error` | The API or the PDP answers with an error |
| `/refuses-slash-in-<key>` | A key of the path with a slash, which is refused before anything is sent |

The other files are about one subject:

| File | Subject |
| --- | --- |
| `checks.json` | Permission checks: every reply that is no decision, refused arguments, tenants, contexts |
| `authZen.json` | The service `authZen`, with the same tables, and the pages of a search |
| `facts.json` | Facts through the PDP container, and the wait for a change |
| `paging.json` | Pages of a list, and iterators |
| `errors.json` | The kind of each error, and what is read from its body |
| `retries.json` | When a request is sent again, and timeouts |
| `nulls.json` | A field that is not set, one that is set to null, and one that cannot be null |
| `encoding.json` | Keys, texts and numbers in paths, queries and bodies |
| `replies.json` | Replies that are not what the method returns |
| `refusals.json` | Arguments that are refused before anything is sent |
| `secrets.json` | Texts that no print, error or log may show |
| `settings.json` | The scope of the API key, and settings that are refused |

## The form of a file

A file is one JSON object:

| Key | Contents |
| --- | --- |
| `format` | 1. A runner refuses another number. |
| `about` | What the file is about |
| `secrets` | The texts that the mark `$secret` names |
| `reasons` | Every reason for which a case of this file can be skipped, and what it means |
| `defaults` | See [Compare the result](#compare-the-result) |
| `cases` | The cases |

```json
{
  "id": "users.unassignRole/required",
  "operation": "unassign_role_from_user",
  "do": "users.unassignRole",
  "client": {"scope": {"project": "p", "environment": "e"}},
  "args": {"path": {"user_id": "ann"}, "body": {"role": "editor", "tenant": "acme"}},
  "request": {
    "server": "api",
    "method": "DELETE",
    "target": "/v2/facts/p/e/users/ann/roles",
    "body": {"role": "editor", "tenant": "acme"}
  },
  "reply": {"status": 200, "body": {"key": "ann"}},
  "ok": null
}
```

| Key of a case | Contents |
| --- | --- |
| `id` | `<service>.<method>/<what>`. It is different for every case of all files and stays the same, so use it as the name of the test. |
| `operation` | The `id` of the operation in `ir.json`, or of the container route if the request goes through the PDP container |
| `do` | The method to call. See [Names](#names). |
| `about` | Optional. What to know about the case. |
| `client` | Optional. The settings that differ from the default. See [Settings](#settings). |
| `derive` | Optional. A changed copy of the client to call. See [Settings](#settings). |
| `repeat` | Optional. How often to make the same call with the same client. Compare the last result. |
| `take` | Optional. Call the iterator in place of the method, and read this many items. `null` reads all. |
| `args` | The arguments. See [Arguments](#arguments). |
| `request` | One request, or a list of them in their order. `[]`: nothing may be sent. |
| `reply` | One reply, or a list with one for each request. See [Play the replies](#play-the-replies). |
| `ok` or `fail` | The result or the error. A case has exactly one of them. |
| `hides` | Optional. Texts that the SDK may not show. See [What the SDK shows](#what-the-sdk-shows). |
| `may_skip` | Optional. The reasons that allow a runner to skip the case. See [Skip a case](#skip-a-case). |

A runner fails if a case has a key, a setting, an argument or a mark that it does not know. It never
ignores one.

## Values

A name that is absent means "not set": the runner does not mention it to the SDK. `null` means "set to
null": the runner uses the way in which the SDK sends a null. The two are never the same.

| In a case | Meaning |
| --- | --- |
| `{}` and `[]` | An empty object and an empty list. They stay different, also in a language with one type for both. |
| A number without a point | A whole number up to 2^53 - 1 |
| A number with a point | The 64-bit floating-point number that is nearest to it |
| A time | A text such as `2026-01-02T03:04:05Z`. Give the SDK its own type for a time, if it takes one. |
| The value of an enum | Its text in the request |

A **mark** is an object with exactly one name, which starts with `$`:

| Mark | Stands for |
| --- | --- |
| `{"$int": "9007199254740993"}` | A whole number of any size, with every digit |
| `{"$float": "1e20"}` | A floating-point number whose JSON text could be read as a whole number, or `nan`, `inf` or `-inf` |
| `{"$bytes": "/w=="}` | Bytes in Base64. As an argument, it is a text that is not valid Unicode. As the `text` of a reply, it is the body. |
| `{"$secret": "api_key"}` | The text with this name in `secrets` |

A runner that hands a result to the [reference stub server](#the-reference-stub-server) can use two more:

| Mark | Stands for |
| --- | --- |
| `{"$secret_value": "text"}` | The text of a credential that the SDK wraps in a type of its own |
| `{"$data": {"$int": "a"}}` | An object of the caller that would look like a mark |

## What a runner does

For each case, in any order and one at a time:

1. Start the stub server with the replies of the case, and with no recorded requests.
2. Build a client with the default settings of a test and those in `client`. If that fails, the result
   is a failure of the kind `invalid_config`.
3. Make the copy that `derive` describes, if there is one.
4. Call the method in `do` with `args`, or its iterator if the case has `take`. Do it `repeat` times.
5. Turn the result or the error into the form below, and close the client.
6. Compare the requests, the result and the shown texts. Report every difference with the ID of the
   case, and go on with the next one.

A case passes only if nothing differs. A runner also fails if it found no case at all, and it prints how
many cases passed, failed and were skipped, by reason.

- The runner uses only the public methods of the SDK. It uses a JSON reader that is not the one of the
  SDK, so that a mistake of the SDK is not on both sides.
- The runner never sends a call again, and does not fill in an argument that the case does not have.
- An error that the SDK does not document, such as a null dereference, is the kind `other`. No case
  expects it, so the case fails.
- A test for one service plays the cases whose `do` starts with the name of that service, from all files.

## Names

`do` and the names in `args` are those of `ir.json`. A runner finds the method by a rule, and has a table
only for the methods that do not follow it.

| | `users.assignRole` | The iterator of `users.list` | `permit.check` |
| --- | --- | --- | --- |
| Ruby | `permit.users.assign_role` | `permit.users.all` | `permit.check` |
| PHP | `$permit->users()->assignRole` | `$permit->users()->all` | `$permit->check` |
| C++ | `client.users().assign_role` | `client.users().all` | `client.check` |
| Erlang | `permitio_users:assign_role` | `permitio_users:all` | `permitio:check` |

- The name of an iterator is `paging.iterator.name` of the operation in `ir.json`.
- The arguments and their order are `arguments` of the operation, and the name of a field in an SDK is
  `sdk_name` of the field.
- Two methods have no operation of their own: `permit.filterObjects` and `users.getAssignedRoles`.

## Settings

These are the settings of a client if the case does not name others: the API key `api_key` of `secrets`,
the URL of the stub server for the API, and the one for the PDP. Everything else is the default of the
SDK. Do not take a setting from an environment variable.

| Setting | Value |
| --- | --- |
| `api_key`, `api_url`, `pdp_url` | A text that replaces the one above |
| `scope` | `{"project": "p", "environment": "e"}`. `environment` can be absent. Without `scope`, the client asks the API which scope the key has, and the case expects that request. |
| `timeout_ms`, `api_timeout_ms`, `pdp_timeout_ms` | The timeout of a call in milliseconds: of every call, of calls to the API, of calls to the PDP. A call for facts has the one of the API, also through the PDP container. |
| `retry` | `false`: never send a request again. Or `{"attempts": 4, "backoff_ms": 1}`: `attempts` counts the first request too, so this is 3 retries. |
| `facts_via_pdp` | `true`: facts go through the PDP container |
| `wait_for_sync` | `{"ms": 1500, "policy": "fail"}`: the wait for a change. `policy` is `ignore` or `fail`, and can be absent. |
| `default_tenant` | A text, or `null` for a client without a default tenant |
| `context` | The context that the client adds to every check |
| `log` | `true`: give the client a logger that keeps every message, at every level |

`derive` has `scope`, `timeout_ms` or `wait_for_sync`, with the same values. They are given to the
method that returns a changed copy of a client or a service, and not to the client itself. If making the
copy fails, the result is a failure of the kind `invalid_argument`.

If a setting has another unit in the SDK, such as seconds, the runner converts it.

## Arguments

`args` has up to four parts, by `in` and `key` of an argument in `ir.json`:

| Part | Contents |
| --- | --- |
| `path` | The keys of the path, such as `{"user_id": "ann"}` |
| `query` | The filters, `page`, `per_page`, and arguments such as `wait`. A parameter that takes several values is a list. `attr_tier` is the filter for the attribute `tier`. A filter that is `null`, `[]` or a blank text was given by the caller, so the runner passes it on, and the SDK refuses it. The filter `role` can be an empty text for the two methods that list users. |
| `body` | The body. For an argument with a `key` it has the value under that name, and a point in the key leads into an object: `action.name` is `{"action": {"name": …}}`. For a body with the form `wrapped_list` it is the list that the caller gives. |
| `token` | The credential of a call that does not use the API key |

- The project and the environment of the client are no arguments. A method that acts on another project has
  it in `path`.
- If an SDK takes a key or an object, the form of the value decides: `"ann"` is the short form, and
  `{"key": "ann"}` the object.
- `wait` is a number of seconds.
- `tenant` in the `properties` of a resource of `authZen` is its tenant. Give it in the way in which the SDK
  takes the tenant.
- `permit.filterObjects` has `user`, `action`, `objects` and `context` in `body`. Each entry of `objects`
  is a resource, and the result has the allowed entries.
- `users.getAssignedRoles` has `user` and `tenant` in `query`.

## The stub server

A runner can use the [reference stub server](#the-reference-stub-server), or one in its own language that
runs inside the test process. Either has two addresses, one for the API and one for the PDP, and speaks
HTTP/1.1 with connections that stay open.

### Record the requests

The server records each request before it answers, in one list for both addresses and in the order of
arrival:

- `server`: `api` or `pdp`, by the address
- `method`
- `target`: the text between the method and `HTTP/1.1`, exactly as it arrived. A server that shows only
  a decoded path cannot be used, because it hides a wrong encoding.
- `headers`: a list of names and values, so that a header that was sent twice is there twice
- `body`: the bytes, after a chunked body was put together, and before anything decodes them

A request without a reply that is left gets the status 418 with the body
`{"error_code": "UNEXPECTED_REQUEST"}`, and is recorded too. Such a request always fails the case.

### Play the replies

Each request takes the next reply, whatever the request is.

| Reply | What the server does |
| --- | --- |
| `{"status": 200, "body": …}` | Sends `body` as JSON. Every digit of a number has to arrive, also of `$int`. |
| `{"status": 200, "text": "…"}` | Sends the text, or the bytes of `$bytes`, as they are |
| `{"status": 204}` | Sends an empty body |
| `"drop"` | Closes the connection without a reply |
| `"cut"` | Sends the head of a reply with `Content-Length: 1000`, then the body below, which is shorter, and closes the connection |
| `{"stall_ms": 5000}` | Sends the same as `"cut"`, but keeps the connection open for this time before it closes it |

- A reply can have `headers`. `Content-Type` is `application/json` if they do not name another one.
- The body of `"cut"` and of `stall_ms` is a complete answer that allows everything. A client that does
  not see that the body is too short takes it for a decision, and the case fails:

  ```json
  {"allow":true,"allowed_tenants":[],"decision":true,"results":[],"evaluations":[]}
  ```

- If replies are left at the end, the case fails.

## Compare the requests

There are as many requests as the case has, in the same order. For each of them:

**`server` and `method`** are equal.

**`target`**: split it at the first `?`. The paths are equal byte by byte, with the digits of an escape in
capitals: `a%2Fb` is not `a%2fb`, and a space is `%20` and never `+`. Split the query at `&` into pairs and
compare them without decoding. The order of different names does not matter. The order of the values of one
name does.

**`body`**: without `body` in the case, the request has no body, also not `{}`. Otherwise parse it, and
compare it as JSON:

- Objects are equal if they have the same names with equal values, in any order. A name that is `null` is
  not the same as a name that is absent. An object with the same name twice is no valid body.
- Lists are equal if they have equal values in the same order.
- Texts are equal if they have the same code points. They are not normalized.
- Numbers are equal if they have exactly the same value: `10`, `10.0` and `1e1` are equal, and
  9007199254740993 and 9007199254740992 are not. So parse numbers into whole numbers and decimals of any
  size, and not into floating-point numbers.
- `true` is not `1`, and `"1"` is not `1`.

**Headers**: names have no case. `headers` of a request in the case names those that differ from this
table:

| Header | Value |
| --- | --- |
| `Authorization` | `Bearer ` and the API key |
| `Accept` | `application/json` |
| `Content-Type` | `application/json` if there is a body, otherwise absent |
| `X-Tenant-ID`, `X-Wait-Timeout`, `X-Timeout-Policy` | Absent |
| `User-Agent`, `X-Permit-SDK-Version` | Any text that is not empty |

Other headers do not matter.

## Compare the result

The runner turns the result into JSON with the names of the API, whatever the SDK calls them:

| Result | JSON |
| --- | --- |
| Nothing | `null` |
| A model | An object with the `name` of each field, and not its `sdk_name` |
| A page | `{"items": [...], "total_count": 1, "page_count": 1}` |
| An iterator | The list of the items that it gave |
| `permit.getScope` | `{"project": "…", "environment": "…"}` |
| `users.sync` | `{"user": {…}, "created": true}` |
| A credential | Its text |
| A time | Its text with the zone |

It is equal to `ok` by the rules for a body, with three exceptions:

- A field that is absent or null in `ok` can be absent or null in the result. It can also have a value that
  `defaults` lists for its name: the default of the spec, or an empty list or object. A field that can say
  something of its own by being null has no other value there.
- A field that is in the result and not in `ok` fails the case otherwise. So the field `a_later_field`,
  which some replies have, may not be in a model.
- Two times are equal if they are the same moment. A time without a zone is in UTC.

### Compare the failure

`fail` has only what matters. What it does not name is not compared.

| Key | Compared with |
| --- | --- |
| `kind` | The kind of the error |
| `status` | The HTTP status that the error has |
| `code` | The error code of the API. `null`: the error has none. |
| `details` | `additional_info` of the reply, as JSON |
| `request_id` | The ID of the request |
| `says` | A list. The message that a caller sees has each of these texts, such as the `name` in `ir.json` of the operation that failed. |

The kind comes from the public type of the error, and never from the text of its message:

| `kind` | When |
| --- | --- |
| `unauthorized` | 401 |
| `forbidden` | 403 |
| `not_found` | 404 |
| `conflict` | 409 |
| `validation` | 422 |
| `rate_limited` | 429 |
| `server` | 500 to 599 |
| `api` | Any other status that is no success |
| `connection` | No complete reply: refused, closed or cut |
| `timeout` | The timeout of the client ended the call |
| `unexpected_response` | A reply that is not what the method returns: no JSON, another type, a missing field, or a redirect |
| `invalid_argument` | The SDK refused the call before it sent the request. It can have asked for the scope of the API key. |
| `invalid_config` | The SDK refused the settings of the client |

A redirect is an `unexpected_response`. No SDK follows it, so the API key never reaches another host.

### What the SDK shows

If a case has `hides`, the runner collects everything that a customer could print:

- the text form of the client, of each argument that is a type of the SDK, and of the result
- the message, the text form and the trace of an error, and of the errors that caused it
- every message of the logger, if the case has `log`

None of these texts may have one of the texts in `hides` in it.

## Skip a case

Some languages cannot make some calls: a language with types does not compile a call with a number in
place of a text. A runner may skip a case only if `may_skip` of the case has the reason:

| Reason | Meaning |
| --- | --- |
| `typed` | The types of the language do not let a caller write this call. |
| `wide_integers` | The language has no whole number above 2^63 - 1 that keeps every digit. |
| `finite_numbers` | The language has no such number. |
| `null_left_out` | The SDK documents that null means not set here, as the API takes it. |
| `valid_text` | The language has no text that is not valid Unicode. |

- The runner reports the case as skipped with that reason. For any other reason the case fails.
- `reasons` of the file says the same, so a runner can print it.
- A method, a setting or an iterator that the SDK does not have is no reason. The case fails.
- `typed` is also the reason for `null` as a filter if the language cannot tell it from a filter that was not
  given, such as C++ with an empty `std::optional`. If the language can, the SDK refuses it, and the runner
  plays the case. No case with an empty list as a filter can be skipped. A blank text can be skipped only
  for a filter with the type `enum`, if the language has no way to give such a value.
- `null_left_out` is no reason for a field that an SDK has to refuse as null, such as
  `resource_instance_id` of `UserInviteCreate`, or as the tenant of a role.

## The reference stub server

`kit.py` can play the cases. It also compares, so a runner needs neither a server nor the rules above:

```sh
python3 api-specs/kit.py stub --until-eof
```

It listens on 127.0.0.1 only, on free ports, and prints one line when it is ready:

```json
{"api": "http://127.0.0.1:50001", "pdp": "http://127.0.0.1:50002", "control": "http://127.0.0.1:50003"}
```

`api` and `pdp` are the URLs for the SDK. The runner sends its commands to `control`:

| Command | Body | Answer |
| --- | --- | --- |
| `POST /case` | `{"id": "users.get/all"}` | The case. Its replies start again from the first one, and the recorded requests are gone. |
| `GET /requests` | | `{"requests": [...]}`: what arrived since then. Each has `server`, `method`, `target`, `headers` as a list of pairs, and `body`: a text, `null` without a body, or `$bytes` if it is not UTF-8. |
| `POST /verdict` | The result, see below | `{"problems": [...]}`: a text for each difference. The case passed if the list is empty. |
| `POST /shutdown` | `{}` | `{}`, and the server ends |

The result is one of these. `texts` is what the SDK showed, and can be absent:

```json
{"ok": {"key": "ann"}, "texts": ["User(key=ann)"]}
{"fail": {"kind": "not_found", "status": 404, "message": "get_user: status 404"}, "texts": []}
{"unsupported": "typed"}
```

- `fail` has the keys of the table above, and `message` in place of `says`.
- Write whole numbers above 2^53 - 1 with all digits, or as `$int`.
- A wrong command gets 404 for an unknown path or case, and 400 for a body that is no JSON or has an unknown
  mark, with `{"error": "…"}`.
- With `--until-eof` the server ends when its standard input ends, so it cannot outlive a runner that
  crashed. Without it, send `/shutdown`. `--port` sets the port of `control`.
- It plays one case at a time. Start one server for each process that runs tests at the same time.

## Change the cases

The cases come from `ir.json` and from `permit_cases/`. The same input always gives the same bytes.

```sh
python3 api-specs/kit.py cases
python3 api-specs/kit.py cases --check
```

`cases` writes the files. Both commands then work out from `ir.json`, and not from the modules that make the
cases, what each call has to send and to give, and compare: the number of requests, their route, parameters,
headers and body, the replies, the result, and the error. They print how many of the 216 operations have all
their cases, and fail if one is missing.

| Module | Makes |
| --- | --- |
| `examples.py` | A value for each type, field and model |
| `calls.py` | The cases of the service files |
| `decisions.py`, `checks.py`, `authzen.py` | The cases of permission checks |
| `facts.py`, `paging.py`, `retries.py`, `errors.py` | The file with the same name |
| `values.py` | `nulls.json`, `encoding.json`, `replies.json` |
| `settings.py` | `refusals.json`, `secrets.json`, `settings.json` |
| `catalogue.py` | Puts the files together |
| `validate.py`, `kinds.py`, `coverage.py` | The checks |
| `sends.py`, `outcomes.py` | What the checks expect: what a call sends, and how it ends after its replies |
| `compare.py`, `stub.py` | The reference stub server |

After a change of `ir.json`, run `cases` and read the difference. Change the cases in every SDK in the same
way.

## Known differences of the Java SDK

The expected values are what the Java SDK 3.0 does, apart from the newer cases below. Every other case was
played with it: it skips 121 for the reasons `typed` and `valid_text`, and differs in four:

- `users.get/refuses-key-newline`, `users.get/refuses-key-null-character` and
  `users.get/refuses-key-control-character`: Java refuses a control character in a key only on the way
  through the PDP container, and sends it encoded to the API.
- `users.get/all-connections-lost`: the HTTP client of Java sends a `GET` once more by itself after a lost
  connection, so five requests arrive in place of four.

It also does not return `page_count` of a page, so that number was not compared.

These cases are newer, and were not played with it. The last column says what it does:

| Cases | Java SDK 3.0 |
| --- | --- |
| `refuses-null-in-<filter>`, `users.getAssignedRoles/refuses-null-user` and `/refuses-null-tenant`, `permit.getUserPermissions/null-tenants` | Refuses them too |
| `refuses-empty-list-in-<filter>` | Differs: an empty list does not filter a list call |
| `refuses-empty-<filter>` and `refuses-spaces-<filter>` of `apiKeys.list`, `auditLogs.list` and `conditionSetRules.list`, and of the filters `search`, `search_operator`, `status` and `type` of the other lists | Differs: sends the text. It refuses a blank `search` of the resource instances, as in the older cases. |
| `refuses-empty-<model>.<field>`, `refuses-spaces-<model>.<field>` | Differs: sends the text |
| `userInvites.create/refuses-null-UserInviteCreate.resource_instance_id` | Refuses it too |
| `auditLogs.list/only-timestamp_from`, `/only-timestamp_to` | Cannot be written: it takes both times or none |
| `apiKeys.get/refuses-the-key-scope`, `resourceInstances.get/refuses-the-key-detailed`, `/pdp-refuses-the-key-detailed` | Differs: sends the request |
| `takes-the-key-detailed`, `takes-detailed-with-its-resource`, `empty-role`, `rule-for-a-role`, `empty-settings`, `starts-at-a-page`, `property-tenant` | Does the same |
| `timeout-of-the-pdp`, `no-timeout-of-the-api`, `no-timeout-of-the-pdp`, `pdp-timeout-of-the-api`, `pdp-no-timeout-of-the-pdp` | Does the same |
| `users.get/body-…-in-detail`, `/body-…-in-information`, `/day-that-does-not-exist` | Does the same |
| `conditionSets.create/refuses-a-resource-without-a-type`, `/refuses-a-resource-of-a-user-set` | Differs: sends the request |
| `proxyConfigs.create/refuses-…` and `proxyConfigs.update/refuses-…` for a blank token, login or header, and for no headers | Differs: sends the request |
| `takes-a-user-alone`, `takes-a-password-alone` | Does the same |
| `userInvites.approve/hides-the-text-of-the-reply` | Not compared yet |
| `roleAssignments.assign/conflict-first`, `/conflict-after-429`, `/conflict-after-503` | Does the same |

