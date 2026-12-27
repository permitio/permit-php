"""Facts that go through the PDP container: paths, headers of the wait, and refused calls."""

from permit_cases import calls
from permit_cases.calls import ALL, FACTS, KEYS, REFUSED, REQUIRED, SCOPE, Calls, error_reply, vary
from permit_specs.jsontext import Json

_WAIT = {"ms": 1500, "policy": "fail"}
_WAIT_HEADERS = {"X-Wait-Timeout": "1.5", "X-Timeout-Policy": "fail"}
_SECONDS = {0: "0", 500: "0.5", 1000: "1", 1500: "1.5", 100_000: "100"}
_REFUSED_KEYS = {
    "question-mark": "a?b",
    "number-sign": "a#b",
    "backslash": "a\\b",
    "escaped-slash": "a%2Fb",
    "escaped-dots": "%2e%2e",
    "semicolon-at-the-end": "a;",
    "newline": "a\nb",
    "null-character": "a\u0000b",
    "control-character": "a\u0085b",
    "slash": "a/b",
    "dots": "..",
    "empty": "",
}


def cases(maker: Calls) -> list[Json]:
    """Returns the cases of the file facts.json."""
    found = []
    for name, op in maker.operations.items():
        if op["container_path"]:
            found += _operation(maker, name)
        elif op["path"].startswith("/v2/facts/"):
            case = maker.case(name, REQUIRED)
            client = {**case["client"], **FACTS}
            found.append(vary(case, "not-through-the-pdp", client=client))
    return [*found, *_waits(maker), *_scopes(maker), *_keys(maker), *_errors(maker)]


def _operation(maker: Calls, name: str) -> list[Json]:
    op = maker.operations[name]
    required = maker.container_case(name, REQUIRED)
    found = calls.distinct(maker.container_case(name, shape) for shape in (ALL, REQUIRED, KEYS))
    found.append(vary(required, "pdp-error", **error_reply(404, operation=op["name"])))
    found += maker.refusals(name, through_pdp=True)
    waiting = {"client": {**FACTS, "wait_for_sync": _WAIT}}
    if op["waits_for_sync"]:
        request = {**required["request"], "headers": _WAIT_HEADERS}
        found.append(vary(required, "pdp-waits", **waiting, request=request))
        found.append(
            vary(required, "pdp-waits-once", derive={"wait_for_sync": _WAIT}, request=request)
        )
    else:
        found.append(vary(required, "pdp-never-waits", **waiting))
        derive = {"wait_for_sync": _WAIT}
        found.append(vary(required, "pdp-refuses-to-wait", derive=derive, **REFUSED))
    return found


def _waits(maker: Calls) -> list[Json]:
    create = maker.container_case("users.create", REQUIRED)
    found = []
    for wait, seconds in _SECONDS.items():
        request = {**create["request"], "headers": {"X-Wait-Timeout": seconds}}
        client = {**FACTS, "wait_for_sync": {"ms": wait}}
        found.append(vary(create, f"pdp-waits-{wait}-ms", client=client, request=request))
    ignore = {"X-Wait-Timeout": "10", "X-Timeout-Policy": "ignore"}
    longer = {"X-Wait-Timeout": "10", "X-Timeout-Policy": "fail"}
    client = {**FACTS, "wait_for_sync": _WAIT}
    table = {
        "ignore": (FACTS, {"ms": 10_000, "policy": "ignore"}, ignore),
        "policy-of-the-client": (client, {"ms": 10_000}, longer),
        "own-policy": (client, {"ms": 10_000, "policy": "ignore"}, ignore),
    }
    for name, (settings, wait, headers) in table.items():
        request = {**create["request"], "headers": headers}
        derive = {"wait_for_sync": wait}
        changed = {"client": settings, "derive": derive, "request": request}
        found.append(vary(create, f"pdp-waits-{name}", **changed))
    direct = maker.case("users.create", REQUIRED)
    derive = {"wait_for_sync": _WAIT}
    found.append(vary(direct, "refuses-to-wait-without-the-pdp", derive=derive, **REFUSED))
    return found


def _scopes(maker: Calls) -> list[Json]:
    """The PDP knows one environment only, so another one cannot be chosen for a call."""
    other = {"derive": {"scope": {"project": "p", "environment": "other"}}}
    client = {"client": {**FACTS, "scope": SCOPE}}
    names = ("users.get", "users.list", "users.create", "tenants.delete")
    found = [
        vary(
            maker.container_case(name, REQUIRED),
            "pdp-refuses-another-scope",
            **client,
            **other,
            **REFUSED,
        )
        for name in names
    ]
    get = maker.container_case("users.get", REQUIRED)
    found.append(vary(get, "pdp-with-a-scope", **client))
    return found


def _keys(maker: Calls) -> list[Json]:
    get = maker.container_case("users.get", REQUIRED)
    return [
        vary(get, f"pdp-refuses-{name}", args={"path": {"user_id": key}}, **REFUSED)
        for name, key in _REFUSED_KEYS.items()
    ]


def _errors(maker: Calls) -> list[Json]:
    get = maker.container_case("users.get", REQUIRED)
    create = maker.container_case("users.create", REQUIRED)
    hint = {"kind": "not_found", "status": 404, "says": ["get_user", "container"]}
    waited = {"kind": "api", "status": 424}
    return [
        vary(get, "pdp-without-the-route", reply={"status": 404, "text": ""}, fail=hint),
        vary(create, "pdp-did-not-sync", reply={"status": 424, "body": {}}, fail=waited),
    ]
