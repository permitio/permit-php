"""The calls that ask the PDP for a decision, written by hand: what they send, get and return."""

from dataclasses import dataclass
from typing import Any

from permit_cases.calls import LATER, error_reply
from permit_cases.examples import FREE_VALUES, UNUSUAL_TEXT
from permit_specs.jsontext import Json

URL = "https://app.example.com/a?b=c"
_HARD = UNUSUAL_TEXT


@dataclass(frozen=True)
class Decision:
    """One call with its request, and a reply that it accepts."""

    do: str
    path: str
    body: Any
    sent: Any
    answer: Any
    ok: Any
    tenant: str | None = None

    def request(self, sent: Any = None) -> Json:
        """Returns the request, with another body if one is given."""
        request: Json = {"server": "pdp", "method": "POST", "target": self.path}
        if self.tenant:
            request["headers"] = {"X-Tenant-ID": self.tenant}
        return {**request, "body": self.sent if sent is None else sent}


def _resource(tenant: str = "default", key: str = "budget") -> Json:
    return {"type": "document", "key": key, "tenant": tenant, "context": {"tenant": tenant}}


_JOHN = {"key": "john"}
_CHECK = {"user": "john", "action": "read", "resource": "document:budget"}
_SENT_CHECK = {"user": _JOHN, "action": "read", "resource": _resource()}
_SUBJECT = {"type": "user", "id": "john"}
_OBJECT = {"type": "document", "id": "budget"}
_TYPE = {"type": "document"}
_EVALUATION = {"subject": _SUBJECT, "action": {"name": "read"}, "resource": _TYPE}
_ALLOW = {"allow": True}
_USERS = {"resource": "document:budget", "tenant": "default", "users": {}}

# Each call with only what it needs, and the shortest reply that it accepts.
SHORTEST = (
    Decision("permit.check", "/allowed", _CHECK, _SENT_CHECK, _ALLOW, True, "default"),
    Decision(
        "permit.checkUrl",
        "/allowed_url",
        {"user": "john", "http_method": "GET", "url": URL, "tenant": "acme"},
        {"user": _JOHN, "http_method": "GET", "url": URL, "tenant": "acme"},
        _ALLOW,
        True,
        "acme",
    ),
    Decision(
        "permit.bulkCheck", "/allowed/bulk", [_CHECK], [_SENT_CHECK], {"allow": [_ALLOW]}, [True]
    ),
    Decision(
        "permit.filterObjects",
        "/allowed/bulk",
        {"user": "john", "action": "read", "objects": ["document:budget"]},
        [_SENT_CHECK],
        {"allow": [_ALLOW]},
        ["document:budget"],
    ),
    Decision(
        "permit.checkInAllTenants",
        "/allowed/all-tenants",
        _CHECK,
        {**_SENT_CHECK, "resource": {"type": "document", "key": "budget", "tenant": "default"}},
        {"allowed_tenants": []},
        [],
    ),
    Decision("permit.getUserTenants", "/user-tenants", {"user": "john"}, {"user": _JOHN}, [], []),
    Decision(
        "permit.getUserPermissions", "/user-permissions", {"user": "john"}, {"user": _JOHN}, {}, {}
    ),
    Decision(
        "permit.getAuthorizedUsers",
        "/authorized_users",
        {"action": "read", "resource": "document:budget"},
        {"action": "read", "resource": _resource()},
        _USERS,
        _USERS,
    ),
    Decision(
        "authZen.evaluation",
        "/access/v1/evaluation",
        _EVALUATION,
        _EVALUATION,
        {"decision": True},
        {"decision": True},
    ),
    Decision(
        "authZen.evaluations",
        "/access/v1/evaluations",
        {"evaluations": [_EVALUATION]},
        {"evaluations": [_EVALUATION]},
        {"evaluations": [{"decision": True}]},
        [{"decision": True}],
    ),
    Decision(
        "authZen.searchSubjects",
        "/access/v1/search/subject",
        {"subject": {"type": "user"}, "action": {"name": "read"}, "resource": _TYPE},
        {"subject": {"type": "user"}, "action": {"name": "read"}, "resource": _TYPE},
        {"results": []},
        [],
    ),
    Decision(
        "authZen.searchResources",
        "/access/v1/search/resource",
        {"subject": _SUBJECT, "action": {"name": "read"}, "resource": _TYPE},
        {"subject": _SUBJECT, "action": {"name": "read"}, "resource": _TYPE},
        {"results": []},
        [],
    ),
    Decision(
        "authZen.searchActions",
        "/access/v1/search/action",
        {"subject": _SUBJECT, "resource": _TYPE},
        {"subject": _SUBJECT, "resource": _TYPE},
        {"results": []},
        [],
    ),
)

_CONTEXT = {"ip": "10.0.0.1", "large": {"$int": "9007199254740993"}, "none": None}
_USER = {
    "key": "john",
    "first_name": "John",
    "last_name": "Doe",
    "email": "john@example.com",
    "attributes": FREE_VALUES,
}
_DOCUMENT = {
    "type": "document",
    "key": "budget",
    "tenant": "acme",
    "attributes": {"secret": False},
    "context": {"zone": "eu"},
}
_SENT_DOCUMENT = {**_DOCUMENT, "context": {"zone": "eu", "tenant": "acme"}}
_FULL_CHECK = {"user": _USER, "action": "read", "resource": _DOCUMENT, "context": _CONTEXT}
_SENT_FULL_CHECK = {**_FULL_CHECK, "resource": _SENT_DOCUMENT}
_TENANTS = [{"key": "b", "attributes": {"tier": 1, "tags": [None]}}, {"key": "a", "attributes": {}}]
_PERMISSIONS = {
    "__tenant:default": {
        "tenant": {"key": "default", "attributes": {}},
        "permissions": ["document:read"],
        "roles": ["viewer"],
    },
    "document:budget": {
        "tenant": {"key": "default", "attributes": {}},
        "resource": {"type": "document", "key": "budget", "attributes": {"x": 1}},
        "permissions": [],
        "roles": [],
    },
}
_ASSIGNED = {
    "user": "john",
    "tenant": "acme",
    "resource": "document:budget",
    "role": "document#viewer",
}
_ZEN_SUBJECT = {**_SUBJECT, "properties": {"level": 3}}
_ZEN_OBJECT = {**_OBJECT, "properties": {"tenant": "acme", "size": 1}}
_ZEN = {
    "subject": _ZEN_SUBJECT,
    "action": {"name": "read"},
    "resource": _ZEN_OBJECT,
    "context": _CONTEXT,
}

# Each call with everything that it takes, and a reply that has everything and more.
_FULL = (
    Decision(
        "permit.check",
        "/allowed",
        _FULL_CHECK,
        _SENT_FULL_CHECK,
        {"allow": False, "result": True, "query": {"allow": True}, "debug": None},
        False,
        "acme",
    ),
    Decision(
        "permit.checkUrl",
        "/allowed_url",
        {
            "user": _USER,
            "http_method": "GET",
            "url": URL,
            "tenant": "acme",
            "context": _CONTEXT,
        },
        {
            "user": _USER,
            "http_method": "GET",
            "url": URL,
            "tenant": "acme",
            "context": _CONTEXT,
        },
        {"result": True, "allow": False},
        False,
        "acme",
    ),
    Decision(
        "permit.bulkCheck",
        "/allowed/bulk",
        [_FULL_CHECK, _CHECK, _CHECK],
        [_SENT_FULL_CHECK, _SENT_CHECK, _SENT_CHECK],
        {"allow": [{"allow": True, "result": False}, {"allow": False}, _ALLOW], "result": []},
        [True, False, True],
    ),
    Decision(
        "permit.filterObjects",
        "/allowed/bulk",
        {
            "user": _USER,
            "action": "read",
            "objects": ["document:a", _DOCUMENT, "document:a"],
            "context": _CONTEXT,
        },
        [
            {**_SENT_FULL_CHECK, "resource": _resource(key="a")},
            _SENT_FULL_CHECK,
            {**_SENT_FULL_CHECK, "resource": _resource(key="a")},
        ],
        {"allow": [_ALLOW, {"allow": False}, _ALLOW]},
        ["document:a", "document:a"],
    ),
    Decision(
        "permit.checkInAllTenants",
        "/allowed/all-tenants",
        _FULL_CHECK,
        _FULL_CHECK,
        {
            "allowed_tenants": [
                {**_ALLOW, "tenant": _TENANTS[0], "result": False},
                {"allow": False, "tenant": {"key": "denied", "attributes": {}}, "result": True},
                {**_ALLOW, "tenant": {"key": "a", "attributes": None}},
            ]
        },
        _TENANTS,
    ),
    Decision(
        "permit.getUserTenants",
        "/user-tenants",
        {"user": _USER, "context": _CONTEXT},
        {"user": _USER, "context": _CONTEXT},
        [{**_TENANTS[0], **LATER}, {"key": "a"}],
        _TENANTS,
    ),
    Decision(
        "permit.getUserPermissions",
        "/user-permissions",
        {
            "user": _USER,
            "tenants": ["acme"],
            "resources": ["document:budget"],
            "resource_types": ["document", "__tenant"],
            "context": _CONTEXT,
        },
        {
            "user": _USER,
            "tenants": ["acme"],
            "resources": ["document:budget"],
            "resource_types": ["document", "__tenant"],
            "context": _CONTEXT,
        },
        _PERMISSIONS,
        _PERMISSIONS,
    ),
    Decision(
        "permit.getAuthorizedUsers",
        "/authorized_users",
        {"action": "read", "resource": _DOCUMENT, "context": _CONTEXT},
        {"action": "read", "resource": _SENT_DOCUMENT, "context": _CONTEXT},
        {
            "resource": "document:budget",
            "tenant": "acme",
            "users": {"john": [{**_ASSIGNED, **LATER}], "nobody": []},
        },
        {"resource": "document:budget", "tenant": "acme", "users": {"john": [_ASSIGNED]}},
    ),
    Decision(
        "authZen.evaluation",
        "/access/v1/evaluation",
        _ZEN,
        _ZEN,
        {"decision": False, "context": {"reason": "none"}, **LATER},
        {"decision": False, "context": {"reason": "none"}},
    ),
    Decision(
        "authZen.evaluations",
        "/access/v1/evaluations",
        {"evaluations": [_ZEN, _EVALUATION]},
        {"evaluations": [_ZEN, _EVALUATION]},
        {"evaluations": [{"decision": False}, {"decision": True, "context": {"n": 1}}]},
        [{"decision": False}, {"decision": True, "context": {"n": 1}}],
    ),
    Decision(
        "authZen.searchSubjects",
        "/access/v1/search/subject",
        {**_ZEN, "subject": {"type": "user"}},
        {**_ZEN, "subject": {"type": "user"}},
        {"results": [{**_SUBJECT, "properties": {"level": 3}}], "page": {"next_token": ""}},
        [_ZEN_SUBJECT],
    ),
    Decision(
        "authZen.searchResources",
        "/access/v1/search/resource",
        {**_ZEN, "resource": {"type": "document"}},
        {**_ZEN, "resource": {"type": "document"}},
        {"results": [_ZEN_OBJECT, _OBJECT], "page": {"next_token": None}},
        [{**_OBJECT, "properties": {"size": 1}}, _OBJECT],
    ),
    Decision(
        "authZen.searchActions",
        "/access/v1/search/action",
        {"subject": _ZEN_SUBJECT, "resource": _ZEN_OBJECT, "context": _CONTEXT},
        {"subject": _ZEN_SUBJECT, "resource": _ZEN_OBJECT, "context": _CONTEXT},
        {"results": [{"name": "read"}, {"name": "write", **LATER}], "page": {}},
        ["read", "write"],
    ),
)
_HARD_RESOURCE = {"type": _HARD, "key": _HARD, "tenant": _HARD}
_SENT_HARD_RESOURCE = {**_HARD_RESOURCE, "context": {"tenant": _HARD}}
_HARD_CHECK = {"user": _HARD, "action": _HARD, "resource": _HARD_RESOURCE}
_SENT_HARD_CHECK = {"user": {"key": _HARD}, "action": _HARD, "resource": _SENT_HARD_RESOURCE}
_HARD_SUBJECT = {"type": _HARD, "id": _HARD}
_HARD_ZEN = {"subject": _HARD_SUBJECT, "action": {"name": _HARD}, "resource": _HARD_SUBJECT}
_UNUSUAL: dict[str, tuple[Any, Any, Any]] = {
    "permit.check": (_HARD_CHECK, _SENT_HARD_CHECK, True),
    "permit.checkUrl": (
        {"user": _HARD, "http_method": _HARD, "url": _HARD, "tenant": _HARD},
        {"user": {"key": _HARD}, "http_method": _HARD, "url": _HARD, "tenant": _HARD},
        True,
    ),
    "permit.bulkCheck": ([_HARD_CHECK], [_SENT_HARD_CHECK], [True]),
    "permit.filterObjects": (
        {"user": _HARD, "action": _HARD, "objects": [_HARD_RESOURCE]},
        [_SENT_HARD_CHECK],
        [_HARD_RESOURCE],
    ),
    "permit.checkInAllTenants": (
        _HARD_CHECK,
        {**_SENT_HARD_CHECK, "resource": _HARD_RESOURCE},
        [],
    ),
    "permit.getUserTenants": ({"user": _HARD}, {"user": {"key": _HARD}}, []),
    "permit.getUserPermissions": (
        {"user": _HARD, "tenants": [_HARD], "resources": [_HARD], "resource_types": [_HARD]},
        {
            "user": {"key": _HARD},
            "tenants": [_HARD],
            "resources": [_HARD],
            "resource_types": [_HARD],
        },
        {},
    ),
    "permit.getAuthorizedUsers": (
        {"action": _HARD, "resource": _HARD_RESOURCE},
        {"action": _HARD, "resource": _SENT_HARD_RESOURCE},
        _USERS,
    ),
    "authZen.evaluation": (_HARD_ZEN, _HARD_ZEN, {"decision": True}),
    "authZen.evaluations": (
        {"evaluations": [_HARD_ZEN]},
        {"evaluations": [_HARD_ZEN]},
        [{"decision": True}],
    ),
    "authZen.searchSubjects": (
        {**_HARD_ZEN, "subject": {"type": _HARD}},
        {**_HARD_ZEN, "subject": {"type": _HARD}},
        [],
    ),
    "authZen.searchResources": (
        {**_HARD_ZEN, "resource": {"type": _HARD}},
        {**_HARD_ZEN, "resource": {"type": _HARD}},
        [],
    ),
    "authZen.searchActions": (
        {"subject": _HARD_SUBJECT, "resource": _HARD_SUBJECT},
        {"subject": _HARD_SUBJECT, "resource": _HARD_SUBJECT},
        [],
    ),
}


class Decisions:
    """Makes the cases of the calls that ask for a decision."""

    def __init__(self, ir: Json) -> None:
        self._ids = {f"{op['service']}.{op['method']}": op["id"] for op in ir["operations"]}
        self._names = {f"{op['service']}.{op['method']}": op["name"] for op in ir["operations"]}
        for known in (self._ids, self._names):
            known["permit.filterObjects"] = known["permit.bulkCheck"]

    def of_service(self, service: str) -> list[Json]:
        """Returns four cases for each call of a service: all, required, keys and error."""
        cases = []
        for full, short in zip(_FULL, SHORTEST, strict=True):
            if short.do.startswith(f"{service}."):
                body, sent, ok = _UNUSUAL[short.do]
                hard = Decision(short.do, short.path, body, sent, short.answer, ok)
                cases += [
                    self.case(full, "all"),
                    self.case(short, "required"),
                    self.case(hard, "keys"),
                    self.fails(short, "error", error_reply(404, operation=self._names[short.do])),
                ]
        return cases

    def case(self, decision: Decision, what: str, **changes: Any) -> Json:
        """Returns a case that succeeds. `changes` are other fields of the case."""
        case = {
            "id": f"{decision.do}/{what}",
            "operation": self._ids[decision.do],
            "do": decision.do,
            "args": {"body": decision.body},
            "request": decision.request(),
            "reply": {"status": 200, "body": decision.answer},
            "ok": decision.ok,
        }
        return {**case, **changes}

    def fails(self, decision: Decision, what: str, changes: Json) -> Json:
        """Returns a case that fails. `changes` has at least the failure."""
        case = self.case(decision, what)
        case.pop("ok")
        return {**case, **changes}

    def refuses(self, decision: Decision, what: str, body: Any, **changes: Any) -> Json:
        """Returns a case with other arguments, for which nothing may be sent."""
        nothing = {"request": [], "reply": [], "fail": {"kind": "invalid_argument"}}
        return self.fails(decision, what, {"args": {"body": body}, **nothing, **changes})
