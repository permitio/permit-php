"""Describes one operation, as the IR has it."""

import re
from typing import Any

from permit_specs import registry as registries
from permit_specs.calls import ATTRIBUTES, Calls
from permit_specs.jsontext import Json
from permit_specs.model_plan import ModelPlan
from permit_specs.value_types import constraints

_SCOPE = {"proj_id": "The project of the client.", "env_id": "The environment of the client."}
_PAGING = {
    "page": ("always", "The number of the page, from 1."),
    "per_page": ("if_set", "How many items a page has."),
}
_CONTAINER_ONLY = "Only the PDP container serves this call. The cloud PDP does not."
_BEARER = "`Bearer ` and the token, in place of the API key of the client."


class CallDescriber:
    """Describes the calls of one spec, and collects the problems."""

    def __init__(self, plan: ModelPlan, calls: Calls) -> None:
        self.problems: list[str] = []
        self._plan = plan
        self._calls = calls
        self._models = {model["name"]: model for model in plan.models}

    def describe(self, row: Json, server: str, definition: Json, others: list[Json]) -> Json:
        """Returns the description of an operation.

        Args:
            row: the row of operations.json.
            server: `api` or `pdp`.
            definition: the operation in the spec that describes it.
            others: the same operation in the other specs, which can have more parameters.
        """
        name = registries.call_name(row)
        call = self._calls.row(name)
        method, path = row["route"].split(" ", 1)
        body = self._body(call, definition)
        parameters = [p for spec in (definition, *others) for p in spec.get("parameters", [])]
        query = self._query(name, call, parameters)
        arguments = [self._argument(name, a, body, query) for a in call.get("arguments", [])]
        in_facts = row["service"] in self._calls.through_container
        container = registries.container_route(row["route"]).split(" ", 1)[1]
        return {
            "id": row["id"],
            "name": call.get("name", row["id"]),
            "service": row["service"],
            "method": row["method"],
            "stage": row["stage"],
            "route": row["route"],
            "http_method": method,
            "path": path,
            "server": server,
            "container_path": container if in_facts else None,
            "container_only": self._container_only(row, call),
            "path_parameters": self._path_parameters(name, call, path),
            "arguments": arguments,
            "query": query,
            "omitted": self._omitted(name, parameters),
            "headers": self._headers(call),
            "body": body,
            "reply": self._reply(name, call, row, definition, query),
            "paging": self._paging(call, query),
            "resend": {
                "rule": row["resend"],
                "exceptions": [
                    {"field": when["field"], "value": when["value"], "rule": when["resend"]}
                    for when in row.get("resendWhen", [])
                ],
            },
            "waits_for_sync": "waits" in row,
            "doc": call["doc"],
            "returns": call.get("returns"),
            "errors": call.get("errors", []),
            "refuses": call.get("refuses", []),
            "java": call["java"],
        }

    @staticmethod
    def _container_only(row: Json, call: Json) -> str | None:
        if row.get("servedBy") != "container":
            return None
        return " ".join(filter(None, [_CONTAINER_ONLY, call.get("elsewhere")]))

    def _path_parameters(self, name: str, call: Json, path: str) -> list[Json]:
        arguments = {a["to"].removeprefix("path "): a for a in call.get("arguments", [])}
        from_body = call.get("pathFromBody", {})
        found = []
        for key in re.findall(r"{(\w+)}", path):
            parameter: Json = {"name": key, "source": "scope", "argument": None, "field": None}
            if key in arguments:
                argument = arguments[key]
                parameter |= {"source": "argument", "argument": argument["name"]}
                doc = argument["doc"]
            elif key in from_body:
                parameter |= {"source": "body", "field": from_body[key]}
                doc = f"The `{from_body[key]}` of the body."
            elif key in _SCOPE:
                doc = _SCOPE[key]
            else:
                self.problems.append(f"{name}: nothing gives the path parameter {key}.")
                continue
            found.append({**parameter, "doc": doc})
        targets = [a["to"] for a in call.get("arguments", []) if a["to"].startswith("path ")]
        for key in [*(target.removeprefix("path ") for target in targets), *from_body]:
            if f"{{{key}}}" not in path:
                self.problems.append(f"{name}: the path has no parameter {key}.")
        return found

    def _argument(self, name: str, argument: Json, body: Json | None, query: list[Json]) -> Json:
        where, _, key = argument["to"].partition(" ")
        described = {
            "name": argument["name"],
            "in": where,
            "key": key or None,
            "type": {"kind": "string"},
            "required": True,
            "default": None,
            "secret": where == "header",
            "doc": argument["doc"],
        }
        if where == "query":
            parameter = next(p for p in query if p["name"] == key)
            described |= {
                "type": parameter["type"],
                "required": parameter["required"],
                "default": parameter["default"],
            }
        elif where == "body" and body is None:
            self.problems.append(f"{name}: the operation has no body for {argument['name']}.")
        elif body is not None and where == "body" and key in ("", body["field"]):
            described["type"] = body["type"]
        elif body is not None and where == "body":
            field = self._field(name, body["type"], key)
            if field is not None:
                described |= {"type": field["type"], "required": field["required"]}
        return described

    def _field(self, name: str, value: Json, path: str) -> Json | None:
        """Returns the field at a path in a body, such as `resource.type`."""
        found: Json | None = None
        for part in path.split("."):
            model = self._models.get(value.get("name", ""), {})
            found = next((f for f in model.get("fields", []) if f["name"] == part), None)
            if found is None:
                self.problems.append(f"{name}: the body has no field {path}.")
                return None
            value = found["type"]
        return found

    def _query(self, name: str, call: Json, parameters: list[Json]) -> list[Json]:
        arguments = {a["to"].removeprefix("query "): a for a in call.get("arguments", [])}
        filters = {row["name"]: row for row in self._calls.filters(name)}
        found: list[Json] = []
        for parameter in parameters:
            key = parameter["name"]
            if parameter["in"] != "query" or self._calls.omitted(name, "query", key):
                continue
            if key in arguments:
                argument = arguments.pop(key)
                texts = {"source": "argument", "doc": argument["doc"], "value_doc": None}
                send = argument.get("send", "if_set")
            elif key in filters:
                row = filters.pop(key)
                texts = {"source": "filter", "doc": row["doc"], "value_doc": row.get("value")}
                texts["refuses"] = row.get("refuses", [])
                send = "if_true" if parameter["schema"].get("default") is False else "if_set"
            elif key in _PAGING:
                send, doc = _PAGING[key]
                texts = {"source": "paging", "doc": doc, "value_doc": None}
            else:
                self.problems.append(
                    f"{name}: calls.json does not offer the query parameter {key}, or say why not."
                )
                continue
            described = self._query_parameter(key, parameter, send, texts)
            is_list = described["repeated"] and described["source"] == "filter"
            if is_list and "empty" not in described["refuses"]:
                self.problems.append(f"{name}: calls.json must say that {key} refuses `empty`.")
            found.append(described)
        if ATTRIBUTES in filters:
            found.append(_attribute_filter(filters.pop(ATTRIBUTES)))
        for key in filters:
            self.problems.append(f"{name}: the spec has no query parameter {key}.")
        for key in (key for key in arguments if arguments[key]["to"].startswith("query ")):
            self.problems.append(f"{name}: the spec has no query parameter {key}.")
        return sorted(found, key=lambda item: item["name"])

    def _query_parameter(self, key: str, parameter: Json, send: str, texts: Json) -> Json:
        schema = parameter["schema"]
        value = self._plan.types.of(f"The query parameter {key}", key, schema)
        repeated = value["kind"] == "list"
        return {
            "name": key,
            "source": texts["source"],
            "type": value["items"] if repeated else value,
            "repeated": repeated,
            "required": parameter.get("required", False),
            "default": schema.get("default"),
            "send": send,
            "constraints": constraints(schema),
            "doc": texts["doc"],
            "value_doc": texts["value_doc"],
            "refuses": texts.get("refuses", []),
        }

    def _omitted(self, name: str, parameters: list[Json]) -> list[Json]:
        found: dict[str, Json] = {}
        for parameter in parameters:
            where, key = parameter["in"], parameter["name"]
            if where == "path":
                continue
            reason = self._calls.omitted(name, where, key)
            if reason is not None:
                found[f"{where} {key}"] = {"in": where, "name": key, "reason": reason}
            elif where != "query":
                self.problems.append(f"{name}: calls.json must say why it omits the {where} {key}.")
        return [found[key] for key in sorted(found)]

    @staticmethod
    def _headers(call: Json) -> list[Json]:
        headers = [{**header, "argument": None} for header in call.get("headers", [])]
        for argument in call.get("arguments", []):
            if argument["to"].startswith("header "):
                key = argument["to"].removeprefix("header ")
                headers.append({"name": key, "argument": argument["name"], "doc": _BEARER})
        return [
            {"name": header["name"], "argument": header["argument"], "doc": header["doc"]}
            for header in headers
        ]

    def _body(self, call: Json, definition: Json) -> Json | None:
        body = self._plan.body(definition)
        if body is None:
            return None
        return {**body, "secrets": call.get("secrets", [])}

    def _reply(self, name: str, call: Json, row: Json, definition: Json, query: list[Json]) -> Json:
        paged = any(parameter["source"] == "paging" for parameter in query)
        reads = call.get("reads", {})
        reply = self._plan.reply(definition, paged=paged, only=reads.get("only"))
        expected = {"none": {"none", "one"}, "one": {"one"}, "list": {"list"}}
        if row["reply"] not in expected.get(reply["form"], {"list", "page"}):
            self.problems.append(f"{name}: the reply is {reply['form']}, and not {row['reply']}.")
        result = reply["type"]
        if "type" in reads:
            result = self._result_type(name, reads["type"])
        if "field" in reads and reply["type"] is not None:
            self._field(name, reply["type"], reads["field"])
        return {
            **reply,
            "field": reads.get("field"),
            "result": result,
            "note": reads.get("note"),
        }

    def _result_type(self, name: str, text: str) -> Json:
        """Returns the type for a short text: `boolean`, `string`, a model, or one in brackets."""
        if text.startswith("["):
            return {"kind": "list", "items": self._result_type(name, text[1:-1])}
        if text in ("boolean", "string"):
            return {"kind": text}
        if text not in self._models:
            self.problems.append(f"{name}: calls.json names an unknown model {text}.")
        return {"kind": "model", "name": text}

    def _paging(self, call: Json, query: list[Json]) -> Json | None:
        sizes = [parameter for parameter in query if parameter["name"] == "per_page"]
        if not sizes:
            return None
        iterator: Any = call.get("iterator")
        if iterator is not None:
            iterator = {"name": iterator["name"], "doc": iterator.get("doc")}
        return {
            "default_size": sizes[0]["default"],
            "max_size": int(sizes[0]["constraints"]["maximum"]),
            "iterator": iterator,
        }


def _attribute_filter(row: Json) -> Json:
    """Describes the filters by attribute, which the API takes and the spec does not list."""
    return {
        "name": ATTRIBUTES,
        "source": "filter",
        "type": {"kind": "string"},
        "repeated": False,
        "required": False,
        "default": None,
        "send": "if_set",
        "constraints": {},
        "doc": row["doc"],
        "value_doc": row.get("value"),
        "refuses": [],
    }


def container_route(row: Json) -> Json:
    """Describes a facts route of the PDP container, which is a second way to other calls."""
    method, path = row["route"].split(" ", 1)
    operation = registries.call_name(row) if "method" in row else None
    return {
        "id": row["id"],
        "stage": row["stage"],
        "route": row["route"],
        "http_method": method,
        "path": path,
        "operation": operation,
        "doc": row.get("noMethod", f"[[{operation}]] uses it when facts go through the PDP."),
    }


def method_order(operation: Json) -> tuple[str, str]:
    """Returns the key by which the IR sorts the operations."""
    return operation["service"], operation["method"]
