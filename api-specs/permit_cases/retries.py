"""Which calls are sent again, after what, and what the last reply means."""

from typing import Any

from permit_cases.calls import FACTS, REQUIRED, SCOPE, Calls, error_reply, vary
from permit_specs.jsontext import Json

_AGAIN = {"attempts": 4, "backoff_ms": 1}
# The body stops until long after a timeout of 300 ms.
STALLED: Json = {"reply": {"stall_ms": 5000}, "fail": {"kind": "timeout"}}
# The server closes the connection before the timeout that counts, and after one of 300 ms.
ENDS_LATER: Json = {"reply": {"stall_ms": 1000}, "fail": {"kind": "connection"}}
_GONE = error_reply(404)["reply"]
_REFUSED = {429: "rate_limited", 503: "server", 409: "conflict"}


def cases(maker: Calls) -> list[Json]:
    """Returns the cases of the file retries.json."""
    found = [case for name in maker.operations for case in _rule(maker, name)]
    return [
        *found,
        *_exceptions(maker),
        *_statuses(maker),
        *_unclear(maker),
        *_retry_after(maker),
        *_deletes(maker),
        *_deadline(maker),
    ]


def _rule(maker: Calls, name: str) -> list[Json]:
    """Plays the rule of an operation: a 503, whose result is unclear, and a clear refusal, 429."""
    rule = maker.operations[name]["resend"]["rule"]
    case = maker.case(name, REQUIRED)
    after_503 = rule in ("if_failed", "if_failed_or_conflict")
    return [
        _after(case, "after-503", 503, again=after_503),
        _after(case, "after-429", 429, again=rule != "never"),
    ]


def _after(case: Json, what: str, status: int, *, again: bool) -> Json:
    refusal = {"status": status, "body": {}}
    if again:
        return _played(case, what, [refusal, case["reply"]], ok=case["ok"])
    return _played(case, what, [refusal], fail={"kind": _REFUSED[status], "status": status})


def _played(case: Json, what: str, replies: list[Any], **changes: Any) -> Json:
    """Returns a case that gets some replies, each for the same request."""
    client = {**case.get("client", {}), "retry": _AGAIN}
    requests = [case["request"]] * len(replies)
    return vary(case, what, client=client, request=requests, reply=replies, **changes)


def _exceptions(maker: Calls) -> list[Json]:
    """A resend can hit another role assignment for the role that only links a user to a tenant."""
    found = []
    for name in ("roleAssignments.assign", "users.assignRole"):
        case = maker.case(name, REQUIRED)
        role = {"role": "__role_tenant_association"}
        args = {**case["args"], "body": {**case["args"]["body"], **role}}
        request = {**case["request"], "body": {**case["request"]["body"], **role}}
        changed = {**case, "args": args, "request": request}
        found.append(_after(changed, "tenant-association-after-503", 503, again=False))
        found.append(_after(changed, "tenant-association-after-429", 429, again=True))
    sync = maker.case("users.sync", REQUIRED)
    conflict = {"status": 409, "body": {}}
    found.append(_played(sync, "after-409", [conflict, sync["reply"]], ok=sync["ok"]))
    return found


def _statuses(maker: Calls) -> list[Json]:
    get, create = maker.case("users.get", REQUIRED), maker.case("users.create", REQUIRED)
    good = get["reply"]
    found = [
        _after(get, f"after-{status}-of-a-gateway", status, again=True)
        for status in (500, 502, 504)
    ]
    once = {400: "api", 408: "api", 501: "server", 505: "server"}
    found += [
        _played(
            get,
            f"only-once-{status}",
            [{"status": status, "body": {}}],
            fail={"kind": kind, "status": status},
        )
        for status, kind in once.items()
    ]
    server = {"kind": "server", "status": 503}
    failed = {"status": 503, "body": {}}
    lost = {"kind": "connection"}
    found += [
        _played(get, "all-attempts-fail", [failed] * 4, fail=server),
        _played(get, "after-a-lost-connection", ["drop", good], ok=get["ok"]),
        _played(get, "after-a-cut-body", ["cut", good], ok=get["ok"]),
        _played(get, "all-connections-lost", ["drop"] * 4, fail=lost),
        _played(create, "never-after-a-lost-connection", ["drop"], fail=lost),
        _played(create, "never-after-a-cut-body", ["cut"], fail=lost),
        vary(
            get,
            "default-is-four-attempts",
            request=[get["request"]] * 4,
            reply=[failed] * 4,
            fail=server,
        ),
        vary(get, "no-retry", client={"scope": SCOPE, "retry": False}, reply=failed, fail=server),
    ]
    return found


def _unclear(maker: Calls) -> list[Json]:
    """After an unclear result, a conflict can come from the request before it."""
    replace = maker.case("resources.replace", REQUIRED)
    failed, limited, conflict = ({"status": status, "body": {}} for status in (503, 429, 409))
    refused = {"kind": "conflict", "status": 409}
    found = [_played(replace, "conflicts-after-503", [failed, *[conflict] * 3], fail=refused)]
    for name in ("users.assignRole", "roleAssignments.assign"):
        assign = maker.case(name, REQUIRED)
        good = assign["reply"]
        found += [
            _played(assign, "conflict-after-503", [failed, conflict, good], ok=assign["ok"]),
            _played(assign, "conflict-after-429", [limited, conflict], fail=refused),
            _played(assign, "conflict-first", [conflict], fail=refused),
        ]
    return found


def _retry_after(maker: Calls) -> list[Json]:
    get = maker.case("users.get", REQUIRED)
    slow = {**get, "client": {**get["client"], "timeout_ms": 10_000}}
    limited = {"kind": "rate_limited", "status": 429}

    def refusal(value: str) -> Json:
        return {"status": 429, "headers": {"Retry-After": value}, "body": {}}

    found = [
        _played(get, f"retry-after-{name}", [refusal(value), get["reply"]], ok=get["ok"])
        for name, value in {
            "zero": "0",
            "one-second": "1",
            "time-in-the-past": "Thu, 01 Jan 2026 00:00:00 GMT",
            "no-number": "soon",
            "too-large-for-a-number": "9" * 20,
        }.items()
    ]
    found.append(_played(get, "retry-after-more-than-a-minute", [refusal("61")], fail=limited))
    found.append(_played(slow, "retry-after-past-the-deadline", [refusal("19")], fail=limited))
    return found


def _deletes(maker: Calls) -> list[Json]:
    """A 404 after an unclear result means that the delete worked, if the path names the object."""
    found = []
    gone = {"kind": "not_found", "status": 404}
    failed, limited = ({"status": status, "body": {}} for status in (503, 429))
    for name, op in maker.operations.items():
        if op["http_method"] == "DELETE":
            case = maker.case(name, REQUIRED)
            result = {"fail": gone} if op["body"] else {"ok": None}
            found.append(_played(case, "gone-after-503", [failed, _GONE], **result))
    case = maker.case("users.delete", REQUIRED)
    found += [
        _played(case, f"gone-after-{name}", [first, _GONE], ok=None)
        for name, first in {
            "500": {"status": 500, "body": {}},
            "a-lost-connection": "drop",
            "a-cut-body": "cut",
        }.items()
    ]
    member = {"detail": "No such user found under tenant 'acme', user: 'ann'"}
    remove = maker.case("tenants.removeUser", REQUIRED)
    not_member = {"status": 404, "body": member}
    found += [
        _played(remove, "no-member-after-503", [failed, not_member], ok=None),
        _played(case, "gone-after-503-and-429", [failed, limited, _GONE], ok=None),
        _played(case, "gone-after-two-429", [limited, limited, _GONE], fail=gone),
        _played(case, "gone-first", [_GONE], fail=gone),
    ]
    other = {
        "empty": "",
        "html": "<html></html>",
        "no-fields": "{}",
        "of-a-gateway": '{"message":"no Route matched with those values"}',
        "only-a-message": '{"message":"Not Found"}',
        "of-the-route": '{"error_code":"ROUTE_NOT_FOUND","message":"No such route"}',
        "of-the-framework": '{"detail":"Not Found"}',
    }
    found += [
        _played(
            case, f"after-503-other-404-{name}", [failed, {"status": 404, "text": text}], fail=gone
        )
        for name, text in other.items()
    ]
    return found


def _deadline(maker: Calls) -> list[Json]:
    get = maker.case("users.get", REQUIRED)
    create = maker.case("users.create", REQUIRED)
    through = maker.container_case("users.get", REQUIRED)
    late = {"timeout_ms": 300}
    return [
        vary(case, "stalled-body", client={"scope": SCOPE, **late}, **STALLED)
        for case in (get, create)
    ] + [
        vary(get, "shorter-timeout-for-one-call", derive=late, **STALLED),
        vary(get, "timeout-of-the-api", client={"scope": SCOPE, "api_timeout_ms": 300}, **STALLED),
        vary(
            get,
            "no-timeout-of-the-pdp",
            client={"scope": SCOPE, "pdp_timeout_ms": 300, "retry": False},
            **ENDS_LATER,
        ),
        vary(through, "pdp-timeout-of-the-api", client={**FACTS, "api_timeout_ms": 300}, **STALLED),
        vary(
            through,
            "pdp-no-timeout-of-the-pdp",
            client={**FACTS, "pdp_timeout_ms": 300, "retry": False},
            **ENDS_LATER,
        ),
    ]
