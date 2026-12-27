# The spec kit

This folder says which operations of the Permit API and the PDP an SDK covers, and describes them
in one file, `ir.json`, for the code generators of the SDKs. Several SDKs have the same copy of it,
so that they cover the same operations in the same way. It is not part of a released package.

It needs Python 3.11 or later and no other package.

| Path | Contents | Shared |
| --- | --- | --- |
| `specs/` | The pinned specs, and the decisions about them | yes |
| `ir.json` | The IR: every covered operation and its models, for any language. Generated from `specs/`. | yes |
| `kit.py`, `permit_specs/`, `permit_cases/` | The tool | yes |
| `tests/` | The unit tests of the tool | yes |
| `conformance/` | The wire cases: calls with the exact requests, the replies and the result of each, for the tests of an SDK. Generated from `ir.json` and `permit_cases/`. Its [README](conformance/README.md) says how to run them. | yes |
| `emitter.py` | Writes the models of this repository in its language | no |

Change a shared file in every SDK in the same way.

## Commands

```sh
python3 api-specs/kit.py check
python3 api-specs/kit.py ir
python3 api-specs/kit.py models
python3 api-specs/kit.py models --check
python3 api-specs/kit.py cases
python3 api-specs/kit.py cases --check
python3 api-specs/kit.py stub --until-eof
python3 api-specs/kit.py refresh control-plane
python3 api-specs/kit.py compare
python3 -m unittest discover -s api-specs/tests -t api-specs
```

| Command | What it does |
| --- | --- |
| `check` | Checks every file in `specs/`, and that `ir.json` is current. It fails unless exactly 216 operations are covered: 190 of the API and 26 of the PDP. |
| `ir` | Writes `ir.json`. The same input always gives the same bytes. |
| `models` | Writes the generated files of this repository with `emitter.py`. It deletes nothing: it fails and names each file that is not generated any more. |
| `models --check` | Writes nothing, and fails if a generated file is not current |
| `cases` | Writes the files of `conformance/`, checks every case against `ir.json`, and prints how many of the 216 operations have all their cases. It fails if one is missing. |
| `cases --check` | The same, but it writes nothing, and fails if a file is not current |
| `stub` | Plays the wire cases on local ports, for the tests of an SDK in any language |
| `refresh` | Pins the published version of one spec |
| `compare` | Compares the pinned specs with the published ones, and changes nothing. It fails only if it could not compare one. |

The commands work from any folder. The exit code is 0 or 1, and each problem has a line of its own
on the standard error output. CI needs `check`, `models --check`, `cases --check` and the unit tests.
None of these uses the network.

## The files in `specs/`

| File | Contents |
| --- | --- |
| `control-plane.json`, `pdp-container.json`, `pdp-cloud.json` | The specs as published, in normal form. Do not edit them. |
| `sources.json` | Where each spec came from: URL or image, date, SHA-256 as fetched and as pinned, number of operations |
| `corrections.json` | Reviewed corrections, for where a spec is wrong |
| `operations.json` | The registry: the decision for each operation of the specs |
| `calls.json` | What a spec does not say about a method: its arguments, its filters, its texts |
| `models.json` | The name of each model, and the fields that need a decision |
| `behaviour.json` | What the API and the PDP do where a spec does not say, with the evidence |

### Refresh a spec

```sh
python3 api-specs/kit.py refresh control-plane
python3 api-specs/kit.py refresh pdp-cloud
python3 api-specs/kit.py refresh pdp-container permitio/pdp-v2:TAG@sha256:DIGEST
python3 api-specs/kit.py check
```

No refresh needs an API key. The PDP container publishes its spec only from its image, so that
refresh runs the image with Docker, without a network. Without an image it uses the recorded one.

Normal form sorts the keys and leaves out `example` and `examples`, because the API makes up new
IDs for its examples each time a server starts. When nothing else changed, a refresh changes no
file.

After a refresh, `check` lists each operation without a row, each stale row, each stale correction
and each model or field that needs a decision. Decide about each of them, then:

1. Run `check` again until only `ir.json` is out of date.
2. Run `ir`, and read the difference of `ir.json`.
3. Run `models`, and delete the files that it names.
4. Run `cases`, and read the difference of `conformance/`.
5. Do the same in the other SDKs.

If the number of covered operations changes, change `COVERED_COUNTS` in `permit_specs/registry.py`
and its test too.

### Known differences from the published spec

The API published a newer spec between 2026-12-22, when `control-plane.json` was pinned, and
2026-12-24. The pinned one stays, so that all SDKs describe the same API. The newer one adds:

- five error codes: `ATTRIBUTE_USED_BY_FLAGS`, `FLAGS_DECIDE_USE`, `FLAGS_EXIST`,
  `FLAGS_NOT_COPIED` and `USE_THE_FLAGS_API`. An SDK keeps an error code that it does not know, so
  it needs no change.
- other texts for the copy of an environment, for the creation of a policy repository and for the
  field `autogenerated` of a condition set

It removes nothing, and adds no operation and no field. `compare` lists these differences until the
next refresh.

### Correct a spec

A correction has an `id`, the `spec`, a `ticket`, a `reason` and its `changes`. Each change has a
`path` (a JSON pointer) and:

- `expect` and `value` to replace a value
- `expect` alone to remove it
- `value` alone to add it

`expect` must equal what the spec holds, and an added path must not exist. So a correction fails
once the published spec is right, and can then be removed. Corrections apply in memory, in the
order listed. The key `x-any-method` stands for a path that takes every HTTP method.

### Decide about an operation

`operations.json` has one row for each operation on one line, under `api` or `pdp`, sorted by path.

| Key | Meaning |
| --- | --- |
| `route`, `id`, `stage`, `servedBy` | From the spec, and compared with it. `stage` is `ga`, `early-access` or `deprecated`. `servedBy` says which PDP has a route: `container`, `cloud` or `container+cloud`. |
| `reply` | The form of a successful reply, compared with the spec: `none`, `one`, `list` or `page`. `none` also when only some successful replies have a body, and `page` when the API returns a list or a page. Left out where the spec does not say, and on an excluded row. |
| `requires` | The required parameters outside the path, compared with the spec, such as `header X-Request-ID`. For a route of both PDPs, those of either. Left out when there are none, and on an excluded row. |
| `status` | `covered`: a method of the SDKs sends it. `excluded`: the SDKs do not send it. |
| `service`, `method` | The method. `users` and `list` mean the method `list` of the service `users`. The service `permit` means a method of the client itself. |
| `noMethod` | In place of `service` and `method`: why a covered route has no method of its own |
| `resend` | When a call is sent again: `if_failed`, `if_refused`, `if_failed_or_conflict` or `never`. See [Resend](#resend). |
| `resendWhen` | Another rule for a value of a field of the body |
| `waits` | `true` if the PDP container can wait until the change arrived |
| `reason` | For an excluded row, a key of `reasons` at the top of the file |
| `note` | What to know before implementing it |

Iterators such as `all`, and helpers such as `filterObjects`, use a listed operation and have no
row. A facts route of the PDP names the same method as its route of the API, which has the rules
for both.

### Describe a call

`calls.json` has one row in `calls` for each method, and:

- `services`: the text of each service
- `throughContainer`: the services whose calls can go through the PDP container
- `filters`: the filters of the lists, by a name that the call names in `filters`. `value` is the
  text of the value, `refuses` is what the SDK refuses, and `calls` limits a filter to some calls.
  The check fails for a filter that takes a list and does not refuse `empty`.
- `omitted`: the parameters of the specs that the SDKs do not offer, each with its `reason`. The
  check fails for a parameter that is neither offered nor omitted.
- `helpers`: the methods without an operation of their own

| Key of a call | Meaning |
| --- | --- |
| `call` | `service.method` |
| `name` | A name for errors, where the `id` of the spec is not clear |
| `doc`, `returns`, `errors`, `refuses` | The texts of the method |
| `arguments` | In order. `to` says where each goes: `path user_id`, `body`, `body action`, `query wait` or `header Authorization`. |
| `pathFromBody` | A path parameter that the body gives |
| `iterator` | The name of the method that reads all pages |
| `reads` | The one field of the reply that the method reads, and what it returns. Or in `only`, the one model that it returns, of a route with several. |
| `headers` | Headers that the SDK sets itself |
| `secrets` | Where the body has a credential |
| `elsewhere` | What to call with a PDP that does not serve the route |
| `java` | The signatures in the Java SDK |

### Name a model

`models.json` holds what must not change by itself. The names of the schemas of the PDP start with
`pdp-container#` or `pdp-cloud#`.

- `models`: one row for each schema, with the `name` of the model. A new or renamed schema has no
  row, so the check fails. If the API only renamed the schema, change `schema` and keep `name`. A
  name writes an acronym as a word: `ApiKeyRead` for the schema `APIKeyRead`. `required` is the
  order in which a caller gives the required values.
- `names`: the name of a field in an SDK, where its JSON name is not clear. `env_id` applies to
  every model, and `APIKeyRead.env` to one schema. The check fails for a name that is the JSON name
  of another field of the same model.
- `notes`: what the text of a schema or a field says before the text of the spec. For the PDP it
  replaces the text of the spec. `ConditionSetType.userset` is the text of one value of an enum,
  which no spec describes. An enum without a schema has its `name` there: `MappingRuleUrlType.regex`.
  The check fails for a note whose schema, field or value does not exist.
- `spelling`: spelling mistakes and internal names in the texts of the spec, with the right text
- `refuses`: what the SDK refuses as the value of a field
- `fields`: one row for each field that needs a decision, with `as`, and a `reason` where the
  second table says

| `as` of a model | Meaning |
| --- | --- |
| `page` | A page of a list. Only its items get a model. The check fails when it has anything but the items and the counts. |
| `empty` | A result without fields |
| `list` | A request body with a single list. The method takes the list. |
| `internal` | The methods make it or read it, and a caller does not see it. Needs a `reason`. |
| `same` | It shares the model of the schema in `of`. `adds` lists the fields that only this schema has, and `differs`, with a `reason`, those that differ otherwise. |
| `omitted` | A query parameter or a map key that the SDKs do not offer. Needs a `reason`. |

| `as` of a field | Meaning |
| --- | --- |
| `secret` | A credential. It never shows in a text form of the model. |
| `redacted` | It can hold a credential or personal data. A text form of the model shows a mark in place of the value. |
| `shown` | It looks like a credential or personal data, or can hold any content, and can be shown. Needs its `form` and a `reason`. |
| `required` | The reply has to have it, although the spec does not say so. Needs a `reason`. |
| `omitted` | The model does not have the field. Needs a `reason`. |
| `object` | The model gives the value as a map. Needs a `reason`. |
| `enum` | The spec lists the values without a name. `name` names them. |

The check fails for a field without a row if its name looks like a credential or like personal
data, if the spec marks it as a password or as `writeOnly`, or if it can hold any content. A
boolean needs no row. `*.email` stands for the field `email` of every model. A row for one model
comes first.

### Record a behaviour

`behaviour.json` has three parts, one entry on each line:

- `sources`: which service or SDK does it, with its `date` and `how`: `measured` against a running
  service, `reported` by another SDK, or `unmeasured`
- `facts`: a `finding` with its `sources`. `liveCheck` says what is still to be checked against the
  hosted service, and is required when no source is a measurement. `correction` names the
  correction that the fact led to.
- `nulls`: what `null` does to each nullable field of a request

| `null` | Meaning |
| --- | --- |
| `clears` | It removes the value, or turns a default off. Leaving the field out does not. |
| `ignored` | It has the effect of leaving the field out |
| `rejected` | The API answers 422, although the spec allows it |

A model gets a way to send `null` only for `clears`.

## Emitter

Each repository adds one file, `api-specs/emitter.py`, which writes its models in its language. It
has two names:

```python
DIRECTORIES = ("lib/permit/models",)
"""The folders that hold only generated files, from the root of the repository."""


def emit(ir: dict[str, Any]) -> dict[str, str]:
    """Returns the text of each generated file, by its path from the root of the repository."""
```

- `emit` gets the parsed `ir.json`. It reads nothing else and writes nothing.
- A path uses `/`, and lies in one of `DIRECTORIES`. The tool refuses another one. The root of the
  repository is the folder that holds `api-specs/`.
- A text is the whole file, as the formatter of the language leaves it, with a newline at the end.
  It says at the top that it is generated, and by which command.
- The same IR has to give the same files. Every list in the IR has a fixed order, so go through
  them as they are, and do not go through a Python `set`.
- Raise an error for a `kind`, or another value, that the emitter does not know. Do not skip it.
- Check that `ir["format"]` is 1. It gets another number when a change of the IR can break an
  emitter.

If the emitter needs more than one file, put them into a folder next to it, such as
`api-specs/emitter_parts/`. Its unit tests are its own too: put them into another folder than
`tests/`.

The services, the permission checks and the HTTP client are written by hand. A test of the SDK can
read `operations` in `ir.json` to check that each method exists and sends the right request.

`permit_specs.references.render(text, link)` replaces the links in a text. See [Texts](#texts).

## The IR

`ir.json` is one JSON object. Every key that is named here is always there, and is `null` or empty
when it does not apply.

| Key | Contents |
| --- | --- |
| `format` | 1 |
| `counts` | `covered` 216, `covered_api` 190, `covered_pdp` 26, `excluded` 96. The covered ones are the 204 `operations` and the 12 `container_routes`. |
| `specs` | The entries of `sources.json` |
| `services` | `name`, `doc` and `through_container` of each service, sorted by name. `permit` is the client itself. |
| `helpers` | `names`, `doc` and `java` of the methods that have no operation of their own |
| `operations` | One for each method, sorted by `service` and `method` |
| `container_routes` | The routes of the PDP container for facts, sorted by route |
| `models` | Every model that an operation reaches, sorted by name |

### Names

- `service`, `method` and the name of an iterator are in camel case, as in `bulkAssign`. Write them
  in the case of the language: `bulk_assign`.
- Arguments, fields and parameters are in snake case. Models and enums are in Pascal case.
- `name` of a field or a parameter, and `key` of an argument, are the names in the request or the
  reply. Never change them on the wire. `sdk_name` of a field is the name that the caller sees.

### Texts

The keys `doc`, `returns`, `when`, `reason`, `note`, `value_doc`, `container_only`, `refuses` of an
operation, `rule` of a union and each entry of `value_docs` hold plain text. A blank line separates
paragraphs, and backticks mark code. Everything else is ordinary text, so an emitter escapes what its
language would read as markup, such as `<`, `*` or `@`. The texts use the words of JSON: object, list,
true, null.

A link stands in double brackets: `[[users.list]]` for a method or an iterator, `[[UserRead]]` for
a model and `[[UserRead.email]]` for a field, with its name in JSON. The check fails for a link
that leads nowhere.

```python
from permit_specs.references import render

render("See [[users.list]].", lambda owner, member: f"{{{owner}#{member}}}")
```

`link` gets the part before the point, and the part after it or None. A service starts with a small
letter, and a model with a capital one.

### Types

A type is an object with a `kind`:

| `kind` | More keys | Meaning |
| --- | --- | --- |
| `string`, `boolean` | | |
| `integer` | | A whole number. Attributes can have one of 64 bits, so do not read it through a floating-point number. |
| `number` | | A 64-bit floating-point number |
| `date-time` | | A time in RFC 3339, only in replies and filters. A time without a zone is in UTC. |
| `uuid` | | A text that the API makes. Do not refuse another form of it. |
| `any` | | Any JSON value |
| `enum` | `name` | A text from the values of the enum with this name in `models` |
| `model` | `name` | The object with this name in `models` |
| `list` | `items` | A JSON array |
| `map` | `values` | A JSON object with any keys |
| `page` | `items` | A page of a list. See [Pages](#pages). |
| `union` | `name`, `options`, `rule` | One of several forms. `rule` says how to tell them apart, and which one to write. `name` can be null. |

There are three unions: one text or several (written as a list), a list or a page, and
`ProxyConfigSecret`.

### Operations

| Key | Contents |
| --- | --- |
| `id` | The `operationId` of the spec |
| `name` | A short name, different for each operation, to name the call in an error |
| `service`, `method` | The method |
| `stage` | `ga`, `early-access` or `deprecated`. The texts do not say it, so the documentation has to: for example "Early access: the API can change, and this method with it, also in a minor release." |
| `route`, `http_method`, `path` | `route` is the method and the path. A name in braces in `path` is a path parameter. |
| `server` | `api` or `pdp`: where the call goes |
| `container_path` | The path on the PDP container if the facts of the client go through the PDP, or null for a call that always goes to `server`. It has no project and no environment. |
| `container_only` | Null, or the text for a call that only the PDP container serves, and not the cloud PDP. If such a call gets 404 with an empty body, 405 or 501, the message of the error says so too. |
| `path_parameters` | In the order of the path. See below. |
| `arguments` | What the caller gives, in the order of the method. See below. |
| `query` | The query parameters, sorted by name. See below. |
| `omitted` | The parameters that the specs have and the SDKs do not send, with `in`, `name` and the `reason`. For information. |
| `headers` | The headers of this call apart from those of every call: `name`, `argument` (null if the SDK sets it itself) and `doc` |
| `body` | Null, or the body of the request. See below. |
| `reply` | See [Replies](#replies) |
| `paging` | Null, or the pages. See [Pages](#pages). |
| `resend` | See [Resend](#resend) |
| `waits_for_sync` | True if the PDP container can wait until the change arrived. See [Wait for the PDP](#wait-for-the-pdp). |
| `doc`, `returns` | What the method does, and what it returns. `returns` is null if `doc` says it all. |
| `errors` | The errors that need a text: `error` and `when`. `error` is `unauthorized` (401), `forbidden` (403), `not_found` (404), `conflict` (409), `validation` (422), `api` (another status) or `unexpected_response`. Every call can also fail with the others. |
| `refuses` | What the method refuses before it sends anything, apart from what `refuses` of a field or a parameter says |
| `java` | The signatures of the Java SDK, as a reference. A list there takes an options object with the filters and the page. |

A **path parameter** has a `name`, a `doc` and a `source`:

| `source` | Meaning |
| --- | --- |
| `scope` | The client fills it with its project (`proj_id`) or its environment (`env_id`). It is no argument. |
| `argument` | `argument` is the name of the argument |
| `body` | `field` is the name of the field of the body that also goes into the path |

Some methods take `proj_id` or `env_id` as an argument, because they act on another project. So
look at `source`, and not at the name.

Each value is one segment of the path. Encode every UTF-8 byte except letters, digits, `-`, `.`,
`_` and `~`, in a path and in a query. A client does not send these values in a path, and refuses
them:

- a blank one, or one that is not valid Unicode text
- one with `/` or a control character
- `.` or `..`, alone or as a part between backslashes
- on the way through the PDP container also one with `\`, `?`, `#` or an escape such as `%2F`, and
  one that ends with `;`
- a key that leads to the route of another method: `scope` for `apiKeys.get`, and `detailed` for
  `resourceInstances.get`, also through the PDP container. Such a call would succeed or fail with the
  answer of the other method. The other methods with these keys have no such route, and take them.

An **argument** has:

| Key | Meaning |
| --- | --- |
| `name`, `type`, `doc` | |
| `in` | `path`, `body`, `query` or `header` |
| `key` | The name of the parameter or header. For `body`, the field of the body, or null if the argument is the whole body. A point leads into an object: `subject.type`. |
| `required` | False if the caller can leave it out |
| `default` | What the SDK takes when it is left out, or null |
| `secret` | True for a credential |

A **query parameter** has:

| Key | Meaning |
| --- | --- |
| `name`, `type`, `required`, `doc` | `value_doc` is the text of the value, or null. `attr_*` stands for any name that starts with `attr_`, followed by the name of an attribute. Its value is a text, a number or a boolean, and each name can be given once. |
| `source` | `filter`: an option of the list. `paging`: `page` or `per_page`. `argument`: an argument has the same `key`. |
| `repeated` | True if it takes several values, sent as `name=a&name=b`. `type` is then the type of one value. An empty list is refused, see [Rules](#rules-that-are-not-in-irjson). |
| `default` | What the server takes without it |
| `send` | `always`; `if_set`: if the caller gave it; `if_true`: only the value true; `if_not_zero`: only another value than 0 |
| `constraints` | See [Constraints](#constraints) |
| `refuses` | See `refuses` of a field. A filter also refuses null, which is not listed here. |

The parameter `wait` takes 0 to 60 seconds, written as a decimal number without zeros at the end.
Its time is added to the timeout of the call.

A **body** has:

| Key | Meaning |
| --- | --- |
| `form` | `one`: the object of `type`. `list`: a list as the whole body. `wrapped_list`: an object with a single list in `field`, for which the caller gives the list. |
| `field` | The name of the list of a `wrapped_list` |
| `type` | The type of the body, or of the list |
| `constraints` | Those of the list |
| `required` | What the spec says. `required` of the argument says what an SDK asks for. |
| `secrets` | Where the body has a credential: the field in `in`, and what of it is one in `doc`. An error or a log must not show any of it. |

If the arguments with `in: body` have keys, they fill the fields of `type`, which is then an
internal model.

### Replies

| Key | Meaning |
| --- | --- |
| `form` | `none`: the method returns nothing. `one`: one object. `list`: a plain list. `page`: a page. |
| `type` | The type of the body, or null |
| `shapes` | What the body can be: `no_body`, `empty_object`, `object`, `list`, `page` |
| `statuses` | The successful statuses that the spec names. For information: every status from 200 to 299 is a success. |
| `field` | The only field of the body that the method reads, or null for all. Do not read the others, also not as a fallback. |
| `result` | The type that the method returns, or null. For an internal model, `note` says what the method returns in its place. |
| `note` | What else to know to read it, or null |

- Every status from 200 to 299 is a success, whatever `statuses` says. A redirect is an unexpected
  response, and the client does not follow it.
- A method with the form `none` ignores the body.
- If `shapes` has `list` and `page`, read both forms.
- For the other forms, a body that is empty, is no JSON, has another type or has not every required
  field is an unexpected response.
- For a permission check, only the JSON values true and false are a decision. Everything else is an
  error, and never a decision.

### Pages

A page has the items, the number of the page, and the total count and the number of pages if the
reply has them. The body is `{"data": [...], "total_count": 1, "page_count": 1}`, or a plain list.

`paging` has:

| Key | Meaning |
| --- | --- |
| `default_size` | How many items the API gives without `per_page` |
| `max_size` | The largest `per_page` |
| `iterator` | Null, or the method that reads all pages: `name`, and a `doc` that is null if there is nothing special to say |

The rules of an iterator:

- It takes the same filters as the list. It starts at the page of the caller, or at 1.
- It asks for `max_size` items on each page, or for the size of the caller if that is smaller.
- It reads on to the first empty page. A page that has fewer items than it asked for is not the
  end, and neither count says where the end is.
- It skips a page with the same items as the one before it, because new items can move a page back.
  If the next page has the same items too, the server ignores `page`, and the iterator stops.
- Each page is a call with its own timeout.

The searches of `authZen` have no `paging`: they follow a token in the body, as their `note` says.

### Resend

`resend` has a `rule` and its `exceptions`. The client sends a request again only for these
failures:

| `rule` | Again after |
| --- | --- |
| `if_failed` | 429, 500, 502, 503, 504, and a lost connection |
| `if_refused` | 429. The server did nothing then. |
| `if_failed_or_conflict` | As `if_failed`, and 409 |
| `never` | Nothing |

An exception has a `field`, a `value` and a `rule`: if the field of the body has this value, the
other rule applies.

The waits between the requests of one call:

- The first wait is at most 200 ms, and each later one at most twice as long, up to 5 seconds. The
  client takes a random time from 0 to that limit. By default it sends a request again 3 times.
- `Retry-After` in a reply, in seconds or as a date, replaces this wait. If it is over a minute, the
  client does not send the request again.
- If the wait would not end before the timeout of the call, the call ends at once with the failure
  that it has.

After a failure that does not say whether the server did the work (a connection that was lost after it
was made, or a 5xx), an earlier attempt can be the reason for the next answer:

- `if_failed` then also sends the request again after 409.
- A `DELETE` without a body that then gets 404 has done its work, and succeeds. This needs the
  API's own 404: the error code is `NOT_FOUND`, or there is no code and the message starts with the
  words `No such user found under tenant`. Any other 404 can come from a gateway, and is an error.

### Wait for the PDP

If the facts of a client go through the PDP container, a call with `waits_for_sync` can wait until
the PDP has the change. It then sends:

- `X-Wait-Timeout`: the longest wait in seconds, as a decimal number without zeros at the end
- `X-Timeout-Policy`: `ignore` or `fail`, if the caller chose one

The time is added to the timeout of the call. The API and the cloud PDP do not know these headers.

`container_routes` has the 12 routes of the container for facts that the specs name. Each has `id`,
`stage`, `route`, `http_method`, `path`, the `operation` that uses it (`users.create`, or null for
the route that passes on all others) and a `doc`. Use `container_path` of an operation, which is
there for every call that can go through the container.

### Models

| Key | Contents |
| --- | --- |
| `name` | The name of the model |
| `kind` | `object` or `enum` |
| `spec`, `schema` | Where it comes from. An enum without a schema of its own has the name of its field, such as `MappingRule.url_type`. |
| `stage` | `early-access` if only early-access operations use it |
| `internal` | True if only the methods make it or read it. It is not for callers. Where a field of another model has it, the `doc` of the field says what a caller gives. |
| `direction` | `request`: an SDK only writes it. `reply`: it only reads it. `both`. |
| `sent_by`, `returned_by` | The operations that send or return it themselves, as `users.create`. A method that returns nothing, or another model of the same route, is not there. |
| `part_of` | The models that have it in a field |
| `doc` | |
| `values` | Only of an enum: the values that this version knows |
| `value_docs` | Only of an enum: an object with the text of each value of `values`. The text is empty if the value has no description. |
| `required_arguments` | Only of an object: the required fields of a request, in the order in which a caller gives them |
| `fields` | Only of an object: sorted by `name` |

An enum is open. If a reply has another value, keep its text, and send it back unchanged. It is no
error.

An emitter writes the text of a value where the language documents a constant or a case. Go through
`values`, which has the order, and leave the comment out if the text is empty:

```python
for value in model["values"]:
    text = model["value_docs"][value]
```

A **field** has:

| Key | Contents |
| --- | --- |
| `name`, `sdk_name` | The name in JSON, and the name in an SDK |
| `doc` | The text, which can be empty |
| `type` | See [Types](#types) |
| `required` | In a request, the caller has to give it. In a reply, it has to be there. |
| `nullable` | The spec allows null |
| `default` | The default of the spec, or null if it has none. In a reply, it is what a missing value means, and it is null where a missing value can say something of its own: for a `nullable` field and for a model. In a request, it is only for the documentation: an update can keep the old value of a field that is left out. |
| `clears` | Only in a request: null removes the value on the server |
| `secret` | A credential |
| `redacted` | It can hold a credential or personal data |
| `only_some_calls` | Only some of the calls that return the model return this field. `doc` names them. |
| `constraints` | See [Constraints](#constraints) |
| `refuses` | Only in a request: what the SDK refuses before it sends the value. `blank`: a text that is empty or has only spaces, also as an entry of a list. `colon`: a text with a colon. `empty`: an empty list. |

How to write a model of a request:

- A field has three states if `clears` is true: left out, a value, and null. Otherwise it has two,
  and the SDK offers no way to send null, also if `nullable` is true.
- Do not send a field that the caller did not set, and do not send its `default` for it. There are three
  exceptions, because the API needs a value:
  - A field with `required` and `nullable`, but not `clears`, is sent as null if the caller did not set it.
    It is not in `required_arguments` of the model. These are `first_name`, `key`, `last_name` and
    `resource_instance_id` of `UserInviteCreate`, and `attributes` of `UserInviteApprove`.
    A caller who gives null for `resource_instance_id` of `UserInviteCreate` is refused: a lookup that
    found nothing would otherwise give the role in the whole tenant. For a role without an object, the
    caller leaves the field out, or uses the value of the SDK that means "not set". For the others,
    null can mean "not set" if the documentation of the SDK says so.
  - A field with `required`, `nullable` and `clears` has no value that is safe to assume, because null
    says that there is to be no value, and removes a stored one. The SDK refuses a model for which the
    caller gave neither a value nor null. These are `first_name`, `key`, `last_name` and
    `resource_instance_id` of `UserInviteUpdate`, and `secret` of `ProxyConfigCreate`.
  - `no_direct_roles_on_object` of `RoleDerivationSettings` is the only field of its model, and Java sends
    false for it.
- In a body for the PDP, leave out an empty `attributes`, `context` or `properties`.

How to read a model of a reply:

- A required field that is missing is an unexpected response. So is null, unless `nullable` is
  true.
- An optional field can be missing or null, whatever `nullable` says. Both give the `default`, or
  null if there is none.
- Skip a field that the model does not have.

A text form of a model, such as the one for a debugger, never shows a `secret` or a `redacted`
value. It can say that there is one.

### Rules that are not in `ir.json`

They are the same for every call, and there are [wire cases](conformance/README.md) for them.

**Numbers.** In a value of the type `any` that the API stores, a whole number can be from -2^63 to
2^64 - 1. The SDK refuses a larger one, which has to be sent as a text. In `attributes`, `context` and
`properties` of a call to the PDP, and in the filter `attr_*`, a number can have any size. NaN and the
infinities are refused everywhere, because JSON does not have them.

**Empty filters.** The SDK refuses null, an empty list and a blank text as the value of a filter, and sends
nothing. Such a value often comes from a lookup that found nothing, and without the filter the call would
return everything. A blank text is one that is empty or has only spaces, also as an entry of a list.

- This holds for each query parameter with the `source` `filter`, for `tenants`, `resources` and
  `resource_types` of `permit.getUserPermissions`, and for the tenant of `users.getAssignedRoles`.
- A filter counts as not given only if the caller did not name it. An object that holds all filters, and the
  size of a page, can be null, which is the same as not given.
- An empty text is a value of its own in two places, and is sent there: `role` of `users.list` and of
  `tenants.listTenantUsers`, which then list the users without a role, and the value of `attr_*`, because
  an attribute can be an empty text. So `refuses` of these does not have `blank`.
- Some languages cannot tell an empty value from one that was not given, such as C++ with an empty
  `std::optional`. It means "no filter" there, and the documentation of the SDK says so. An empty list is
  refused there too.

**Blank keys.** The SDK refuses a blank tenant and a blank resource instance in the body that assigns a role,
removes one, or invites a user. The keys come from the caller, so a blank one is a mistake, and the call
could act on more than the caller meant. `refuses` of these fields has `blank`.

**Condition sets.** The SDK refuses to create a user set with a `resource_id`: with the type `userset`, and
without a `type`, because the API then makes a user set. A user set has no resource, so a caller who names
one wants a resource set. If a user set that was read has a `resource_id`, a copy of it leaves the field out.

**Proxy credentials.** The SDK refuses to send a secret of a proxy config that has no credential in it:

- a blank token
- a blank user name with a blank password. One of the two can be blank, because some services take a key
  as the user name or as the password alone.
- no headers, or a header with a blank value

To remove a stored credential, the caller gives null for `secret` and for `auth_mechanism`. A reply can have a
secret without a credential, and the SDK reads it.

**The filter `attr_*`.** The API compares texts, so the SDK writes the value as the API writes it:

- A text stays as it is. A boolean is `true` or `false`, and a whole number has all its digits.
- A decimal is rounded to a 64-bit floating-point number, and has the fewest digits that give this
  number again. It never has an exponent. If it is whole and below 1e16, it ends with `.0`, as in
  `10.0`. From 1e16 on it does not.
- A blank name, null, a list and an object are refused.

**Pages and times.** `page` and `per_page` below 1 are refused. For the times of `auditLogs.list`, the
SDK moves the start back to the start of its second, and the end on to the end of it. It sends 1 in place
of 0, which the API takes as not set. The API filters by time only if it gets both times. So if the caller
gives one of them, the SDK sends the other too: 1 as the start, or 253402300799, the last second of the
year 9999, as the end.

**Timeouts.** A client has one timeout for calls to the API, and one for calls to the PDP. A call for facts
through the PDP container has the timeout of the calls to the API.

**Scope.** If the scope of the client has no project or no environment, a call that needs one is refused.
The scope of an API key is known only after the lookup, so this call can have sent the lookup.

**Permission checks.** The context of the client and the context of the call are merged. The call wins,
and two objects under one name are merged in the same way. A resource without a tenant gets the default
tenant of the client, which is `default`. For `authZen` the SDK adds no tenant.

**Errors.** The SDK reads these fields of an error reply, if the body is a JSON object:

- `error_code` and `additional_info`
- the ID of the request: `id`, or the header `X-Request-ID` of the reply if there is no `id`
- the message: `message`. Without it, `detail` if that is a text, or the text `error` in the object
  `detail`. The fields that the server refused follow it. Without all of these, it is `title`.
- the fields that the server refused: the entries of `detail`, or of `errors`, `error` or `reports` in the
  object `detail` or `additional_info`. The entries are a list, or an object with the names `error-0`,
  `error-1` and so on. An entry has its place in `loc`, `location` or `reference`, and its text in `msg` or
  `message`.

It never shows `input` of an entry or `token` of `detail`, because these repeat what the caller sent. A field
of another type counts as missing, and so does the whole body if it is no JSON object.

The message of the API can have an email address or another value of a user if `userInvites.approve` fails
with status 400. So the SDK does not repeat the texts of this reply in the message, the text form and the
trace of the error, nor in a log. The message has the operation, the status, `error_code` and the ID of the
request, and can say what to check: the status of the invite and the email. The error still gives the text
of the reply in the field where it is for other errors. If a text form of the error shows that field, the
field hides its value as a `redacted` field of a model does.

The SDK reads at most 1 MiB of the body of an error reply. If the body is longer, the call fails with the
error of its status all the same, and the fields count as missing.

**Proxies.** If a proxy answers 407, because it wants another user name or password, the call fails at once
with a connection error. It is never sent again, whatever `resend` says.

### Constraints

`constraints` can have `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum`, `minLength`,
`maxLength`, `minItems`, `maxItems`, `pattern` and `format`, with the meaning of JSON Schema.
`items` has the constraints of the entries of a list or of the values of a map, and `keys` those of
the keys of a map.

They are for the documentation. The server checks them, and it can loosen them at any time, so an
SDK does not check them.
