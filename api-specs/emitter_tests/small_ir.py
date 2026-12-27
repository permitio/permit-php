"""Builds small parts of an IR, for the tests of the emitter."""

from typing import Any

import emitter

Json = dict[str, Any]


def field(name: str, kind: str | Json = "string", **changes: Any) -> Json:
    """Returns a field that a caller or a reply can leave out.

    Args:
        name: the name in JSON, which is also that of the SDK.
        kind: a type, or the kind of a type without more keys.
        changes: the keys with another value.
    """
    return {
        "name": name,
        "sdk_name": name,
        "doc": "",
        "type": {"kind": kind} if isinstance(kind, str) else kind,
        "required": False,
        "nullable": False,
        "default": None,
        "clears": False,
        "secret": False,
        "redacted": False,
        "only_some_calls": False,
        "constraints": {},
        "refuses": [],
        **changes,
    }


def needed(name: str, kind: str | Json = "string", **changes: Any) -> Json:
    """Returns a field that always has a value."""
    return field(name, kind, required=True, **changes)


def list_of(items: str | Json) -> Json:
    """Returns the type of a list."""
    return {"kind": "list", "items": {"kind": items} if isinstance(items, str) else items}


def map_of(values: str | Json) -> Json:
    """Returns the type of a map."""
    return {"kind": "map", "values": {"kind": values} if isinstance(values, str) else values}


def named(kind: str, name: str) -> Json:
    """Returns the type of an enum or a model."""
    return {"kind": kind, "name": name}


def model(name: str, direction: str, *fields: Json, **changes: Any) -> Json:
    """Returns a model with these fields."""
    required = [f["name"] for f in fields if f["required"] and not f["nullable"]]
    return {
        "name": name,
        "spec": "control-plane",
        "stage": "ga",
        "internal": False,
        "direction": direction,
        "kind": "object",
        "doc": "A model.",
        "required_arguments": required if direction != "reply" else [],
        "fields": list(fields),
        **changes,
    }


def enum(name: str, *values: str, **changes: Any) -> Json:
    """Returns an enum with these values, which only a request has."""
    return {
        "name": name,
        "spec": "control-plane",
        "stage": "ga",
        "internal": False,
        "direction": "request",
        "kind": "enum",
        "doc": "An enum.",
        "values": list(values),
        "value_docs": dict.fromkeys(values, ""),
        **changes,
    }


def sends(http_method: str, name: str) -> Json:
    """Returns an operation that has a model as its body."""
    return {"http_method": http_method, "body": {"type": named("model", name)}}


def emit(*models: Json, operations: tuple[Json, ...] = ()) -> dict[str, str]:
    """Returns the text of each file for an IR with these models."""
    return emitter.emit({"format": 1, "models": list(models), "operations": list(operations)})


def code(changed: Json, *others: Json, operations: tuple[Json, ...] = ()) -> str:
    """Returns the class of the first model. The others are those that it names."""
    return emit(changed, *others, operations=operations)[f"src/Model/{changed['name']}.php"]
