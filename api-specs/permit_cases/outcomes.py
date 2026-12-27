"""What the replies of a case mean: which are answered by another request, and how the call ends."""

import re
from collections.abc import Callable
from dataclasses import dataclass
from typing import Any

from permit_cases import files, marks, sends
from permit_specs.jsontext import Json

LOOKUP = {"server": "api", "method": "GET", "target": "/v2/api-key/scope"}
STATUS_KINDS = {
    401: "unauthorized",
    403: "forbidden",
    404: "not_found",
    409: "conflict",
    422: "validation",
    429: "rate_limited",
}
LOST = ("drop", "cut")
_AGAIN = {
    "never": frozenset[int](),
    "if_refused": frozenset({429}),
    "if_failed": frozenset({429, 500, 502, 503, 504}),
    "if_failed_or_conflict": frozenset({409, 429, 500, 502, 503, 504}),
}
_NO_MEMBER = "No such user found under tenant"
_LONGEST_WAIT = 60
_DEFAULT_TIMEOUT = 30_000
# The searches of AuthZEN, and what they return of one result.
_SEARCHES: dict[str, Callable[[Json], Any]] = {
    "authZen.searchSubjects": lambda found: found,
    "authZen.searchResources": lambda found: _without_tenant(found),
    "authZen.searchActions": lambda found: found["name"],
}
_NEEDS_AN_ID = "authZen.searchResources"
_NO_JSON = object()


class Failure(Exception):
    """How a call fails: the kind of the error, and the status of the reply if there was one."""

    def __init__(self, kind: str, status: int | None = None) -> None:
        super().__init__(f"{kind} {status}")
        self.kind, self.status = kind, status


class WrongSteps(Exception):
    """The requests of a case are not the ones that a client sends for its replies."""


@dataclass(frozen=True)
class Step:
    """One request of a case, and what is known when it is sent."""

    request: Json
    page: int | None = None
    token: str | None = None


class Outcome:
    """Plays the replies of a case by the rules of the README.

    `steps` has the requests that a client sends, without the lookups of the scope. `value` is what
    it returns, unless `failure` says how it fails. `left` counts the replies that nobody reads.
    """

    def __init__(self, case: Json, op: Json, fits: Callable[[Any], bool]) -> None:
        self.steps: list[Step] = []
        self.failure: Failure | None = None
        self.value: Any = None
        self._case, self._op, self._fits = case, op, fits
        self._exchanges = list(
            zip(files.one_or_many(case["request"]), files.one_or_many(case["reply"]), strict=True)
        )
        self._knows_scope = not sends.looks_up(case, op)
        for _ in range(case.get("repeat", 1)):
            try:
                self.value, self.failure = self._result(), None
            except Failure as failure:
                self.failure = failure
        self.left = len(self._exchanges)

    def _result(self) -> Any:
        if not self._knows_scope:
            self._look_up()
        if "take" in self._case:
            return self._pages(self._case["take"])
        if self._case["do"] in _SEARCHES:
            return self._search(_SEARCHES[self._case["do"]])
        reply = self._send()
        return None if self._op["reply"]["form"] == "none" else self._read(reply)

    def _look_up(self) -> None:
        if not self._exchanges or not marks.same(self._exchanges[0][0], LOOKUP):
            raise WrongSteps("the client asks for the scope of its API key first.")
        reply = self._exchange(LOOKUP, "if_failed")
        found = _body(reply)
        if not isinstance(found, dict) or "organization_id" not in found:
            raise Failure("unexpected_response", reply["status"])
        ids = [found.get(name) for name in ("project_id", "environment_id")]
        if any(not isinstance(one, str | None) for one in ids):
            raise Failure("unexpected_response", reply["status"])
        if None in ids:
            raise Failure("invalid_argument")
        self._knows_scope = True

    def _pages(self, take: int | None) -> list[Any]:
        found: list[Any] = []
        page, before, same = self._case["args"].get("query", {}).get("page", 1), None, 0
        while take is None or len(found) < take:
            items = self._read(self._send(page=page))["items"]
            same = same + 1 if items == before else 0
            if not items or same == 2:
                break
            found += [] if same else items
            page, before = page + 1, items
        return found[:take]

    def _search(self, result: Callable[[Json], Any]) -> list[Any]:
        found: list[Any] = []
        seen: set[str] = set()
        token = None
        while True:
            reply = self._send(token=token)
            body = self._fitting(reply)
            if self._case["do"] == _NEEDS_AN_ID and any(
                not one.get("id") for one in body["results"]
            ):
                raise Failure("unexpected_response", reply["status"])
            found += [result(one) for one in body["results"]]
            token = (body.get("page") or {}).get("next_token")
            if not token:
                return found
            if token in seen:
                raise Failure("unexpected_response", reply["status"])
            seen.add(token)

    def _read(self, reply: Json) -> Any:
        """Returns what a successful reply says, or fails if it is no answer to the call."""
        value = _value(self._case, self._op, reply, self._fitting(reply))
        if value is None:
            raise Failure("unexpected_response", reply["status"])
        return value[0]

    def _fitting(self, reply: Json) -> Any:
        """Returns the body of a reply, or fails if it does not have the type of the IR."""
        body = _body(reply)
        if body is _NO_JSON or not self._fits(body):
            raise Failure("unexpected_response", reply["status"])
        return body

    def _send(self, page: int | None = None, token: str | None = None) -> Json:
        """Makes one call, for this page. Returns a successful reply."""
        if not self._exchanges:
            raise WrongSteps("it needs another request, for the next page.")
        request = self._exchanges[0][0]
        rule = self._op["resend"]["rule"]
        for row in self._op["resend"]["exceptions"]:
            body = request.get("body")
            if isinstance(body, dict) and body.get(row["field"]) == row["value"]:
                rule = row["rule"]
        left = [one for one, _ in self._exchanges]
        try:
            return self._exchange(request, rule)
        finally:
            sent = left[: len(left) - len(self._exchanges)]
            self.steps += [Step(one, page, token) for one in sent]

    def _exchange(self, first: Json, rule: str) -> Json:
        """Sends one request until a reply ends it. Returns a successful reply."""
        retry = self._case.get("client", {}).get("retry", {"attempts": 4})
        left = retry["attempts"] if retry else 1
        unclear = False
        while True:
            if not self._exchanges:
                raise WrongSteps("the client sends the last request again.")
            request, reply = self._exchanges.pop(0)
            left -= 1
            if not marks.same(request, first):
                raise WrongSteps("the client sends the same request again after a failure.")
            failure = _failure(reply, self._timeout())
            if failure is None:
                return reply
            if unclear and failure.status == 404 and _is_gone(request, reply):
                return {"status": 204}
            if left == 0 or not _again(rule, failure, unclear=unclear) or self._is_late(reply):
                raise failure
            unclear = unclear or failure.status is None or failure.status >= 500

    def _is_late(self, reply: Any) -> bool:
        """Whether the server asks for a longer wait than the client accepts."""
        text = reply.get("headers", {}).get("Retry-After", "") if isinstance(reply, dict) else ""
        if not re.fullmatch(r"\d{1,9}", text):
            return False
        return int(text) > _LONGEST_WAIT or int(text) * 1000 > self._timeout()

    def _timeout(self) -> int:
        """Returns the timeout of the call in milliseconds.

        A fact has the one of the calls to the API, also on its way through the PDP.
        """
        derived = self._case.get("derive", {}).get("timeout_ms")
        client = self._case.get("client", {})
        own = client.get(f"{self._op['server']}_timeout_ms")
        return derived or own or client.get("timeout_ms", _DEFAULT_TIMEOUT)


def _failure(reply: Any, timeout: int) -> Failure | None:
    if reply in LOST:
        return Failure("connection")
    if "stall_ms" in reply:
        return Failure("timeout" if reply["stall_ms"] > timeout else "connection")
    status = reply["status"]
    if status < 300:
        return None
    if status < 400:
        return Failure("unexpected_response", status)
    return Failure(STATUS_KINDS.get(status, "server" if status >= 500 else "api"), status)


def _again(rule: str, failure: Failure, *, unclear: bool) -> bool:
    if failure.kind == "connection":
        return 503 in _AGAIN[rule]
    if failure.status == 409 and rule == "if_failed":
        return unclear
    return failure.status in _AGAIN[rule]


def _is_gone(request: Json, reply: Json) -> bool:
    """Whether a 404 says that an earlier attempt has deleted the object."""
    body = _body(reply)
    if request["method"] != "DELETE" or "body" in request or not isinstance(body, dict):
        return False
    text = body.get("message", body.get("detail"))
    no_member = isinstance(text, str) and text.startswith(_NO_MEMBER)
    return body.get("error_code", "NOT_FOUND" if no_member else None) == "NOT_FOUND"


def _body(reply: Json) -> Any:
    """Returns the value of a body with every number exact, or a value of its own for no JSON."""
    if "body" in reply:
        return marks.resolve(reply["body"])
    try:
        return marks.parse(marks.resolve(reply.get("text", "")))
    except ValueError:
        return _NO_JSON


def _value(case: Json, op: Json, reply: Json, body: Any) -> tuple[Any] | None:
    """Returns the result in a tuple, or None if the body does not fit the arguments."""
    asked = case["args"].get("body")
    match case["do"]:
        case "permit.check" | "permit.checkUrl":
            return (body["allow"],)
        case "permit.bulkCheck" | "permit.filterObjects":
            objects = asked["objects"] if isinstance(asked, dict) else [None] * len(asked)
            answers = [one["allow"] for one in body["allow"]]
            if len(answers) != len(objects):
                return None
            if case["do"] == "permit.bulkCheck":
                return (answers,)
            return ([one for one, allowed in zip(objects, answers, strict=True) if allowed],)
        case "permit.checkInAllTenants":
            return ([one["tenant"] for one in body["allowed_tenants"] if one["allow"]],)
        case "permit.getAuthorizedUsers":
            return ({**body, "users": {name: v for name, v in body["users"].items() if v}},)
        case "permit.getScope":
            ids = {"project": "project_id", "environment": "environment_id"}
            return ({name: body.get(field) for name, field in ids.items()},)
        case "authZen.evaluations":
            found = body["evaluations"]
            return (found,) if len(found) == len(asked["evaluations"]) else None
        case "users.sync":
            return ({"user": body, "created": reply["status"] == 201},)
    if op["reply"]["form"] == "page":
        return ({"items": body} if isinstance(body, list) else _page(body),)
    if op["reply"]["field"]:
        found = body[op["reply"]["field"]]
        return (found["data"] if isinstance(found, dict) else found,)
    return (body,)


def _page(body: Json) -> Json:
    return {"items": body["data"], **{n: body.get(n) for n in ("total_count", "page_count")}}


def _without_tenant(found: Json) -> Json:
    properties = found.get("properties") or {}
    return {**found, "properties": {n: v for n, v in properties.items() if n != "tenant"}}
