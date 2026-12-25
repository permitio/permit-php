"""Checks a neutral JSON value against a type of the IR."""

from collections.abc import Callable
from datetime import datetime
from decimal import Decimal
from typing import Any
from uuid import UUID

from permit_specs.jsontext import Json

_MARKS = {"$int": "integer", "$float": "number", "$secret": "string", "$bytes": "string"}
# The caller can write these models as a text.
_AS_TEXT = {"User", "Resource"}


class Kinds:
    """Finds each place where a value does not have its type."""

    def __init__(self, models: list[Json]) -> None:
        self.models = {model["name"]: model for model in models}

    def problems(self, kind: Json, value: Any, where: str, *, given: bool = False) -> list[str]:
        """Returns what is wrong. `given` means that a caller wrote the value."""
        if given and kind.get("name") in _AS_TEXT and isinstance(value, str):
            return []
        name = kind["kind"]
        if name == "model":
            return self._model(kind["name"], value, where, given=given)
        if name == "union":
            tried = [self.problems(one, value, where, given=given) for one in kind["options"]]
            return next((found for found in tried if not found), tried[-1])
        if name == "page":
            return self._page(kind, value, where)
        if name in ("list", "map"):
            return self._entries(kind, value, where, given=given)
        if name == "enum" and isinstance(value, str):
            return []
        return [] if _is(name, value) else [f"{where} is no {name}: {value!r}."]

    def _model(self, name: str, value: Any, where: str, *, given: bool) -> list[str]:
        if not isinstance(value, dict):
            return [f"{where} is no object: {value!r}."]
        fields = {field["name"]: field for field in self.models[name]["fields"]}
        request = self.models[name]["direction"] == "request"
        found = [f"{where} has no field {key!r} in {name}." for key in value if key not in fields]
        for key, field in fields.items():
            inner = f"{where}.{key}"
            if key not in value:
                needed = field["required"] and not (given and field["nullable"])
                found += [f"{inner} is missing."] if needed else []
            elif value[key] is None:
                can_be_null = field["nullable"] or not (request or field["required"])
                found += [] if can_be_null else [f"{inner} is null."]
            else:
                found += self.problems(field["type"], value[key], inner, given=given)
                found += refused(field, value[key], inner) if given else []
        return found

    def _page(self, kind: Json, value: Any, where: str) -> list[str]:
        if not isinstance(value, dict):
            return self._entries({"kind": "list", "items": kind["items"]}, value, where)
        unknown = [name for name in value if name not in ("data", "total_count", "page_count")]
        found = [f"{where} has no field {name!r} in a page." for name in unknown]
        counts = [value.get(name) for name in ("total_count", "page_count")]
        found += [f"{where} has no number as a count." for n in counts if not _is_count(n)]
        return found + self._entries({**kind, "kind": "list"}, value.get("data"), f"{where}.data")

    def _entries(self, kind: Json, value: Any, where: str, *, given: bool = False) -> list[str]:
        if kind["kind"] == "map":
            if not isinstance(value, dict):
                return [f"{where} is no object: {value!r}."]
            entries, inner = value, kind["values"]
        else:
            if not isinstance(value, list):
                return [f"{where} is no list: {value!r}."]
            entries, inner = dict(enumerate(value)), kind["items"]
        found = []
        for name, entry in entries.items():
            found += self.problems(inner, entry, f"{where}[{name}]", given=given)
        return found


def refused(row: Json, value: Any, where: str) -> list[str]:
    """Returns a problem if a caller gives a blank text that an SDK refuses.

    `row` is a field of a model, or a parameter.
    """
    texts = value if isinstance(value, list) else [value]
    blank = any(isinstance(text, str) and not text.strip() for text in texts)
    if blank and "blank" in row["refuses"]:
        return [f"{where} is blank, so the call is refused."]
    return []


def _is_count(value: Any) -> bool:
    return value is None or _is("integer", value)


def _is(kind: str, value: Any) -> bool:
    if isinstance(value, dict) and len(value) == 1:
        marked = _MARKS.get(str(next(iter(value))))
        if marked:
            return kind in ("any", marked)
    if kind == "any":
        return True
    return _CHECKS[kind](value)


def _reads(read: Callable[[str], object], value: Any) -> bool:
    try:
        return isinstance(value, str) and bool(read(value))
    except ValueError:
        return False


_CHECKS: dict[str, Callable[[Any], bool]] = {
    "string": lambda value: isinstance(value, str),
    "boolean": lambda value: isinstance(value, bool),
    "integer": lambda value: isinstance(value, int) and not isinstance(value, bool),
    "number": lambda value: isinstance(value, int | Decimal) and not isinstance(value, bool),
    "uuid": lambda value: _reads(UUID, value),
    "date-time": lambda value: _reads(datetime.fromisoformat, value),
}
