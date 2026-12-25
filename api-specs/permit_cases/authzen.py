"""The rules of the AuthZEN calls: replies that are no decision, pages of a search, and refusals."""

from typing import Any

from permit_cases import checks
from permit_cases.decisions import SHORTEST, Decision, Decisions
from permit_specs.jsontext import Json

_CALLS = {row.do.removeprefix("authZen."): row for row in SHORTEST if row.do.startswith("authZen.")}
_SEARCHES = ("searchSubjects", "searchResources", "searchActions")
_NO_DECISION = {
    "no-field": "{}",
    "null": '{"decision":null}',
    "text-true": '{"decision":"true"}',
    "one": '{"decision":1}',
    "other-case": '{"Decision":true}',
    "allow": '{"allow":true}',
    "only-in-context": '{"context":{"decision":true}}',
    "name-twice": '{"decision":false,"decision":true}',
    "list-as-context": '{"decision":true,"context":[]}',
    "in-a-list": '[{"decision":true}]',
}
_NO_EVALUATIONS = {
    "no-field": "{}",
    "single-decision": '{"decision":true}',
    "null": '{"evaluations":null}',
    "no-entries": '{"evaluations":[]}',
    "too-few": '{"evaluations":[{"decision":true}]}',
    "null-entry": '{"evaluations":[{"decision":true},null]}',
    "too-many": '{"evaluations":[{"decision":true},{"decision":true},{"decision":true}]}',
}
_NO_RESULTS = {
    "no-field": "{}",
    "list": "[]",
    "null": '{"results":null}',
    "object": '{"results":{}}',
    "null-entry": '{"results":[null]}',
    "empty-entry": '{"results":[{}]}',
    "only-type": '{"results":[{"type":"document"}]}',
    "only-id": '{"results":[{"id":"a"}]}',
    "null-name": '{"results":[{"name":null}]}',
    "number-as-token": '{"results":[],"page":{"next_token":1}}',
    "list-as-page": '{"results":[],"page":[]}',
}
_FOUND = {
    "searchSubjects": ({"type": "user", "id": "ann"}, {"type": "user", "id": "ann"}),
    "searchResources": ({"type": "document", "id": "a"}, {"type": "document", "id": "a"}),
    "searchActions": ({"name": "read"}, "read"),
}


def cases(maker: Decisions) -> list[Json]:
    """Returns the cases of AuthZEN apart from those with all options, with none and with keys."""
    found = checks.every_call(maker, list(_CALLS.values()))
    found += checks.replies(maker, _CALLS["evaluation"], _NO_DECISION)
    in_list = {name: f'{{"evaluations":[{text}]}}' for name, text in _NO_DECISION.items()}
    one, many = _CALLS["evaluation"], _CALLS["evaluations"]
    found += checks.replies(maker, many, in_list, "entry")
    two = {"evaluations": [one.body] * 2}
    asked_twice = Decision(many.do, many.path, two, two, many.answer, many.ok)
    found += checks.replies(maker, asked_twice, _NO_EVALUATIONS, "two-questions")
    nothing = {"args": {"body": {"evaluations": []}}, "request": [], "reply": [], "ok": []}
    found.append(maker.case(many, "nothing-to-ask", **nothing))
    for name in _SEARCHES:
        found += checks.replies(maker, _CALLS[name], _NO_RESULTS)
        found += _pages(maker, name)
    region = {"region": "eu"}
    for name, row in _CALLS.items():
        sent = {**row.sent, "context": region}
        if name == "evaluations":
            sent = {"evaluations": [{**one.sent, "context": region}]}
        changed = Decision(row.do, row.path, row.body, sent, row.answer, row.ok)
        found.append(maker.case(changed, "context-of-the-client", client={"context": region}))
    return [*found, *_contexts(maker), *_nulls(maker), _subject(maker), *_refused(maker)]


def _contexts(maker: Decisions) -> list[Json]:
    """The context of the client and that of the call, and objects without an entry."""
    shared, own = {"region": "eu", "o": {"x": 1}}, {"o": {"y": 2}}
    both = {"context": {"region": "eu", "o": {"x": 1, "y": 2}}}
    found = []
    for name, row in _CALLS.items():
        empty: Json = {"properties": {}}
        body, sent = {**row.body, "context": own}, {**row.sent, **both}
        bare = {**row.body, "context": {}, "subject": {**row.body.get("subject", {}), **empty}}
        bare["resource"] = {**row.body.get("resource", {}), **empty}
        # A search has no properties for what it looks for.
        if name == "searchSubjects":
            bare["subject"] = row.body["subject"]
        if name == "searchResources":
            bare["resource"] = row.body["resource"]
        if name == "evaluations":
            one = row.body["evaluations"][0]
            body, sent = (
                {"evaluations": [{**one, "context": own}, one]},
                {"evaluations": [{**one, **both}, {**one, "context": shared}]},
            )
            answer = {"evaluations": [{"decision": True}] * 2}
            merged = Decision(row.do, row.path, body, sent, answer, answer["evaluations"])
        else:
            merged = Decision(row.do, row.path, body, sent, row.answer, row.ok)
            found.append(maker.case(row, "empty-properties-and-context", args={"body": bare}))
        found.append(maker.case(merged, "merged-contexts", client={"context": shared}))
    return found


def _nulls(maker: Decisions) -> list[Json]:
    """What can be missing in a reply can be null. A tenant that is no text is none."""
    subject, document = _FOUND["searchSubjects"][0], _FOUND["searchResources"][0]
    odd = {**document, "properties": {"tenant": {"key": "acme"}, "Tenant": "b", "size": 1}}
    table = {
        "evaluation": ("null-context", {"decision": True, "context": None}, {"decision": True}),
        "searchSubjects": (
            "null-properties-and-page",
            {"results": [{**subject, "properties": None}], "page": None},
            [subject],
        ),
        "searchResources": (
            "tenant-that-is-no-text",
            {"results": [odd]},
            [{**document, "properties": {"Tenant": "b", "size": 1}}],
        ),
    }
    return [
        maker.case(_CALLS[name], what, reply={"status": 200, "body": body}, ok=ok)
        for name, (what, body, ok) in table.items()
    ]


def _subject(maker: Decisions) -> Json:
    """Only a resource has its tenant among the properties. Of a subject, it is one of them."""
    found = [{**_FOUND["searchSubjects"][0], "properties": {"tenant": "acme", "level": 3}}]
    reply = {"status": 200, "body": {"results": found}}
    return maker.case(_CALLS["searchSubjects"], "property-tenant", reply=reply, ok=found)


def _pages(maker: Decisions, name: str) -> list[Json]:
    row = _CALLS[name]
    entry, result = _FOUND[name]
    first, other = (
        {"results": [entry], "page": {"next_token": token}} for token in ("t 1/é", "t 2")
    )
    again, then = ({**row.sent, "page": page["page"]} for page in (first, other))
    requests = [row.request(), row.request(again)]
    endless = {"kind": "unexpected_response", "status": 200}
    replies = [
        {"status": 200, "body": first},
        {"status": 200, "body": {"results": [entry], "page": {"next_token": None}}},
    ]
    return [
        maker.case(row, "two-pages", request=requests, reply=replies, ok=[result, result]),
        maker.fails(
            row,
            "same-token-again",
            {
                "request": requests,
                "reply": [{"status": 200, "body": first}] * 2,
                "fail": endless,
            },
        ),
        maker.fails(
            row,
            "token-of-an-earlier-page",
            {
                "request": [*requests, row.request(then)],
                "reply": [{"status": 200, "body": page} for page in (first, other, first)],
                "fail": endless,
            },
        ),
        maker.fails(
            row,
            "error-on-the-second-page",
            {
                "request": requests,
                "reply": [{"status": 200, "body": first}, {"status": 403, "body": {}}],
                "fail": {"kind": "forbidden", "status": 403},
            },
        ),
    ]


def _refused(maker: Decisions) -> list[Json]:
    subject, document = {"type": "user", "id": "john"}, {"type": "document", "id": "budget"}
    read = {"name": "read"}
    good = {"subject": subject, "action": read, "resource": document}
    anyone, anything = {"type": "user"}, {"type": "document"}
    no_action = {"subject": subject, "resource": document}
    blank = {"name": " "}
    bad: list[tuple[str, str, Any]] = [
        ("evaluation", "blank-subject-type", {**good, "subject": {**subject, "type": ""}}),
        ("evaluation", "blank-subject", {**good, "subject": {**subject, "id": " "}}),
        ("evaluation", "blank-type", {**good, "resource": {**document, "type": ""}}),
        ("evaluation", "blank-resource", {**good, "resource": {**document, "id": ""}}),
        ("evaluation", "object-as-type", {**good, "resource": {"type": "document:budget"}}),
        ("evaluation", "blank-action", {**good, "action": blank}),
        ("evaluation", "blank-tenant", {**good, "resource": {**document, **_tenant(" ")}}),
        ("evaluations", "one-blank-action", {"evaluations": [good, {**good, "action": blank}]}),
        ("searchSubjects", "blank-type", {**good, "subject": {"type": " "}}),
        ("searchSubjects", "blank-action", {**good, "subject": anyone, "action": blank}),
        ("searchResources", "blank-action", {**good, "resource": anything, "action": blank}),
        ("searchResources", "blank-type", {**good, "resource": {"type": " "}}),
        ("searchResources", "object-as-type", {**good, "resource": {"type": "document:budget"}}),
        ("searchActions", "blank-subject", {**no_action, "subject": {**subject, "id": ""}}),
    ]
    found = [maker.refuses(_CALLS[name], what, body) for name, what, body in bad]
    invalid = {**good, "context": {"a": {"$bytes": "Zmlu7aCA"}}}
    skip = {"may_skip": ["valid_text"]}
    found.append(maker.refuses(_CALLS["evaluation"], "invalid-text-in-context", invalid, **skip))
    return found


def _tenant(key: str) -> Json:
    return {"properties": {"tenant": key}}
