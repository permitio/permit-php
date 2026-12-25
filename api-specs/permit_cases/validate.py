"""Checks every wire case against the IR: its call, its requests, its replies and its result."""

from typing import Any

from permit_cases import files, marks, sends, targets
from permit_cases.catalogue import reply_defaults
from permit_cases.examples import Examples
from permit_cases.kinds import Kinds, refused
from permit_cases.outcomes import LOOKUP, Failure, Outcome, Step, WrongSteps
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
FAIL_KEYS = {"code", "details", "kind", "request_id", "says", "status"}
# Fields that no model has. An SDK has to skip them.
_LATER = {"a_later_field", "added"}
_NOT_READ = {*_LATER, "debug", "query", "result"}
# A reply has one text or several, and the result always a list.
_ONE_OR_SEVERAL = {"audience", "issuer"}
_HELPERS = {
    "permit.filterObjects": "permit.bulkCheck",
    "users.getAssignedRoles": "roleAssignments.list",
}
# A port that nothing listens on.
_CLOSED = "http://127.0.0.1:1"


class Validator:
    """Knows the operations of the IR, and finds each case that does not fit them."""

    def __init__(self, ir: Json) -> None:
        self._kinds, self._examples = Kinds(ir["models"]), Examples(ir["models"])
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
        found = self._names(case, op)
        if "take" in case and not (op["paging"] and op["paging"]["iterator"]):
            return [*found, "the method has no iterator."]
        filters = sends.refused_filters(case, op, self._kinds.models)
        reasons = [f"the filter {name} is null or empty" for name in filters]
        if reason := sends.refused_body(case):
            reasons.append(reason)
        if reasons:
            return found + _refusal(case, reasons)
        if case["request"] == []:
            return found + _silent(case)
        arguments = self._arguments(op, case)
        if arguments:
            return found + arguments
        try:
            outcome = Outcome(case, op, lambda body: not self._reply(op, body))
        except WrongSteps as error:
            return [*found, str(error)]
        for number, step in enumerate(outcome.steps, start=1):
            problems = self._request(case, op, step)
            found += [f"request {number}: {problem}" for problem in problems]
        if outcome.left:
            found.append(f"nobody sends the last {outcome.left} requests.")
        if "fail" in case:
            return found + _failure(case, op, outcome.failure)
        return found + self._result(case, op, outcome)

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
        """Checks the ID of the operation."""
        through = sends.through_pdp(case, op)
        route = self._routes.get(case["do"], self._routes[None]) if through else op["id"]
        if case["operation"] == route:
            return []
        return [f"the operation is {route}, and not {case['operation']}."]

    def _request(self, case: Json, op: Json, step: Step) -> list[str]:
        through, request = sends.through_pdp(case, op), step.request
        server = "pdp" if through else op["server"]
        found = []
        if (request["server"], request["method"]) != (server, op["http_method"]):
            found.append(f"it should be {op['http_method']} to the {server}.")
        path, pairs = targets.split(request["target"])
        keys = targets.keys_in(path, op["container_path"] if through else op["path"])
        if keys is None:
            return [*found, f"the path {path} is not the one of the operation."]
        found += [
            f"the path {path} is the one of {other}, so the call is refused."
            for other in self._other_routes(op, path, through=through)
        ]
        found += [
            f"the key {name} is {keys[name]!r}, and not {key!r}."
            for name, key in _keys(case, op).items()
            if keys.get(name, key) != key
        ]
        found += _encoding(path, pairs) + _query(op, pairs, sends.query(case, op, step.page))
        if bool(op["body"]) != ("body" in request):
            return [*found, "the body is missing, or there should be none."]
        waits = through and op["waits_for_sync"]
        headers = sends.headers(case, op, request.get("body"), waits=waits)
        if request.get("headers", {}) != headers:
            found.append(f"the headers are {headers}.")
        return found + (self._body(case, op, step) if op["body"] else [])

    def _other_routes(self, op: Json, path: str, *, through: bool) -> list[str]:
        """Returns the methods whose path has a fixed word where this one has a key."""
        where = "container_path" if through else "path"
        return [
            name
            for name, other in self.operations.items()
            if other["http_method"] == op["http_method"]
            and other[where] is not None
            and other[where].count("{") < op[where].count("{")
            and targets.keys_in(path, other[where]) is not None
        ]

    def _body(self, case: Json, op: Json, step: Step) -> list[str]:
        body, kind = step.request["body"], op["body"]["type"]
        if op["body"]["form"] == "wrapped_list":
            if not isinstance(body, dict) or [*body] != [op["body"]["field"]]:
                return [f"the body has more or less than {op['body']['field']}."]
            body = body[op["body"]["field"]]
        found = self._kinds.problems(kind, body, "the body")
        if op["server"] == "api":
            expected = marks.resolve(self._examples.sent(kind, case["args"]["body"]))
        else:
            expected = sends.question(case, step.token)
        same = marks.same(marks.resolve(body), expected)
        return found if same else [*found, "the body is not what the caller gives."]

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
        in_body = [row["field"] for row in op["path_parameters"] if row["source"] == "body"]
        found += [
            f"the body has no {name}, which the path needs."
            for name in in_body
            if not isinstance(args.get("body"), dict) or name not in args["body"]
        ]
        rows = {row["name"]: row for row in op["query"]}
        for name, value in args.get("query", {}).items():
            row = rows.get("attr_*" if name.startswith("attr_") else name)
            if row is None:
                found.append(f"there is no filter {name}.")
                continue
            found += refused(row, value, f"the filter {name}")
            for one in value if row["repeated"] and isinstance(value, list) else [value]:
                kind = {"kind": "date-time"} if name in sends.MOMENTS else row["type"]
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

    def _result(self, case: Json, op: Json, outcome: Outcome) -> list[str]:
        """Checks the result of a call that succeeds."""
        if outcome.failure:
            reply = files.one_or_many(case["reply"])[-1]
            read = "body" in reply and op["reply"]["type"]
            reasons = self._reply(op, reply["body"]) if read else []
            return [f"the call fails: {outcome.failure}.", *reasons]
        ok, value = (
            self._without_defaults(marks.resolve(one)) for one in (case["ok"], outcome.value)
        )
        return [] if marks.same_result(ok, value, {}) else ["ok is not what the reply says."]

    def _without_defaults(self, value: Any) -> Any:
        """Leaves out each field that is null or has its default, which mean the same."""
        if isinstance(value, list):
            return [self._without_defaults(one) for one in value]
        if not isinstance(value, dict):
            return value
        listed = {
            name: [one] if name in _ONE_OR_SEVERAL and isinstance(one, str) else one
            for name, one in value.items()
        }
        return {
            name: self._without_defaults(one)
            for name, one in listed.items()
            if one is not None
            and name not in _LATER
            and not any(marks.same(one, default) for default in self._defaults.get(name, []))
        }

    def _reply(self, op: Json, body: Any) -> list[str]:
        shape = op["reply"]
        plain = "list" if isinstance(body, list) else "object"
        allowed = {"page": "object"}.get(shape["shapes"][0], shape["shapes"][0])
        if len(shape["shapes"]) == 1 and plain != allowed:
            return [f"the reply is no {allowed}."]
        known = _known(body, _LATER if op["server"] == "api" else _NOT_READ)
        return self._kinds.problems(shape["type"], known, "the reply")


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


def _refusal(case: Json, reasons: list[str]) -> list[str]:
    """Checks a call that the SDK refuses for these reasons: it fails, and sends nothing."""
    if case["request"] == [] and case.get("fail") == {"kind": "invalid_argument"}:
        return []
    return [f"{reason}, so the call is refused." for reason in reasons]


def _silent(case: Json) -> list[str]:
    """Checks a case that sends nothing: a refusal, nothing to ask, or no server."""
    if "ok" in case:
        known: Any = []
        if case["do"] == "permit.getScope":
            known = {**case.get("client", {}), **case.get("derive", {})}.get("scope")
        return [] if case["ok"] == known else [f"it sends nothing, so the result is {known}."]
    kinds = {"invalid_argument", "invalid_config"}
    if _CLOSED in case.get("client", {}).values():
        kinds = {"connection"}
    fits = case["fail"].get("kind") in kinds
    return [] if fits else [f"it sends nothing, so the failure is one of {sorted(kinds)}."]


def _failure(case: Json, op: Json, failure: Failure | None) -> list[str]:
    """Checks how a call fails, and what the error says about it."""
    expected = case["fail"]
    found = [f"a failure has no {name}." for name in expected if name not in FAIL_KEYS]
    if failure is None:
        return [*found, "the call succeeds."]
    if (expected.get("kind"), expected.get("status")) != (failure.kind, failure.status):
        found.append(f"the failure is {failure}.")
    reply = files.one_or_many(case["reply"])[-1]
    if not isinstance(reply, dict) or "status" not in reply:
        return found
    body = reply["body"] if isinstance(reply.get("body"), dict) else {}
    known = {
        "code": body.get("error_code"),
        "details": body.get("additional_info"),
        "request_id": body.get("id", reply.get("headers", {}).get("X-Request-ID")),
    }
    found += [
        f"the {name} is {value!r}."
        for name, value in known.items()
        if name in expected and not marks.same(expected[name], value)
    ]
    texts = f"{op['name']} {body}"
    if LOOKUP in files.one_or_many(case["request"]):
        texts += " get_api_key_scope"
    if sends.through_pdp(case, op) or op["container_only"]:
        texts += " container"
    return found + [
        f"nothing says {text!r}."
        for text in expected.get("says", [])
        if not all(part in texts for part in text.split("."))
    ]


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


def _encoding(path: str, pairs: list[tuple[str, str]]) -> list[str]:
    """Checks that each part of a target is written in the only form that all servers read."""
    parts = [*path.split("/"), *(part for pair in pairs for part in pair)]
    wrong = [part for part in parts if targets.encode(targets.decode(part)) != part]
    return [f"{part!r} is not written as the README says." for part in wrong]


def _query(op: Json, pairs: list[tuple[str, str]], expected: dict[str, list[str]]) -> list[str]:
    known = {row["name"] for row in op["query"]}
    sent: dict[str, list[str]] = {}
    for name, value in pairs:
        sent.setdefault(targets.decode(name), []).append(targets.decode(value))
    found = [
        f"the operation has no parameter {name}."
        for name in sent
        if ("attr_*" if name.startswith("attr_") else name) not in known
    ]
    return found + [
        f"the parameter {name} is {sent.get(name, [])}, and not {expected.get(name, [])}."
        for name in sorted(sent.keys() | expected.keys())
        if sent.get(name) != expected.get(name)
    ]


def _known(value: Any, ignored: set[str]) -> Any:
    if isinstance(value, list):
        return [_known(one, ignored) for one in value]
    if isinstance(value, dict):
        return {name: _known(one, ignored) for name, one in value.items() if name not in ignored}
    return value
