# Changelog

Every version is on [Packagist][packagist] and has a tag with the same number. The text of a version
is also the text of its [GitHub release][releases].

## 1.0.0

The first release of `permitio/permit-php` on Packagist. Its public API is new. The [migration
guide](https://github.com/permitio/permit-php/blob/main/MIGRATION.md) describes the way from the
code that was in this repository before, and from your own HTTP calls.

- The SDK needs PHP 8.3 or later in a 64-bit build, with the extensions `curl` and `json`. It adds
  no other package to an application.
- `Permit\Permit` is the client. It reads the API key and the addresses from `PERMIT_API_KEY`,
  `PERMIT_PDP_URL` and `PERMIT_API_URL` if you do not pass them. A client does not change:
  `withScope` and `withTimeout` return other clients on the same connections.
- The client has the decisions: `check`, `bulkCheck`, `filterObjects`, `checkInAllTenants`,
  `checkUrl`, `getUserTenants`, `getUserPermissions` and `getAuthorizedUsers`.
  `getLocalRoleAssignments` and `getAllLocalRoleAssignments` list the role assignments that the PDP
  holds. `authZen()` has the evaluations, searches and metadata of AuthZEN. See
  [Decisions](https://github.com/permitio/permit-php/blob/main/docs/decisions.md).
- 27 more services manage users, tenants, roles, resources, relationships, condition sets, projects,
  environments and the other parts of the Permit API. Each one has an
  [example](https://github.com/permitio/permit-php/tree/main/examples).
- A list comes as one `Page`, and `all()` reads the pages as a loop needs them. Models have typed,
  readonly properties. An update tells null from a value that you leave out.
- Every call that fails throws a `PermitException`, also when a reply is not what the SDK expects.
  Common statuses have a class of their own, such as `NotFoundException`. A blank filter, a blank
  tenant of a role, and a blank key in a check or in the URL of a call throw an
  `\InvalidArgumentException`, and the SDK sends nothing.
- Each call has one time limit for all its attempts, 30 seconds by default. The SDK sends a request
  again only where this cannot do the same thing twice. See [the HTTP
  client](https://github.com/permitio/permit-php/blob/main/docs/http-client.md).
- `factsViaPdp` sends users, tenants, role assignments and other facts through the PDP container,
  and `waitForSync` asks it to wait until a change reaches it.
- `var_dump`, `print_r`, exceptions and log events show no API key. `var_dump` and `print_r` of a
  model hide the personal data of a user, and `json_encode` shows it. The message of an exception
  quotes the reply, so it can repeat a value that your application sent.
- Each release has a tag and a GitHub release that nobody can change. [Verify a
  release](https://github.com/permitio/permit-php/blob/main/SECURITY.md#verify-a-release) says how
  to check it.

## Before 1.0.0

Before the first release, applications installed the branch `dev-main` from this repository. Its
code is in the branch [`legacy`][legacy], which gets no changes. The file `composer.lock` of an
application has the commit that it uses.

[legacy]: https://github.com/permitio/permit-php/tree/legacy
[packagist]: https://packagist.org/packages/permitio/permit-php
[releases]: https://github.com/permitio/permit-php/releases
