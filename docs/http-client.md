# The HTTP client

The SDK sends requests with the PHP extension `curl`, so it adds no HTTP library to an application.
`CurlTransport` is the only class that uses it. A call blocks until it has the reply, or until its
time is over.

## The time limit

One limit is for the whole call: the lookup of the project and environment, every attempt, the waits
between them, and reading the reply. A server that stops in the middle of a reply does not hold the
call longer.

| Limit | Is for |
| --- | --- |
| `apiTimeout` of `ClientOptions` | Calls to the Permit API, and calls for facts that go through the PDP |
| `pdpTimeout` of `ClientOptions` | Permission checks, and the other questions to the PDP |
| `timeout` of `ClientOptions` | Both, where the option above is not set. The default is 30 seconds. |
| `$permit->withTimeout($seconds)` | All calls of the client that it returns |

- A call that waits for the PDP or for the API adds this wait to its limit: `waitForSync`, and the
  methods with an argument `$wait`.
- Each page that a loop over `all()` reads is a call of its own. A search of `authZen()` is one call
  with all of its pages.
- When the time is over, the call throws a `TimeoutException`, and is not sent again. The server can
  still have carried out the request.

If libcurl looks up names without threads of its own, the limit can't end a slow lookup. This prints
`bool(true)` if your PHP does not have that problem:

```sh
php -r 'var_dump((curl_version()["features"] & CURL_VERSION_ASYNCHDNS) !== 0);'
```

## What is sent again

The client sends a request again if a failure can pass and the request can't do its work twice.

| Failure | Group A | Group B | `users()->sync` |
| --- | --- | --- | --- |
| Status 429 | Again | Again | Again |
| Status 500, 502, 503 or 504 | Again | | Again |
| No connection, or the connection is lost | Again | | Again |
| Status 409 | Again, if an earlier attempt can have changed something | | Again |
| The time is over | | | |
| A proxy answers 407, because it needs another password | | | |
| Any other status | | | |

- **Group A** is safe to repeat: every GET, PUT and DELETE that is not in group B, all questions to
  the PDP, assigning a role to a user or a group, creating relationship tuples, and refreshing the
  data of PDPs.
- **Group B** is repeated only if the server refused it: every other POST and PATCH, such as a
  `create` or an `update`, `groups()->joinGroup`, approving, denying or cancelling an access request
  or an operation approval, and assigning the role `__role_tenant_association`.
- `apiKeys()->rotateSecret` is sent once, whatever happens.

The option `retry` sets how often and how long:

```php
use Permit\ClientOptions;
use Permit\Permit;
use Permit\RetryPolicy;

$patient = new Permit(options: new ClientOptions(retry: new RetryPolicy(5, maxWait: 10.0)));
$once = new Permit(options: new ClientOptions(retry: RetryPolicy::none()));
```

- **How often:** up to 3 times after the first attempt, and at most 10.
- **How long:** if the server says it in the header `Retry-After`, the client waits that long. It
  does not send the request again if that is more than 60 seconds. Without the header, it waits a
  random time of up to 0.2 seconds before the second attempt, 0.4 before the third, and so on, and
  never more than `maxWait`.
- **At the end:** if the wait does not fit into the time limit, the call ends at once, with the last
  failure.

A DELETE of one object can find that the object is gone because an earlier attempt of the same call
deleted it. The call then succeeds. The client can't tell this from a wrong key, so check the key if
you need to be sure. A removal with a body, such as `users()->unassignRole`, throws a
`NotFoundException` in this case.

## Connections

- The Permit API and the PDP have separate connections. They stay open for the next calls of the
  client, and use HTTP/1.1.
- **Reads and permission checks reuse a connection. Every request that changes something opens a new
  one.** When an open connection closes at the wrong moment, libcurl sends the request again by
  itself, also a POST. On a new connection it does not. The cost is one TLS handshake for each such
  request, so use the methods that start with `bulk` for many objects.
- libcurl 8.22 and 8.23 do not look whether the server has closed a connection that was used less
  than a second ago, so with them the client opens a new one for such a read or check too.
- From PHP 8.4 on, the client also stops libcurl from repeating a read. On PHP 8.3, a read or a
  check can reach the server once more than the rules above say. It changes nothing there.
- After `pcntl_fork()`, the child process opens connections of its own. **When the child ends, PHP
  also ends the `https:` connections that it has from its parent**, and the parent can lose a read or
  a check that is on its way. The client sends it again if `retry` allows that. To keep the processes
  apart, create the client after the fork, or call `close()` before it and create a new one in each
  process.

You don't have to close a client. PHP closes the connections when no object uses them any more: the
client, a service such as `$permit->users()`, or a list from `all()`. To end them earlier, call
`close()`. `withScope` and `withTimeout` return a view, which is a client on the connections of the
first one:

| Closed | Its own calls | Calls of its views | Connections |
| --- | --- | --- | --- |
| The client from `new Permit()` | End | End | Closed |
| A view | End | Go on | Stay open |

A call on a closed client throws a `\LogicException`.

The handler of a signal can close a client while one of its calls runs. The call then reads the
reply that it waits for, and sends nothing more. If it needs another request, because it has to
repeat one or to read the next page, it throws a `ConnectionException`: "the client was closed
during the call".

## Proxies

For an `https:` URL, libcurl uses the proxy that the environment of the PHP process names:

```sh
export https_proxy=http://proxy.example.com:8080
export no_proxy=pdp.internal.example.com
```

PHP-FPM clears the environment by default, so set the variables in the pool, as in
`env[https_proxy] = http://proxy.example.com:8080`. The proxy opens a tunnel, and sees the name of
the server but neither the API key nor a request. If it refuses, the call throws a
`ConnectionException`, such as "the proxy answered 407 to CONNECT". If libcurl cannot use the
setting, the message names the variables and does not quote them. In a user or a password, write a
character such as `#`, `/` or `@` as `%23`, `%2F` or `%40`.

**An `http:` URL never uses a proxy**, because the proxy would see the API key and every request.
Neither do `localhost`, the addresses `127.x.x.x` and `[::1]`. There is no setting in the client for
a proxy.

## Certificates

The client always checks the certificate of the server, and there is no setting to turn that off. If
your own certificate authority signed the certificate of the PDP, give the client a PEM file:

```php
use Permit\ClientOptions;
use Permit\Permit;

$permit = new Permit(options: new ClientOptions(caFile: __DIR__ . '/certificates.pem'));
```

The file takes the place of the certificates of the system, for the Permit API too. So it needs your
own certificate authority and the public ones. On Debian and Ubuntu, this makes such a file:

```sh
cat /etc/ssl/certs/ca-certificates.crt company-ca.pem > certificates.pem
```

## Keys in a URL

The client encodes each key as one part of the path, so a key can have spaces, `|`, `@` or letters
of any language. Some keys throw an `\InvalidArgumentException`, and nothing is sent, because a
server or a proxy could take them for another path:

- a blank key, `.` and `..`, a key with a slash, and one with a control character
- for the PDP, for the project and for the environment also a key with a backslash, `?`, `#`, a `%`
  before two hex digits, or a semicolon at the end
- `scope` in `apiKeys()->get()`, and `detailed` without its resource in `resourceInstances()->get()`

For such an object, use its ID, which almost every method takes in place of the key. Permission
checks send keys in the body, so they have none of these limits.

## Requests and replies

| Header | Value |
| --- | --- |
| `Authorization` | `Bearer` and the API key, or the token of the user in some calls of `elements()` |
| `User-Agent` | The versions of the SDK and of PHP, such as `permit-php/1.0.0 (PHP 8.5.8)` |
| `X-Permit-SDK-Version`, `X-Permit-SDK-Language` | `php:1.0.0` and `php` |

- **Redirects** are refused, so the API key never reaches another host. The call throws an
  `UnexpectedResponseException`.
- **Size.** A successful reply can have up to 64 MiB, and a longer one throws an
  `UnexpectedResponseException`. PHP needs several times the size of a reply to read it, so a reply
  near the limit needs a `memory_limit` above the usual 128 MB. Read long lists in pages. If an
  error reply has more than 1 MiB, the exception has its status and no details.
- **JSON.** A reply that is not valid JSON, or that has a name twice in one object, throws an
  `UnexpectedResponseException`. Fields that this version does not know are ignored.
