"""Makes the call, the request, the reply and the result of an operation from the IR."""

from collections.abc import Callable, Iterable
from dataclasses import dataclass
from datetime import datetime
from typing import Any

from permit_cases import targets
from permit_cases.examples import UNUSUAL_KEY, UNUSUAL_TEXT, Examples, text_for, texts_in
from permit_cases.files import SECRETS
from permit_specs.jsontext import Json

SCOPE = {"project": "p", "environment": "e"}
UNUSUAL_SCOPE = {"project": "my project", "environment": "été+%"}
LATER = {"a_later_field": {"n": 1}}
FACTS = {"facts_via_pdp": True}
# The field that a call with all options leaves out. Approving gives the role of the request, so a
# review with another one is refused. A rule of a policy guard has a role or a user set.
_NOT_WITH_THE_OTHERS = {
    "accessRequests.approve": "role",
    "elements.approveAccessRequest": "role",
    "policyGuards.createRule": "role_key",
    "policyGuards.deleteRule": "role_key",
}
_RESULT_KEYS = {"ok", "fail"}
REFUSED: Json = {"request": [], "reply": [], "fail": {"kind": "invalid_argument"}}
_ONE = {"total_count": 1, "page_count": 1}
_TIMES = {"timestamp_from": "2026-01-01T00:00:00Z", "timestamp_to": "2026-01-01T00:01:00Z"}


@dataclass(frozen=True)
class Shape:
    """Which of its options a call sets, and with which texts."""

    name: str
    full: bool = False
    unusual: bool = False


ALL = Shape("all", full=True)
REQUIRED = Shape("required")
KEYS = Shape("keys", unusual=True)


class Calls:
    """Makes the cases of all operations, apart from the decisions of the PDP."""

    def __init__(self, ir: Json) -> None:
        self.models: list[Json] = ir["models"]
        self.examples = Examples(self.models)
        self.operations = {
            f"{op['service']}.{op['method']}": op
            for op in ir["operations"]
            if op["server"] == "api" or not op["body"]
        }
        self.routes = {row["operation"]: row for row in ir["container_routes"]}

    def case(self, name: str, shape: Shape) -> Json:
        """Returns the case of a method that succeeds, sent to the server of the operation."""
        op = self.operations[name]
        args = self._arguments(op, shape)
        scoped = any(row["source"] == "scope" for row in op["path_parameters"])
        scope = UNUSUAL_SCOPE if shape.unusual else SCOPE
        reply, result = self._reply(op, shape)
        case: Json = {"id": f"{name}/{shape.name}", "operation": op["id"], "do": name}
        if scoped:
            case["client"] = {"scope": scope}
        request = self.request(name, args, scope)
        return {**case, "args": args, "request": request, "reply": reply, "ok": result}

    def container_case(self, name: str, shape: Shape) -> Json:
        """Returns the case of a method for facts that goes through the PDP."""
        case = self.case(name, shape)
        return {
            **case,
            "id": f"{name}/pdp" if shape is ALL else f"{name}/pdp-{shape.name}",
            "operation": self.routes[name if name in self.routes else None]["id"],
            "client": FACTS,
            "request": self.request(name, case["args"], through_pdp=True),
        }

    def answered(self, name: str, item: Any, model: str) -> Json:
        """Returns the case of a method whose reply has null in the optional fields of a model."""
        op, case = self.operations[name], self.case(name, REQUIRED)
        what = f"null-fields-of-{model}"
        if op["reply"]["form"] == "one":
            reply = {**case["reply"], "body": item}
            result = _RESULTS.get(op["name"], _same)(item, reply["status"])
            return vary(case, what, reply=reply, ok=result)
        body = [item] if op["reply"]["shapes"][0] == "list" else {"data": [item], **_ONE}
        counts = {} if isinstance(body, list) else _ONE
        result = {"items": [item], **counts} if op["reply"]["form"] == "page" else [item]
        return vary(case, what, reply={**case["reply"], "body": body}, ok=result)

    def failure(self, name: str) -> Json:
        """Returns the case of a method that the server answers with an error."""
        op = self.operations[name]
        return vary(self.case(name, REQUIRED), "error", **error_reply(404, operation=op["name"]))

    def refusals(self, name: str, *, through_pdp: bool = False) -> list[Json]:
        """Returns a case for each key of the path that has a slash, so that nothing is sent."""
        cases = []
        good = (self.container_case if through_pdp else self.case)(name, REQUIRED)
        prefix = "pdp-" if through_pdp else ""
        for argument in _path_arguments(self.operations[name]):
            path = {**good["args"]["path"], argument["key"]: "a/b"}
            args = {**good["args"], "path": path}
            cases.append(
                vary(good, f"{prefix}refuses-slash-in-{argument['key']}", args=args, **REFUSED)
            )
        return cases

    def request(
        self, name: str, args: Json, scope: dict[str, str] = SCOPE, *, through_pdp: bool = False
    ) -> Json:
        """Returns the request of a call with some arguments."""
        op = self.operations[name]
        path = op["container_path"] if through_pdp else op["path"]
        server = "pdp" if through_pdp else op["server"]
        ids = {"proj_id": scope["project"], "env_id": scope["environment"]}
        keys = {**ids, **args.get("path", {})}
        for row in op["path_parameters"]:
            if row["source"] == "body":
                keys[row["name"]] = args["body"][row["field"]]
        query = self._query(op, args.get("query", {}))
        target = targets.target(path, keys, query)
        request: Json = {"server": server, "method": op["http_method"], "target": target}
        if "token" in args:
            request["headers"] = {"Authorization": f"Bearer {SECRETS['elements']}"}
        if op["body"]:
            request["body"] = self._body(op["body"], args["body"])
        return request

    def _arguments(self, op: Json, shape: Shape) -> Json:
        args: Json = {}
        path = {row["key"]: _key(row["name"], shape) for row in _path_arguments(op)}
        query = self._filters(op, shape)
        if path:
            args["path"] = path
        if query:
            args["query"] = query
        if any(row["in"] == "header" for row in op["arguments"]):
            args["token"] = {"$secret": "elements"}
        if op["body"]:
            args["body"] = self._body_argument(op, shape)
        return args

    def _filters(self, op: Json, shape: Shape) -> Json:
        found: Json = {}
        for row in op["query"]:
            name, kind = row["name"], row["type"]["kind"]
            if name == "attr_*":
                found |= {"attr_tier": "gold", "attr_seats": 10} if shape.full else {}
                found |= {"attr_a b/é": UNUSUAL_TEXT} if shape.unusual else {}
            elif shape.full:
                found[name] = self._filter(name, row)
            elif shape.unusual and kind == "string":
                found[name] = [UNUSUAL_TEXT, "b"] if row["repeated"] else UNUSUAL_TEXT
        return found

    def _filter(self, name: str, row: Json) -> Any:
        if name in _TIMES:
            return _TIMES[name]
        if row["source"] == "paging":
            return 2 if name == "page" else 5
        if row["repeated"]:
            return [text_for(name), f"{name}-2"]
        if row["type"]["kind"] == "boolean" and row["send"] == "if_set":
            return False
        return self.examples.value(name, row["type"], full=True)

    def _body_argument(self, op: Json, shape: Shape) -> Any:
        text = UNUSUAL_TEXT if shape.unusual else None
        value = self.examples.value("body", op["body"]["type"], full=shape.full, text=text)
        if text and text not in texts_in(value):
            value = self.examples.value("body", op["body"]["type"], full=True, text=text)
        left_out = _NOT_WITH_THE_OTHERS.get(f"{op['service']}.{op['method']}")
        if left_out:
            value.pop(left_out, None)
        for row in op["path_parameters"]:
            if row["source"] == "body" and shape.unusual:
                value[row["field"]] = UNUSUAL_KEY
        return value

    def _query(self, op: Json, given: Json) -> list[tuple[str, str]]:
        pairs: list[tuple[str, str]] = []
        rows = sorted(op["query"], key=lambda row: row["source"] == "paging")
        for row in rows:
            name = row["name"]
            if name == "attr_*":
                pairs += [(n, _query_text(n, v)) for n, v in given.items() if n.startswith("attr_")]
                continue
            value = given.get(name)
            if value is None and row["send"] == "always":
                value = row["default"]
            unsent = row["send"] == "if_true" and value is False
            if value is None or unsent or (row["send"] == "if_not_zero" and value == 0):
                continue
            values = value if row["repeated"] else [value]
            pairs += [(name, _query_text(name, item)) for item in values]
        return pairs

    def _body(self, body: Json, value: Any) -> Any:
        sent = self.examples.sent(body["type"], value)
        return {body["field"]: sent} if body["form"] == "wrapped_list" else sent

    def _reply(self, op: Json, shape: Shape) -> tuple[Json, Any]:
        reply, form = op["reply"], op["reply"]["form"]
        status = reply["statuses"][-1 if shape.full else 0]
        if form == "none":
            return self._reply_without_result(reply, status, shape), None
        if form == "page":
            return self._page(reply, status, shape)
        if form == "list":
            items = [self._item(reply["type"]["items"]["name"], shape)]
            return {"status": status, "body": [_with_later(items[0], shape)]}, items
        if reply["field"]:
            return self._list_in_field(reply, status, shape)
        result = self._item(reply["type"]["name"], shape)
        answer = {"status": status, "body": _with_later(result, shape)}
        return answer, _RESULTS.get(op["name"], _same)(result, status)

    def _reply_without_result(self, reply: Json, status: int, shape: Shape) -> Json:
        if reply["shapes"] == ["empty_object"]:
            return {"status": status, "body": {}}
        if "object" in reply["shapes"] and not shape.full:
            return {"status": 200, "body": {"key": "ann"}}
        return {"status": 204}

    def _page(self, reply: Json, status: int, shape: Shape) -> tuple[Json, Any]:
        item = self._item(reply["type"]["items"]["name"], shape)
        plain = reply["shapes"][0 if not shape.full else -1] == "list"
        data = [_with_later(item, shape)]
        if plain:
            return {"status": status, "body": data}, {"items": [item]}
        counts = {"total_count": 7, "page_count": 4}
        return {"status": status, "body": {"data": data, **counts}}, {"items": [item], **counts}

    def _list_in_field(self, reply: Json, status: int, shape: Shape) -> tuple[Json, Any]:
        item = self._item(reply["result"]["items"]["name"], shape)
        data: Any = [_with_later(item, shape)]
        if not shape.full:
            data = {"data": data, "total_count": 1, "page_count": 1}
        return {"status": status, "body": {reply["field"]: data}}, [item]

    def _item(self, model: str, shape: Shape) -> Json:
        return self.examples.model(model, full=shape.full)


def vary(case: Json, what: str, **changes: Any) -> Json:
    """Returns a case with another ID and other fields. A new result replaces the old one."""
    kept = {
        k: v for k, v in case.items() if k not in _RESULT_KEYS or not changes.keys() & _RESULT_KEYS
    }
    return {**kept, "id": f"{case['do']}/{what}", **changes}


def distinct(cases: Iterable[Json]) -> list[Json]:
    """Leaves out each case that differs from an earlier one only in its ID and its client."""
    found: list[Json] = []
    seen = []
    for case in cases:
        content = {name: value for name, value in case.items() if name not in ("id", "client")}
        if content not in seen:
            seen.append(content)
            found.append(case)
    return found


def error_reply(
    status: int, kind: str = "not_found", code: str = "NOT_FOUND", *, operation: str = ""
) -> Json:
    """Returns the reply and the failure of a call that gets an error of the API."""
    body = {
        "id": "request-1",
        "title": "The title",
        "error_code": code,
        "message": "What is wrong",
    }
    failure: Json = {"kind": kind, "status": status, "code": code, "request_id": "request-1"}
    if operation:
        failure["says"] = [operation, body["message"]]
    return {"reply": {"status": status, "body": body}, "fail": failure}


def _path_arguments(op: Json) -> list[Json]:
    return [row for row in op["arguments"] if row["in"] == "path"]


def _key(argument: str, shape: Shape) -> str:
    return f"{argument} {UNUSUAL_KEY[2:]}" if shape.unusual else text_for(argument)


def _query_text(name: str, value: Any) -> str:
    if isinstance(value, bool):
        return "true" if value else "false"
    if name in _TIMES:
        return str(int(datetime.fromisoformat(value).timestamp()))
    return str(value)


def _with_later(value: Json, shape: Shape) -> Json:
    return {**value, **LATER} if shape.full else value


def _same(result: Json, _: int) -> Any:
    return result


def _scope(result: Json, _: int) -> Any:
    return {"project": result.get("project_id"), "environment": result.get("environment_id")}


def _synced(result: Json, status: int) -> Any:
    return {"user": result, "created": status == 201}


_RESULTS: dict[str, Callable[[Json, int], Any]] = {
    "get_api_key_scope": _scope,
    "replace_user": _synced,
}
