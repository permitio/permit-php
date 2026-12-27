"""Reads what a schema of a spec says."""

import json
from collections.abc import Iterator
from typing import Any

from permit_specs.jsontext import Json

_REFERENCE = "#/components/schemas/"
_FORMS = {"type", "$ref", "anyOf", "oneOf", "allOf", "not", "enum", "const"}


def all_schemas(spec: Json) -> Json:
    """Returns the schemas of a spec by their name."""
    return spec["components"]["schemas"]


def with_one_way_to_say_null(value: Any) -> Any:
    """Returns a spec that names the forms of a value only with anyOf.

    One spec writes a value that can be null with `anyOf`, and another with `oneOf` or a list of
    types.
    """
    if isinstance(value, list):
        return [with_one_way_to_say_null(item) for item in value]
    if not isinstance(value, dict):
        return value
    result = {key: with_one_way_to_say_null(member) for key, member in value.items()}
    if isinstance(result.get("type"), list):
        about = {key: result.pop(key) for key in ("title", "description") if key in result}
        others = {key: member for key, member in result.items() if key != "type"}
        forms = [
            {"type": "null"} if name == "null" else {**others, "type": name}
            for name in result["type"]
        ]
        return {**about, "anyOf": forms}
    if isinstance(result.get("oneOf"), list):
        result["anyOf"] = result.pop("oneOf")
    return result


def shown_properties(schema: Json) -> Json:
    """Returns the properties of a schema that the documentation of the API shows."""
    return {
        name: definition
        for name, definition in schema.get("properties", {}).items()
        if "hidden_from_schema" not in definition
    }


def is_any(definition: Json) -> bool:
    """Returns whether a value can be anything, because nothing says what it is."""
    return not _FORMS & definition.keys()


def is_nullable(definition: Json) -> bool:
    """Returns whether a value can be null."""
    return any(form.get("type") == "null" for form in definition.get("anyOf", []))


def forms(definition: Json) -> list[Json]:
    """Returns the forms that a value can have, without null."""
    return [form for form in definition.get("anyOf", [definition]) if form.get("type") != "null"]


def form(definition: Json) -> str:
    """Returns the form of a value in short.

    It is a type or the name of a schema, `[string]` for a list, `{string}` for a map, `password`
    for what the spec marks as one, `any`, or several with ` | ` between them. A form that it does
    not know is the text of the definition.
    """
    if "anyOf" in definition:
        return " | ".join(map(form, definition["anyOf"]))
    if "$ref" in definition:
        return "".join(references(definition))
    if is_any(definition):
        return "any"
    kind = definition.get("type")
    if kind is None or {"oneOf", "allOf", "properties"} & definition.keys():
        return json.dumps(definition, sort_keys=True)
    if kind == "array" and "items" in definition:
        return f"[{form(definition['items'])}]"
    if kind == "object":
        return "{" + " | ".join(_map_values(definition)) + "}"
    return "password" if is_password(definition) else kind


def _map_values(definition: Json) -> list[str]:
    values = {form(value) for value in definition.get("patternProperties", {}).values()}
    others = definition.get("additionalProperties")
    if isinstance(others, dict):
        values.add(form(others))
    elif not values or others:
        values.add("any")
    return sorted(values)


def is_password(value: Any) -> bool:
    """Returns whether the spec marks a value, or one in it, as a password."""
    if isinstance(value, list):
        return any(map(is_password, value))
    if not isinstance(value, dict):
        return False
    marked = value.get("format") == "password" or value.get("writeOnly") is True
    return marked or any(map(is_password, value.values()))


def references(value: Any) -> list[str]:
    """Returns the schemas that a part of a spec names itself, and not those that they name."""
    return sorted(set(_references(value)))


def _references(value: Any) -> Iterator[str]:
    if isinstance(value, list):
        for item in value:
            yield from _references(item)
    elif isinstance(value, dict):
        for key, member in value.items():
            if key == "$ref":
                yield member.removeprefix(_REFERENCE)
            else:
                yield from _references(member)


def reached(value: Any, schemas: Json) -> set[str]:
    """Returns every schema that a part of a spec holds, at any depth."""
    names: set[str] = set()
    open_names = references(value)
    while open_names:
        name = open_names.pop()
        if name not in names:
            names.add(name)
            open_names.extend(references(schemas[name]))
    return names
