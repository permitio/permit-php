"""Errors: which kind each status is, and what the SDK reads from the body."""

from typing import Any

from permit_cases.calls import REQUIRED, SCOPE, Calls, vary
from permit_specs.jsontext import Json

_KINDS = {
    400: "api",
    401: "unauthorized",
    402: "api",
    403: "forbidden",
    404: "not_found",
    405: "api",
    408: "api",
    409: "conflict",
    410: "api",
    413: "api",
    422: "validation",
    424: "api",
    429: "rate_limited",
    451: "api",
    500: "server",
    501: "server",
    502: "server",
    503: "server",
    504: "server",
    520: "server",
}
_ONCE = {"client": {"scope": SCOPE, "retry": False}}
_REPORT = {
    "code": "UNDECLARED_REFERENCE",
    "message": "no such attribute",
    "reference": "subject.agee",
    "surface": None,
}
_SENT = "sent-by-the-caller"
# Where the fields that the server refused can be: in one of two objects, under three names.
_OBJECTS = {"detail": "detail", "information": "additional_info"}
# By the name in the ID of the case.
_LISTS = {"errors": "errors", "error-entries": "error", "reports": "reports"}
# Bodies that hold no error of the API. The SDK must not show them.
_UNKNOWN = {
    "html": "<html>private-text</html>",
    "text": "private-text",
    "null": "null",
    "list": '["private-text"]',
    "quoted-text": '"private-text"',
    "cut": '{"message":"private-text"',
    "single-quotes": "{message: 'private-text'}",
    "object-as-message": '{"message":{"a":"private-text"}}',
    "unknown-details": '{"detail":[null,1,"private-text",{"loc":"private-text"}]}',
}


def cases(maker: Calls) -> list[Json]:
    """Returns the cases of the file errors.json."""
    get = {**maker.case("users.get", REQUIRED), **_ONCE}
    found = [
        _fails(get, f"status-{status}", {"status": status, "body": {}}, {"kind": kind})
        for status, kind in _KINDS.items()
    ]
    found += [
        _fails(get, f"redirect-{status}", _redirect(status), {"kind": "unexpected_response"})
        for status in (301, 302, 303, 307, 308)
    ]
    found += [_fails(get, f"body-{name}", *row) for name, row in _bodies().items()]
    found += [_fails(get, f"body-{name}", *row) for name, row in _refused_fields().items()]
    found += [_unknown(get, name, text) for name, text in _UNKNOWN.items()]
    found += [{**_fails(get, f"body-{name}", *row), "hides": [_SENT]} for name, row in _echoes()]
    closed = {**get, "client": {**get["client"], "api_url": "http://127.0.0.1:1"}}
    found.append(
        vary(
            closed,
            "no-server",
            request=[],
            reply=[],
            fail={"kind": "connection", "says": ["get_user"]},
        )
    )
    return found


def _fails(case: Json, what: str, reply: Json, failure: Json) -> Json:
    """Returns a case whose failure has the status of the reply and names the operation."""
    says = ["get_user", *failure.get("says", [])]
    return vary(case, what, reply=reply, fail={"status": reply["status"], **failure, "says": says})


def _redirect(status: int) -> Json:
    headers = {"Location": "http://127.0.0.1:1/elsewhere"}
    return {"status": status, "headers": headers, "body": {}}


def _unknown(case: Json, name: str, text: str) -> Json:
    reply = {"status": 400, "text": text}
    return {
        **_fails(case, f"body-{name}", reply, {"kind": "api", "code": None}),
        "hides": ["private-text"],
    }


def _echoes() -> list[tuple[str, tuple[Json, Json]]]:
    """Returns error replies that repeat what the caller sent, which the SDK does not show."""
    entry = {"loc": ["body", "email"], "msg": "not valid", "type": "value_error", "input": _SENT}
    named = {"error-0": {"message": "too long", "location": ["conditions"], "input": _SENT}}
    detail = {"error": "It is built in", "token": _SENT}
    return [
        (
            "input-of-a-field",
            (
                {"status": 422, "body": {"detail": [entry]}},
                {"kind": "validation", "says": ["body.email", "not valid"]},
            ),
        ),
        (
            "input-of-a-named-field",
            (
                {"status": 400, "body": {"detail": {"errors": named}}},
                {"kind": "api", "says": ["conditions", "too long"]},
            ),
        ),
        (
            "token-in-detail",
            (
                {"status": 403, "body": {"detail": detail}},
                {"kind": "forbidden", "says": ["It is built in"]},
            ),
        ),
    ]


def _bodies() -> dict[str, tuple[Json, Json]]:
    complete = {
        "id": "request-1",
        "title": "The title",
        "error_code": "INVALID_INPUT",
        "message": "What is wrong",
        "support_link": "https://example.com/support",
        "additional_info": {"reports": [_REPORT], "n": {"$int": "9007199254740993"}},
    }
    known = {"kind": "validation", "code": "INVALID_INPUT", "request_id": "request-1"}
    says = ["What is wrong", _REPORT["reference"], _REPORT["message"]]
    information = {"details": complete["additional_info"], "says": says}
    fields = [
        {"loc": ["body", 0, "email"], "msg": "not valid", "type": "value_error"},
        {"loc": ["body", "key"], "msg": "too long", "type": "value_error"},
    ]
    detail = ["body.0.email", "not valid", "body.key", "too long"]
    header = {"X-Request-ID": "request-2"}

    def reply(status: int, body: Any, headers: Json | None = None) -> Json:
        return {"status": status, **({"headers": headers} if headers else {}), "body": body}

    return {
        "complete": (reply(422, complete), {**known, **information}),
        "without-information": (
            reply(
                409, {"id": "request-1", "error_code": "DUPLICATE_ENTITY", "message": "It exists"}
            ),
            {
                "kind": "conflict",
                "code": "DUPLICATE_ENTITY",
                "details": None,
                "says": ["It exists"],
            },
        ),
        "only-a-title": (
            reply(400, {"title": "The title"}),
            {"kind": "api", "says": ["The title"]},
        ),
        "request-id-in-a-header": (
            reply(400, {}, header),
            {"kind": "api", "request_id": "request-2"},
        ),
        "request-id-in-both": (
            reply(400, {"id": "request-1"}, header),
            {"kind": "api", "request_id": "request-1"},
        ),
        "text-as-detail": (
            reply(403, {"detail": "You may not"}),
            {"kind": "forbidden", "code": None, "says": ["You may not"]},
        ),
        "fields-as-detail": (
            reply(422, {"detail": fields}),
            {"kind": "validation", "says": detail},
        ),
        "error-in-detail": (
            reply(403, {"detail": {"error": "It is built in"}}),
            {"kind": "forbidden", "says": ["It is built in"]},
        ),
    }


def _refused_fields() -> dict[str, tuple[Json, Json]]:
    """Returns each place of the refused fields, as an object with names and as a list.

    Each place has another of the keys that an entry can have.
    """
    entries = {
        "errors": {"location": ["conditions", 0, "a"], "message": "Field required"},
        "error": {"loc": ["conditions", 0, "a"], "msg": "Field required"},
        "reports": {"reference": "conditions.0.a", "message": "Field required"},
    }
    failure = {"kind": "api", "says": ["conditions.0.a", "Field required"]}
    found = {}
    for where, field in _OBJECTS.items():
        for what, name in _LISTS.items():
            for form, value in {
                "": {"error-0": entries[name]},
                "-as-list": [entries[name]],
            }.items():
                reply = {"status": 400, "body": {field: {name: value}}}
                found[f"{what}-in-{where}{form}"] = (reply, failure)
    return found
