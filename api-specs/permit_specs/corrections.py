"""Applies the reviewed corrections of corrections.json to specs in memory.

A change names a place by JSON pointer. With `expect` and `value` it replaces, with `expect` alone
it removes, and with `value` alone it adds. It applies only if the spec holds exactly the expected
value, or nothing for an addition, so a correction that upstream has made is reported.
"""

import copy
import re
from typing import Any

from permit_specs.jsontext import Json

_KEYS = {"id", "spec", "ticket", "reason", "changes"}
_CHANGE_KEYS = {"path", "expect", "value"}
_MISSING = object()


def apply(document: Json, specs: dict[str, Json]) -> list[str]:
    """Changes the specs, and returns why a correction or a change of it does not apply."""
    problems: list[str] = []
    ids: set[str] = set()
    for correction in document["corrections"]:
        name = f"Correction {correction.get('id')}"
        if set(correction) != _KEYS:
            problems.append(f"{name} must have exactly the keys {', '.join(sorted(_KEYS))}.")
            continue
        if correction["id"] in ids:
            problems.append(f"{name} is listed twice.")
        ids.add(correction["id"])
        if not correction["reason"].strip() or not re.fullmatch(r"PER-\d+", correction["ticket"]):
            problems.append(f"{name} needs a reason and a ticket.")
        spec = specs.get(correction["spec"])
        if spec is None:
            problems.append(f"{name} names no pinned spec: {correction['spec']}")
            continue
        for change in correction["changes"]:
            problem = _apply_change(change, spec)
            if problem is not None:
                problems.append(f"{name}: {problem}")
    return problems


def _apply_change(change: Json, spec: Json) -> str | None:
    """Applies one change and returns None, or returns why it does not apply."""
    pointer = change.get("path", "")
    if not pointer.startswith("/") or not set(change) <= _CHANGE_KEYS or len(change) < 2:
        return f"a change needs a path, and expect, value or both: {change}"
    tokens = [token.replace("~1", "/").replace("~0", "~") for token in pointer[1:].split("/")]
    parent: Any = spec
    for token in tokens[:-1]:
        parent = _child(parent, token)
    key = tokens[-1]
    current = _child(parent, key)
    if "expect" not in change and current is not _MISSING:
        return f"is stale. The spec now has {pointer}."
    if "expect" in change and not _same(change["expect"], current):
        return f"is stale. The spec no longer has the expected value at {pointer}."
    if isinstance(parent, dict):
        if "value" in change:
            parent[key] = copy.deepcopy(change["value"])
        else:
            del parent[key]
        return None
    if isinstance(parent, list) and current is not _MISSING:
        if "value" in change:
            parent[int(key)] = copy.deepcopy(change["value"])
        else:
            del parent[int(key)]
        return None
    return f"there is no object to change at {pointer}."


def _child(parent: Any, key: str) -> Any:
    if isinstance(parent, dict):
        return parent.get(key, _MISSING)
    if isinstance(parent, list) and re.fullmatch(r"\d{1,9}", key) and int(key) < len(parent):
        return parent[int(key)]
    return _MISSING


def _same(expected: Any, current: Any) -> bool:
    """Compares two JSON values. Python takes true for 1, which JSON does not."""
    if type(expected) is not type(current):
        return False
    if isinstance(expected, dict):
        return expected.keys() == current.keys() and all(
            _same(value, current[key]) for key, value in expected.items()
        )
    if isinstance(expected, list):
        return len(expected) == len(current) and all(map(_same, expected, current))
    return expected == current
