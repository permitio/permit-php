"""Checks every wire case against the IR: its call, its requests, its replies and its result."""

from datetime import datetime
from typing import Any

from permit_cases import files, marks, targets
from permit_cases.catalogue import reply_defaults
from permit_cases.kinds import Kinds
from permit_specs.jsontext import Json

CLIENT_KEYS = {
    "api_key",
    "api_timeout_ms",
    "api_url",
    "context",
    "default_tenant",
    "facts_via_pdp",
    "log",
    "pdp_timeout_ms",
    "pdp_url",
    "retry",
    "scope",
    "timeout_ms",
    "wait_for_sync",
}
DERIVE_KEYS = {"scope", "timeout_ms", "wait_for_sync"}
STATUS_KINDS = {
    401: "unauthorized",
    403: "forbidden",
    404: "not_found",
    409: "conflict",
    422: "validation",
    429: "rate_limited",
}
KINDS = {
    *STATUS_KINDS.values(),
    "api",
    "connection",
    "invalid_argument",
    "invalid_config",
    "server",
    "timeout",
    "unexpected_response",
}
FAIL_KEYS = {"code", "details", "kind", "request_id", "says", "status"}
LOOKUP = {"server": "api", "method": "GET", "target": "/v2/api-key/scope"}
# Fields that no model has. An SDK has to skip them.
_LATER = {"a_later_field", "added"}
_NOT_READ = {*_LATER, "debug", "query", "result"}
# The spec has seconds here, and a case has a moment, as an SDK takes one.
_MOMENTS = {"timestamp_from", "timestamp_to"}
# The reply has one text, and the result a list with it.
_CHANGED_BY_THE_SDK = {"environments.get/one-audience"}
_HELPERS = {
    "permit.filterObjects": "permit.bulkCheck",
    "users.getAssignedRoles": "roleAssignments.list",
}
_WAIT_HEADERS = {"X-Wait-Timeout", "X-Timeout-Policy"}


class Validator:
    """Knows the operations of the IR, and finds each case that does not fit them."""

    def __init__(self, ir: Json) -> None:
        self._kinds = Kinds(ir["models"])
        self._defaults = reply_defaults(ir)
        self._routes = {row["operation"]: row["id"] for row in ir["container_routes"]}
        self.operations = {f"{op['service']}.{op['method']}": op for op in ir["operations"]}

    def problems(self, contents: dict[str, Json]) -> list[str]:
        """Returns every problem of all files. Each names the file and the case."""
        found = []
        seen: set[str] = set()
        for name, content in contents.items():
            found += [f"{name}: {problem}" for problem in self._head(content)]
            for case in content["cases"]:
                problems = self.case(case)
                if case["id"] in seen:
                    problems.append("another case has the same ID.")
                seen.add(case["id"])
                found += [f"{name}: {case['id']}: {problem}" for problem in problems]
        return found

    def case(self, case: Json) -> list[str]:
        """Returns every problem of one case."""
        found = self._form(case)
        op = self.operation(case)
        if found or op is None:
            return [*found, *([] if op else [f"there is no method {case.get('do')}."])]
        requests = files.one_or_many(case["request"])
        sent = [request for request in requests if request != LOOKUP]
        for number, request in enumerate(sent, start=1):
            problems = self._request(case, op, request)
            found += [f"request {number}: {problem}" for problem in problems]
        found += self._names(case, op)
        if sent:
            found += self._arguments(op, case)
        return found + (self._result(case, op) if "ok" in case else _failure(case))

    def operation(self, case: Json) -> Json | None:
        """Returns the operation of a case. A helper uses the one of another method."""
        name = case.get("do", "")
        return self.operations.get(_HELPERS.get(name, name))

    def _head(self, content: Json) -> list[str]:
        if tuple(content) != files.FILE_KEYS or content["format"] != files.FORMAT:
            return ["the file has another form."]
        found = []
        if not marks.same(content["defaults"], self._defaults):
            found.append("the defaults are not those of the IR.")
        if content["secrets"] != files.SECRETS:
            found.append("the secrets are not the ones of the kit.")
        used = {reason for case in content["cases"] for reason in case.get("may_skip", [])}
        if used != content["reasons"].keys():
            found.append(f"the reasons are not those that its cases use: {sorted(used)}.")
        return found

    def _form(self, case: Json) -> list[str]:
        found: list[str] = [
            f"it has no {name}." for name in files.REQUIRED_KEYS if name not in case
        ]
        found += [
            f"it has an unknown field {name}." for name in case if name not in files.CASE_KEYS
        ]
        if ("ok" in case) == ("fail" in case):
            found.append("it needs either ok or fail.")
        if found:
            return found
        if not case["id"].startswith(f"{case['do']}/"):
            found.append(f"its ID does not start with {case['do']}/.")
        if _has_large_number(case):
            found.append("a whole number above 2^53 - 1 needs the mark $int.")
        unknown = case.get("client", {}).keys() - CLIENT_KEYS
        unknown |= case.get("derive", {}).keys() - DERIVE_KEYS
        found += [f"there is no setting {name}." for name in sorted(unknown)]
        replies = files.one_or_many(case["reply"])
        requests = files.one_or_many(case["request"])
        if len(replies) != len(requests):
            found.append(f"it has {len(requests)} requests and {len(replies)} replies.")
        found += [
            f"the reply {reply} has another form." for reply in replies if not _is_reply(reply)
        ]
        return found

    def _names(self, case: Json, op: Json) -> list[str]:
        """Checks the ID of the operation, and that the method can read all pages."""
        found = []
        if "take" in case and not (op["paging"] and op["paging"]["iterator"]):
            found.append("the method has no iterator.")
        through = _through_pdp(case, op)
        route = self._routes.get(case["do"], self._routes[None]) if through else op["id"]
        if case["operation"] != route:
            found.append(f"the operation is {route}, and not {case['operation']}.")
        return found

    def _request(self, case: Json, op: Json, request: Json) -> list[str]:
        through = _through_pdp(case, op)
        server = "pdp" if through else op["server"]
        found = []
        if (request["server"], request["method"]) != (server, op["http_method"]):
            found.append(f"it should be {op['http_method']} to the {server}.")
        path, pairs = targets.split(request["target"])
        keys = targets.keys_in(path, op["container_path"] if through else op["path"])
        if keys is None:
            return [*found, f"the path {path} is not the one of the operation."]
        found += [
            f"the key {name} is {keys[name]!r}, and not {key!r}."
            for name, key in _keys(case, op).items()
            if keys.get(name, key) != key
        ]
        found += self._query(case, op, pairs)
        found += _headers(case, op, request, through=through)
        return found + self._body(case, op, request)

    def _query(self, case: Json, op: Json, pairs: list[tuple[str, str]]) -> list[str]:
        rows = {row["name"]: row for row in op["query"]}
        sent: dict[str, list[str]] = {}
        for name, value in pairs:
            sent.setdefault(targets.decode(name), []).append(targets.decode(value))
        found = []
        for name, values in sent.items():
            row = rows.get("attr_*" if name.startswith("attr_") else name)
            if row is None:
                found.append(f"the operation has no parameter {name}.")
            elif len(values) > 1 and not row["repeated"]:
                found.append(f"the parameter {name} comes more than once.")
        found += [
            f"the parameter {name} is missing."
            for name, row in rows.items()
            if row["send"] == "always" and name not in sent
        ]
        ignored = ("page", "per_page") if "take" in case else ()
        for name, value in case["args"].get("query", {}).items():
            row = rows.get("attr_*" if name.startswith("attr_") else name)
            if row and name not in ignored:
                wanted = _texts(row, value)
                if wanted is not None and sent.get(name, []) != wanted:
                    found.append(f"the parameter {name} is {sent.get(name)}, and not {wanted}.")
        return found

    def _body(self, case: Json, op: Json, request: Json) -> list[str]:
        if not op["body"]:
            return ["the operation has no body."] if "body" in request else []
        if "body" not in request:
            return ["the body is missing."]
        body, kind = request["body"], op["body"]["type"]
        if op["body"]["form"] == "wrapped_list":
            if not isinstance(body, dict) or [*body] != [op["body"]["field"]]:
                return [f"the body has more or less than {op['body']['field']}."]
            body = body[op["body"]["field"]]
        found = self._kinds.problems(kind, body, "the body")
        if op["server"] == "api" and not _holds(body, case["args"].get("body")):
            found.append("the body is not what the caller gives.")
        return found

    def _arguments(self, op: Json, case: Json) -> list[str]:
        """Checks the arguments of a call that sends something. Others can be wrong on purpose."""
        args = case["args"]
        found = [
            f"there is no argument {n}."
            for n in args
            if n not in ("path", "query", "body", "token")
        ]
        wanted = {row["key"] for row in op["arguments"] if row["in"] == "path"}
        if args.get("path", {}).keys() != wanted:
            found.append(f"the keys of the path are {sorted(wanted)}.")
        rows = {row["name"]: row for row in op["query"]}
        for name, value in args.get("query", {}).items():
            row = rows.get("attr_*" if name.startswith("attr_") else name)
            if row is None:
                found.append(f"there is no filter {name}.")
                continue
            for one in value if row["repeated"] and isinstance(value, list) else [value]:
                kind = {"kind": "date-time"} if name in _MOMENTS else row["type"]
                if row["name"] != "attr_*":
                    found += self._kinds.problems(kind, one, f"the filter {name}", given=True)
        if ("token" in args) != any(row["in"] == "header" for row in op["arguments"]):
            found.append("the token is missing, or there should be none.")
        if case["do"] in _HELPERS:
            return found
        if ("body" in args) != bool(op["body"]):
            return [*found, "the body is missing, or there should be none."]
        if "body" in args:
            found += self._kinds.problems(op["body"]["type"], args["body"], "args.body", given=True)
        return found

    def _result(self, case: Json, op: Json) -> list[str]:
        """Checks the last reply and the result of a call that succeeds."""
        replies = [reply for reply in files.one_or_many(case["reply"]) if isinstance(reply, dict)]
        if not replies:
            return []
        if op["http_method"] == "DELETE" and replies[-1].get("status") == 404:
            return [] if case["ok"] is None else ["a delete has no result."]
        body = replies[-1].get("body")
        found = self._reply(op, replies[-1], body)
        return found or self._ok(case, op, body)

    def _reply(self, op: Json, reply: Json, body: Any) -> list[str]:
        shape = op["reply"]
        found = []
        if reply.get("status") not in shape["statuses"]:
            found.append(f"the status is one of {shape['statuses']}.")
        if shape["form"] == "none":
            return found
        plain = "list" if isinstance(body, list) else "object"
        allowed = {"page": "object"}.get(shape["shapes"][0], shape["shapes"][0])
        if len(shape["shapes"]) == 1 and plain != allowed:
            found.append(f"the reply is no {allowed}.")
        known = _known(body, _LATER if op["server"] == "api" else _NOT_READ)
        return found + self._kinds.problems(shape["type"], known, "the reply")

    def _ok(self, case: Json, op: Json, body: Any) -> list[str]:
        ok, shape = case["ok"], op["reply"]
        if "take" in case:
            return self._kinds.problems({**shape["result"], "kind": "list"}, ok, "ok")
        match case["do"]:
            case "permit.filterObjects":
                objects = case["args"]["body"]["objects"]
                return [] if all(one in objects for one in ok) else ["ok has another object."]
            case "permit.getScope":
                return [] if ok.keys() == {"project", "environment"} else ["ok is no scope."]
            case "users.sync":
                ok = ok["user"]
        if shape["form"] == "none":
            return [] if ok is None else ["the method has no result."]
        if shape["form"] == "page":
            data = body["data"] if isinstance(body, dict) else body
            counts = {name: ok.get(name) for name in ("total_count", "page_count")}
            sent = {name: body.get(name) if isinstance(body, dict) else None for name in counts}
            return (
                [] if counts == sent and len(data) == len(ok["items"]) else ["ok is another page."]
            )
        found = self._kinds.problems(shape["result"], ok, "ok")
        whole = op["server"] == "api" and shape["form"] == "one" and not shape["field"]
        same = marks.same_result(ok, _known(body, _LATER), self._defaults)
        if whole and not same and case["id"] not in _CHANGED_BY_THE_SDK:
            found.append("ok is not what the reply says.")
        return found


def _has_large_number(value: Any) -> bool:
    if isinstance(value, dict):
        value = list(value.values())
    if isinstance(value, list):
        return any(map(_has_large_number, value))
    return isinstance(value, int) and abs(value) > marks.LARGEST_PLAIN


def _is_reply(reply: Any) -> bool:
    if reply in ("drop", "cut"):
        return True
    if not isinstance(reply, dict):
        return False
    if reply.keys() == {"stall_ms"}:
        return True
    known = reply.keys() <= {"status", "headers", "body", "text"} and "status" in reply
    return known and not {"body", "text"} <= reply.keys()


def _failure(case: Json) -> list[str]:
    failure = case["fail"]
    kinds = files.one_or_many(failure.get("kind"))
    found = [f"there is no failure {kind}." for kind in kinds if kind not in KINDS]
    found += [f"a failure has no {name}." for name in failure if name not in FAIL_KEYS]
    replies = files.one_or_many(case["reply"])
    if {"invalid_argument", "invalid_config"} & {*kinds}:
        sent = [r for r in files.one_or_many(case["request"]) if r != LOOKUP]
        return [*found, *(["it sends something."] if sent else [])]
    if "status" not in failure:
        return found
    last = replies[-1]
    status = last.get("status") if isinstance(last, dict) else None
    if status != failure["status"]:
        found.append(f"the last reply has the status {status}, and not {failure['status']}.")
    if "unexpected_response" in kinds:
        return found
    kind = STATUS_KINDS.get(failure["status"], "server" if failure["status"] >= 500 else "api")
    return found if kind in kinds else [*found, f"{failure['status']} means {kind}."]


def _through_pdp(case: Json, op: Json) -> bool:
    through = case.get("client", {}).get("facts_via_pdp", False)
    return through and op["container_path"] is not None and case["do"] not in _HELPERS


def _keys(case: Json, op: Json) -> dict[str, str]:
    """Returns the keys that belong in the path."""
    args = case["args"]
    scope = case.get("derive", {}).get("scope") or case.get("client", {}).get("scope") or {}
    ids = {"proj_id": scope.get("project"), "env_id": scope.get("environment")}
    keys = {name: value for name, value in ids.items() if value}
    keys |= args.get("path", {})
    for row in op["path_parameters"]:
        if row["source"] == "body":
            keys[row["name"]] = args["body"][row["field"]]
    return keys


def _headers(case: Json, op: Json, request: Json, *, through: bool) -> list[str]:
    allowed = {row["name"] for row in op["headers"]}
    if through and op["waits_for_sync"]:
        allowed |= _WAIT_HEADERS
    headers = request.get("headers", {}).keys()
    found = [f"the operation has no header {name}." for name in headers if name not in allowed]
    waits = "wait_for_sync" in {**case.get("client", {}), **case.get("derive", {})}
    if through and op["waits_for_sync"] and waits != ("X-Wait-Timeout" in headers):
        found.append("the header X-Wait-Timeout does not fit the settings.")
    return found


def _texts(row: Json, value: Any) -> list[str] | None:
    """Returns what a filter sends, or None if only the case says it."""
    if row["send"] == "if_true" and value is False:
        return []
    if row["send"] == "if_not_zero" and value == 0:
        return []
    values = value if row["repeated"] and isinstance(value, list) else [value]
    if any(isinstance(one, dict) for one in values):
        return None
    return [_text(row, one) for one in values]


def _text(row: Json, value: Any) -> str:
    if isinstance(value, bool):
        return "true" if value else "false"
    if row["name"] in _MOMENTS:
        return str(int(datetime.fromisoformat(value).timestamp()))
    return str(value)


def _holds(sent: Any, given: Any) -> bool:
    """True if the body has all that the caller gives, and more only as null."""
    if isinstance(given, list) and isinstance(sent, list):
        return len(sent) == len(given) and all(map(_holds, sent, given))
    if isinstance(given, dict) and isinstance(sent, dict):
        extra = [sent[name] for name in sent if name not in given]
        return all(value is None for value in extra) and all(
            name in sent and _holds(sent[name], value) for name, value in given.items()
        )
    return marks.same(marks.resolve(sent), marks.resolve(given))


def _known(value: Any, ignored: set[str]) -> Any:
    if isinstance(value, list):
        return [_known(one, ignored) for one in value]
    if isinstance(value, dict):
        return {name: _known(one, ignored) for name, one in value.items() if name not in ignored}
    return value
