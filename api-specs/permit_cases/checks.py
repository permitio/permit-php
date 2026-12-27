"""The rules of the permission checks: what is no decision, what is refused, and what is sent.

Each table is one of the Java SDK's docs/decisions.md or of its tests.
"""

from typing import Any

from permit_cases import marks
from permit_cases.decisions import SHORTEST, Decision, Decisions
from permit_cases.retries import ENDS_LATER, STALLED
from permit_specs.jsontext import Json

_CHECKS = [row for row in SHORTEST if row.do.startswith("permit.")]
_TWICE = {"attempts": 2, "backoff_ms": 1}
_REFUSED = {"kind": "unexpected_response", "status": 200}
_BLANK = {"empty": "", "spaces": " ", "tab-and-newline": "\t\n"}
_INVALID = {"$bytes": "Zmlu7aCA"}

# Replies that are no single decision, also not as an entry of a bulk reply.
NO_DECISION = {
    "no-field": "{}",
    "null": '{"allow":null}',
    "text-true": '{"allow":"true"}',
    "text-false": '{"allow":"false"}',
    "one": '{"allow":1}',
    "zero": '{"allow":0}',
    "object": '{"allow":{"allow":true}}',
    "list": '{"allow":[true]}',
    "only-result": '{"result":true}',
    "nested-in-result": '{"result":{"allow":true}}',
    "other-case": '{"Allow":true}',
    "upper-case-false": '{"ALLOW":false}',
    "name-with-space": '{"allow ":true}',
    "name-twice": '{"allow":false,"allow":true}',
    "name-twice-same-value": '{"allow":true,"allow":true}',
    "name-twice-escaped": '{"allow":false,"\\u0061llow":true}',
    "upper-case-literal": '{"allow":TRUE}',
    "mixed-case-literal": '{"allow":truE}',
    "wrong-escape": '{"allow":true,"text":"\\x"}',
    "wrong-unicode-escape": '{"allow":true,"text":"\\u12G4"}',
    "yes": '{"allow":yes}',
    "allowed": '{"allowed":true}',
    "equals-sign": '{"allow"=true}',
    "comma-at-the-end": '{"allow":true,}',
    "comma-at-the-start": '{,"allow":true}',
    "semicolon": '{"allow":true;"a":1}',
    "no-comma": '{"allow":true "a":1}',
    "joined-literals": '{"allow":truefalse}',
    "comma-in-debug": '{"debug":{"a":1,},"allow":true}',
    "single-quotes": "{'allow':true}",
    "no-quotes": "{allow:true}",
    "in-a-list": '[{"allow":true}]',
    "only-true": "true",
    "only-false": "false",
    "quoted-true": '"true"',
}
_NO_BULK_DECISION = {
    "no-entries": '{"allow":[]}',
    "too-few": '{"allow":[{"allow":true}]}',
    "too-many": '{"allow":[{"allow":true},{"allow":true},{"allow":true}]}',
    "null-entry": '{"allow":[{"allow":true},null]}',
    "empty-entry": '{"allow":[{"allow":true},{}]}',
    "plain-booleans": '{"allow":[true,true]}',
    "comma-at-the-end": '{"allow":[{"allow":true},{"allow":true},]}',
    "two-commas": '{"allow":[{"allow":true},,{"allow":true}]}',
    "boolean": '{"allow":true}',
    "null": '{"allow":null}',
    "object": '{"allow":{"0":{"allow":true},"1":{"allow":true}}}',
    "only-result": '{"result":[{"allow":true},{"allow":true}]}',
    "plain-list": '[{"allow":true},{"allow":true}]',
    "no-field": "{}",
}
_NO_TENANTS = {
    "no-field": "{}",
    "list": "[]",
    "null": '{"allowed_tenants":null}',
    "object": '{"allowed_tenants":{}}',
    "allow": '{"allow":true}',
    "null-entry": '{"allowed_tenants":[null]}',
    "no-allow": '{"allowed_tenants":[{"tenant":{"key":"a"}}]}',
    "null-allow": '{"allowed_tenants":[{"allow":null,"tenant":{"key":"a"}}]}',
    "text-allow": '{"allowed_tenants":[{"allow":"true","tenant":{"key":"a"}}]}',
    "no-tenant": '{"allowed_tenants":[{"allow":true}]}',
    "null-tenant": '{"allowed_tenants":[{"allow":true,"tenant":null}]}',
    "text-tenant": '{"allowed_tenants":[{"allow":true,"tenant":"a"}]}',
    "tenant-without-key": '{"allowed_tenants":[{"allow":true,"tenant":{}}]}',
    "denied-without-tenant": '{"allowed_tenants":[{"allow":false}]}',
    "denied-without-key": '{"allowed_tenants":[{"allow":false,"tenant":{}}]}',
    "only-key": '{"allowed_tenants":[{"key":"a"}]}',
}
_NO_USER_TENANTS = {
    "object": "{}",
    "in-an-object": '{"tenants":[]}',
    "null-entry": "[null]",
    "text-entry": '["a"]',
    "empty-entry": "[{}]",
    "number-as-key": '[{"key":1}]',
    "null-key": '[{"key":null,"attributes":{}}]',
    "key-twice": '[{"key":"a","key":"b"}]',
    "list-as-attributes": '[{"key":"a","attributes":[]}]',
}
_NO_PERMISSIONS = {
    "list": "[]",
    "null-entry": '{"a":null}',
    "list-entry": '{"a":[]}',
    "empty-entry": '{"a":{}}',
    "null-permissions": '{"a":{"permissions":null}}',
    "text-permissions": '{"a":{"permissions":"document:read"}}',
    "number-permission": '{"a":{"permissions":[1]}}',
    "null-permission": '{"a":{"permissions":[null]}}',
    "object-twice": '{"a":{"permissions":[]},"a":{"permissions":["document:read"]}}',
    "tenant-without-key": '{"a":{"permissions":[],"tenant":{}}}',
    "resource-without-type": '{"a":{"permissions":[],"resource":{"key":"a"}}}',
    "in-an-object": '{"permissions":{"a":{"permissions":[]}}}',
}
_NO_USERS = {
    "null": "null",
    "list": "[]",
    "null-user": '{"john":null}',
    "object-user": '{"john":{}}',
    "null-assignment": '{"john":[null]}',
    "empty-assignment": '{"john":[{}]}',
    "no-user": '{"john":[{"tenant":"t","resource":"a:b","role":"r"}]}',
    "no-tenant": '{"john":[{"user":"john","resource":"a:b","role":"r"}]}',
    "no-resource": '{"john":[{"user":"john","tenant":"t","role":"r"}]}',
    "no-role": '{"john":[{"user":"john","tenant":"t","resource":"a:b"}]}',
    "user-twice": '{"john":[],"john":[]}',
}
_NO_AUTHORIZED_USERS = {
    **{
        f"users-{name}": f'{{"resource":"document:budget","tenant":"t","users":{text}}}'
        for name, text in _NO_USERS.items()
    },
    "no-field": "{}",
    "no-users": '{"resource":"a:b","tenant":"t"}',
    "no-tenant": '{"resource":"a:b","users":{}}',
    "no-resource": '{"tenant":"t","users":{}}',
}
_FAILURES = {
    400: "api",
    401: "unauthorized",
    403: "forbidden",
    404: "not_found",
    405: "api",
    422: "validation",
    501: "server",
    505: "server",
}


def cases(maker: Decisions) -> list[Json]:
    """Returns the cases of the checks in the file checks.json."""
    found = every_call(maker, _CHECKS)
    calls = {row.do.removeprefix("permit."): row for row in _CHECKS}
    for name in ("check", "checkUrl"):
        found += replies(maker, calls[name], NO_DECISION)
    in_bulk = {name: f'{{"allow":[{text}]}}' for name, text in NO_DECISION.items()}
    found += replies(maker, calls["bulkCheck"], in_bulk, "entry")
    for name in ("bulkCheck", "filterObjects"):
        found += replies(maker, _two(calls[name]), _NO_BULK_DECISION, "two-checks")
    found += replies(maker, calls["checkInAllTenants"], _NO_TENANTS)
    found += replies(maker, calls["getUserTenants"], _NO_USER_TENANTS)
    found += replies(maker, calls["getUserPermissions"], _NO_PERMISSIONS)
    found += replies(maker, calls["getAuthorizedUsers"], _NO_AUTHORIZED_USERS)
    return [
        *found,
        *_nothing_to_ask(maker, calls),
        *_refused(maker, calls),
        *_default_tenant(maker, calls),
        *_contexts(maker, calls),
        *_empty_objects(maker, calls),
        *_nulls(maker, calls),
        *_only_the_container(maker, calls),
        *_headers(maker, calls),
        *_timeouts(maker, calls["check"]),
    ]


def every_call(maker: Decisions, rows: list[Decision]) -> list[Json]:
    """Returns the cases that are the same for every call: broken replies, errors and retries."""
    found: list[Json] = []
    for row in rows:
        good = marks.wire(row.answer)
        broken = {
            "empty": "",
            "space": " ",
            "null": "null",
            "true": "true",
            "quoted-true": '"true"',
            "html": "<html></html>",
            "last-character-missing": good[:-1],
            "letter-after-it": good + "x",
            "twice": good + good,
            "comment-before-it": "/* */" + good,
            "prefix-before-it": ")]}'\n" + good,
            "in-two-lists": f"[[{good}]]",
        }
        found += replies(maker, row, broken, "whole")
        found += [_status(maker, row, status, kind) for status, kind in _FAILURES.items()]
        found += [_redirect(maker, row, status) for status in (301, 302, 303, 307, 308)]
        found += [_always(maker, row, status) for status in (429, 500, 502, 503, 504)]
        found += _lost(maker, row)
    return found


def replies(
    maker: Decisions, row: Decision, bodies: dict[str, str], group: str = "reply"
) -> list[Json]:
    """Returns a case for each body that is no answer to the call."""
    return [
        maker.fails(
            row, f"{group}-{name}", {"reply": {"status": 200, "text": text}, "fail": _REFUSED}
        )
        for name, text in bodies.items()
    ]


def _two(row: Decision) -> Decision:
    if row.do == "permit.filterObjects":
        body: Any = {**row.body, "objects": row.body["objects"] * 2}
    else:
        body = row.body * 2
    return Decision(row.do, row.path, body, row.sent * 2, row.answer, row.ok)


def _status(maker: Decisions, row: Decision, status: int, kind: str) -> Json:
    reply = {"status": status, "body": row.answer}
    failure = {"kind": kind, "status": status}
    return maker.fails(row, f"status-{status}-that-allows", {"reply": reply, "fail": failure})


def _redirect(maker: Decisions, row: Decision, status: int) -> Json:
    headers = {"Location": "http://127.0.0.1:1/elsewhere"}
    reply = {"status": status, "headers": headers, "body": row.answer}
    failure = {"kind": "unexpected_response", "status": status}
    return maker.fails(row, f"redirect-{status}", {"reply": reply, "fail": failure})


def _always(maker: Decisions, row: Decision, status: int) -> Json:
    kind = "rate_limited" if status == 429 else "server"
    return maker.fails(
        row,
        f"always-{status}",
        {
            "client": {"retry": _TWICE},
            "request": [row.request()] * 2,
            "reply": [{"status": status, "body": row.answer}] * 2,
            "fail": {"kind": kind, "status": status},
        },
    )


def _lost(maker: Decisions, row: Decision) -> list[Json]:
    client = {"client": {"retry": _TWICE}, "request": [row.request()] * 2}
    lost = {"fail": {"kind": "connection"}}
    late = {"client": {"timeout_ms": 300}, "reply": {"stall_ms": 5000}}
    passing = {
        "client": {"retry": {"attempts": 3, "backoff_ms": 1}},
        "request": [row.request()] * 3,
        "reply": [
            {"status": 503, "body": row.answer},
            "drop",
            {"status": 200, "body": row.answer},
        ],
    }
    return [
        maker.fails(row, "no-reply", {**client, "reply": ["drop", "drop"], **lost}),
        maker.fails(row, "cut-body", {**client, "reply": ["cut", "cut"], **lost}),
        maker.fails(row, "stalled-body", {**late, "fail": {"kind": "timeout"}}),
        maker.case(row, "again-after-failures", **passing),
    ]


def _timeouts(maker: Decisions, check: Decision) -> list[Json]:
    """A check has the timeout of the calls to the PDP, and not the one of those to the API."""
    api = {"api_timeout_ms": 300, "retry": False}
    return [
        maker.fails(check, "timeout-of-the-pdp", {"client": {"pdp_timeout_ms": 300}, **STALLED}),
        maker.fails(check, "no-timeout-of-the-api", {"client": api, **ENDS_LATER}),
    ]


def _nothing_to_ask(maker: Decisions, calls: dict[str, Decision]) -> list[Json]:
    nothing = {"request": [], "reply": [], "ok": []}
    bulk, objects = calls["bulkCheck"], calls["filterObjects"]
    no_tenant = {"client": {"default_tenant": None}}
    none = {"body": {**objects.body, "objects": []}}
    return [
        maker.case(bulk, "nothing-to-check", args={"body": []}, **nothing),
        maker.case(objects, "nothing-to-filter", args=none, **nothing),
        maker.case(
            bulk, "nothing-to-check-without-tenant", args={"body": []}, **nothing, **no_tenant
        ),
        maker.refuses(objects, "blank-action-without-objects", {**none["body"], "action": " "}),
    ]


def _refused(maker: Decisions, calls: dict[str, Decision]) -> list[Json]:
    found = []
    check, url = calls["check"], calls["checkUrl"]
    for name, blank in _BLANK.items():
        good = {"type": "document", "key": "budget", "tenant": "acme"}
        resources = {field: {**good, field: blank} for field in good}
        bad_checks = {
            "user": {**check.body, "user": blank},
            "action": {**check.body, "action": blank},
            **{f"resource-{f}": {**check.body, "resource": r} for f, r in resources.items()},
        }
        for field, body in bad_checks.items():
            what = f"{name}-as-{field}"
            found.append(maker.refuses(check, what, body))
            found.append(maker.refuses(calls["checkInAllTenants"], what, body))
            found.append(maker.refuses(calls["bulkCheck"], what, [check.body, body]))
            objects = {k: v for k, v in body.items() if k != "resource"}
            objects["objects"] = ["document:a", body["resource"]]
            found.append(maker.refuses(calls["filterObjects"], what, objects))
            if field != "user":
                asked = {k: v for k, v in body.items() if k != "user"}
                found.append(maker.refuses(calls["getAuthorizedUsers"], what, asked))
        found += [
            maker.refuses(url, f"{name}-as-{field}", {**url.body, field: blank})
            for field in ("user", "http_method", "url", "tenant")
        ]
        found.append(maker.refuses(calls["getUserTenants"], f"{name}-as-user", {"user": blank}))
        permissions = calls["getUserPermissions"]
        found.append(maker.refuses(permissions, f"{name}-as-user", {"user": blank}))
        found += [
            maker.refuses(permissions, f"{name}-in-{field}", {"user": "john", field: ["a", blank]})
            for field in ("tenants", "resources", "resource_types")
        ]
    return [*found, *_invalid_text(maker, calls), *_empty_filters(maker, calls)]


def _empty_filters(maker: Decisions, calls: dict[str, Decision]) -> list[Json]:
    row = calls["getUserPermissions"]
    found = [
        maker.refuses(row, f"empty-{field}", {"user": "john", field: []})
        for field in ("tenants", "resources", "resource_types")
    ]
    null = {"user": "john", "tenants": None}
    return [*found, maker.refuses(row, "null-tenants", null, may_skip=["typed"])]


def _invalid_text(maker: Decisions, calls: dict[str, Decision]) -> list[Json]:
    skip = {"may_skip": ["valid_text"]}
    check, url = calls["check"], calls["checkUrl"]
    deep = {"a": [{"b": _INVALID}]}
    document = {"type": "document", "key": "budget"}
    bodies = {
        "user": {**check.body, "user": _INVALID},
        "action": {**check.body, "action": _INVALID},
        "email": {**check.body, "user": {"key": "john", "email": _INVALID}},
        "user-attribute": {**check.body, "user": {"key": "john", "attributes": deep}},
        "resource-key": {**check.body, "resource": {**document, "key": _INVALID}},
        "resource-attribute": {**check.body, "resource": {**document, "attributes": deep}},
        "resource-context": {**check.body, "resource": {**document, "context": deep}},
        "context": {**check.body, "context": deep},
    }
    found = [
        maker.refuses(check, f"invalid-text-in-{name}", body, **skip)
        for name, body in bodies.items()
    ]
    found.append(
        maker.refuses(
            calls["bulkCheck"], "invalid-text-in-context", [check.body, bodies["context"]], **skip
        )
    )
    in_url = {**url.body, "context": deep}
    return [*found, maker.refuses(url, "invalid-text-in-context", in_url, **skip)]


def _default_tenant(maker: Decisions, calls: dict[str, Decision]) -> list[Json]:
    none = {"client": {"default_tenant": None}}
    found = [
        maker.refuses(calls[name], "no-tenant", calls[name].body, **none)
        for name in ("check", "bulkCheck", "filterObjects", "getAuthorizedUsers")
    ]
    check, bulk = calls["check"], calls["bulkCheck"]
    acme = {"type": "document", "key": "budget", "tenant": "acme"}
    in_acme = {**check.body, "resource": acme}
    context = {"context": {"tenant": "acme"}}
    found += [
        maker.refuses(bulk, "one-without-tenant", [in_acme, check.body, in_acme], **none),
        maker.refuses(check, "tenant-only-in-context", {**check.body, **context}, **none),
        maker.refuses(
            check,
            "tenant-only-in-resource-context",
            {**check.body, "resource": {"type": "document", "key": "budget", **context}},
            **none,
        ),
        maker.case(
            _with(check, in_acme, _sent_in(check.sent, "acme"), "acme"),
            "own-tenant-without-default",
            **none,
        ),
        maker.case(
            _with(check, check.body, _sent_in(check.sent, "globex"), "globex"),
            "default-tenant-of-the-client",
            client={"default_tenant": "globex"},
        ),
        maker.case(
            _with(check, in_acme, _sent_in(check.sent, "acme"), "acme"),
            "own-tenant-before-default",
            client={"default_tenant": "globex"},
        ),
    ]
    everywhere = calls["checkInAllTenants"]
    without = {**everywhere.sent, "resource": {"type": "document", "key": "budget"}}
    found.append(maker.case(_with(everywhere, everywhere.body, without), "no-tenant", **none))
    found += [
        maker.case(calls[name], "without-default-tenant", **none)
        for name in ("checkUrl", "getUserTenants", "getUserPermissions")
    ]
    return found


def _contexts(maker: Decisions, calls: dict[str, Decision]) -> list[Json]:
    region = {"client": {"context": {"region": "eu"}}}
    found = []
    for row in calls.values():
        sent = row.sent
        with_region = (
            [{**one, "context": {"region": "eu"}} for one in sent]
            if isinstance(sent, list)
            else {**sent, "context": {"region": "eu"}}
        )
        merged = _with(row, row.body, with_region, row.tenant)
        found.append(maker.case(merged, "context-of-the-client", **region))
        if row.do != "permit.check":
            found.append(_merged(maker, row))
    check = calls["check"]
    shared = {"a": 1, "b": 1, "n": 1, "o": {"x": 1, "y": 1}, "p": {}}
    own = {"b": 2, "n": None, "o": {"y": 2, "z": 2}, "p": 2}
    both = {"a": 1, "b": 2, "n": None, "o": {"x": 1, "y": 2, "z": 2}, "p": 2}
    huge = {"n": [{"$float": "1e20"}, {"$int": "9" * 30}], "of": {"a": None}}
    other = {"type": "document", "key": "budget", "context": {"tenant": "other"}}
    sent_other = {**check.sent["resource"], "context": {"tenant": "other"}}
    only_type = {"type": "document", "tenant": "default", "context": {"tenant": "default"}}
    empty = {"key": "john", "attributes": {}}
    changed = [
        ("merged-contexts", {**check.body, "context": own}, {"context": both}),
        ("numbers-of-any-size", {**check.body, "context": huge}, {"context": huge}),
        ("tenant-in-resource-context", {**check.body, "resource": other}, {"resource": sent_other}),
        ("only-a-type", {**check.body, "resource": "document"}, {"resource": only_type}),
        ("empty-attributes-and-context", {**check.body, "user": empty, "context": {}}, {}),
    ]
    for name, body, difference in changed:
        row = _with(check, body, {**check.sent, **difference}, "default")
        more = {"client": {"context": shared}} if name == "merged-contexts" else {}
        skip = {"may_skip": ["wide_integers"]} if name == "numbers-of-any-size" else {}
        found.append(maker.case(row, name, **more, **skip))
    everywhere = calls["checkInAllTenants"]
    own_tenant = {"type": "document", "key": "budget", "tenant": "acme"}
    zone = {**own_tenant, "context": {"zone": "eu"}}
    body, sent = {**check.body, "resource": zone}, {**everywhere.sent, "resource": zone}
    found.append(maker.case(_with(everywhere, body, sent), "no-tenant-in-resource-context"))
    return found


def _merged(maker: Decisions, row: Decision) -> Json:
    """The first check of a list has its own context, and the second one only the shared one."""
    shared, own = {"region": "eu", "o": {"x": 1}}, {"o": {"y": 2}}
    both = {"region": "eu", "o": {"x": 1, "y": 2}}
    if row.do == "permit.bulkCheck":
        body = [{**row.body[0], "context": own}, row.body[0]]
        sent = [{**row.sent[0], "context": both}, {**row.sent[0], "context": shared}]
        answer, ok = {"allow": [{"allow": True}, {"allow": False}]}, [True, False]
        changed = Decision(row.do, row.path, body, sent, answer, ok)
    else:
        sent = (
            [{**one, "context": both} for one in row.sent]
            if isinstance(row.sent, list)
            else {**row.sent, "context": both}
        )
        changed = _with(row, {**row.body, "context": own}, sent, row.tenant)
    return maker.case(changed, "merged-contexts", client={"context": shared})


def _empty_objects(maker: Decisions, calls: dict[str, Decision]) -> list[Json]:
    """Attributes and a context without an entry are left out, everywhere in a body."""
    user = {"key": "john", "attributes": {}}
    document = {"type": "document", "key": "budget", "attributes": {}, "context": {}}
    found = []
    for name in ("check", "checkInAllTenants", "getAuthorizedUsers", "getUserTenants"):
        row = calls[name]
        given = {"user": user, "resource": document, "context": {}}
        body = {**row.body, **{n: v for n, v in given.items() if n in {*row.body, "context"}}}
        found.append(maker.case(row, "empty-objects", args={"body": body}))
    return found


def _nulls(maker: Decisions, calls: dict[str, Decision]) -> list[Json]:
    """What can be missing in a reply can be null."""
    key = {"key": "acme", "attributes": None}
    resource = {"type": "document", **key}
    permissions = {
        "a": {"permissions": ["document:read"], "roles": None, "tenant": None, "resource": None},
        "b": {"permissions": [], "tenant": key, "resource": resource},
    }
    return [
        maker.case(calls[name], "nulls-in-the-reply", reply={"status": 200, "body": body}, ok=body)
        for name, body in {"getUserTenants": [key], "getUserPermissions": permissions}.items()
    ]


def _only_the_container(maker: Decisions, calls: dict[str, Decision]) -> list[Json]:
    """The cloud PDP does not have these routes, and the error says so."""
    replies: dict[str, tuple[Json, str]] = {
        "404": ({"status": 404, "text": ""}, "not_found"),
        "405": ({"status": 405, "body": {}}, "api"),
        "501": ({"status": 501, "body": {}}, "server"),
    }
    return [
        maker.fails(
            calls[name],
            f"only-the-container-has-it-{status}",
            {
                "reply": reply,
                "fail": {"kind": kind, "status": reply["status"], "says": ["container"]},
            },
        )
        for name in ("checkUrl", "checkInAllTenants")
        for status, (reply, kind) in replies.items()
    ]


def _headers(maker: Decisions, calls: dict[str, Decision]) -> list[Json]:
    """The header names the tenant for a proxy, but only if a header can hold it."""
    found = []
    tenants = {"space": "a b", "accent": "é", "hebrew": "א", "newline": "a\r\nb"}
    for name, tenant in tenants.items():
        for call in ("check", "checkUrl"):
            row = calls[call]
            if call == "check":
                resource = {"type": "document", "key": "budget", "tenant": tenant}
                body, sent = {**row.body, "resource": resource}, _sent_in(row.sent, tenant)
            else:
                body, sent = {**row.body, "tenant": tenant}, {**row.sent, "tenant": tenant}
            found.append(maker.case(_with(row, body, sent), f"no-header-for-{name}"))
    visible = "a!~%,b"
    row = calls["check"]
    resource = {"type": "document", "key": "budget", "tenant": visible}
    changed = _with(row, {**row.body, "resource": resource}, _sent_in(row.sent, visible), visible)
    return [*found, maker.case(changed, "header-for-visible-characters")]


def _with(row: Decision, body: Any, sent: Any, tenant: str | None = None) -> Decision:
    return Decision(row.do, row.path, body, sent, row.answer, row.ok, tenant)


def _sent_in(sent: Json, tenant: str) -> Json:
    resource = {**sent["resource"], "tenant": tenant, "context": {"tenant": tenant}}
    return {**sent, "resource": resource}
