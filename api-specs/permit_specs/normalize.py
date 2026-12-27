"""Brings a published spec into the form in which it is pinned."""

from typing import Any

from permit_specs import jsontext
from permit_specs.jsontext import Json

_EXAMPLES = {"example", "examples"}
# These hold application values, in which "example" is no keyword.
_VALUES = {"default", "enum", "const"}
# These map names to objects, so a name such as "example" in them is no keyword.
_NAME_MAPS = {
    "properties",
    "patternProperties",
    "$defs",
    "schemas",
    "paths",
    "responses",
    "content",
    "headers",
    "securitySchemes",
}


def normalize(spec: Json) -> str:
    """Returns a spec with sorted keys and without examples.

    The API invents new IDs for its examples each time a server starts, so with them every
    refresh would change the file.
    """
    return jsontext.write(_without_examples(spec), sort_keys=True)


def _without_examples(value: Any) -> Any:
    if isinstance(value, list):
        return [_without_examples(item) for item in value]
    if not isinstance(value, dict):
        return value
    kept: Json = {}
    for key, member in value.items():
        if key in _EXAMPLES:
            continue
        if key in _VALUES:
            kept[key] = member
        elif key in _NAME_MAPS and isinstance(member, dict):
            kept[key] = {name: _without_examples(item) for name, item in member.items()}
        else:
            kept[key] = _without_examples(member)
    return kept
