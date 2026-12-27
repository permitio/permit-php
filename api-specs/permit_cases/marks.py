"""The marks of the wire cases, and values that are compared exactly.

A mark is an object with one name that starts with `$`. It stands for a value that JSON readers
change or do not have. README.md of conformance/ lists the marks.
"""

import base64
import json
import re
from collections.abc import Callable
from datetime import UTC, datetime
from decimal import Decimal
from typing import Any

from permit_specs import jsontext

LARGEST_PLAIN = 2**53 - 1
_TIME = re.compile(r"\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d+)?(Z|[+-]\d\d:\d\d)?")


def parse(text: str | bytes) -> Any:
    """Returns the value of a JSON text with every number exact, and refuses duplicated names."""
    if isinstance(text, bytes):
        text = text.decode("utf-8")
    return json.loads(
        text,
        object_pairs_hook=jsontext.unique,
        parse_float=Decimal,
        parse_constant=_no_constant,
    )


def resolve(value: Any, secrets: dict[str, str] | None = None) -> Any:
    """Returns a value of a case without its marks: whole numbers, decimals, texts and bytes."""
    if isinstance(value, list):
        return [resolve(item, secrets) for item in value]
    if not isinstance(value, dict):
        return value
    mark = _mark(value)
    if mark is None:
        return {name: resolve(item, secrets) for name, item in value.items()}
    content = value[mark]
    if mark == "$secret":
        if content not in (secrets or {}):
            raise ValueError(f"The file has no secret {content!r}.")
        return (secrets or {})[content]
    if mark not in _READERS:
        raise ValueError(f"{mark} is no mark. Use one of {', '.join(sorted(_READERS))}, $secret.")
    return _READERS[mark](content)


def wire(value: Any) -> str:
    """Returns the JSON text of a resolved value, with every digit of its numbers."""
    if isinstance(value, dict):
        return "{" + ",".join(f"{_text(name)}:{wire(item)}" for name, item in value.items()) + "}"
    if isinstance(value, list):
        return "[" + ",".join(wire(item) for item in value) + "]"
    if isinstance(value, Decimal):
        if not value.is_finite():
            raise ValueError(f"JSON has no number {value}.")
        return str(value)
    if isinstance(value, bytes):
        raise TypeError("A JSON text cannot hold bytes that are not valid UTF-8.")
    return json.dumps(value, ensure_ascii=False, allow_nan=False)


def same(left: Any, right: Any) -> bool:
    """True if two resolved values are equal as JSON, with numbers compared by their exact value."""
    if isinstance(left, bool) or isinstance(right, bool):
        return left is right
    if isinstance(left, int | float | Decimal) and isinstance(right, int | float | Decimal):
        return _number(left) == _number(right)
    if isinstance(left, dict) and isinstance(right, dict):
        return left.keys() == right.keys() and all(same(left[k], right[k]) for k in left)
    if isinstance(left, list) and isinstance(right, list):
        return len(left) == len(right) and all(map(same, left, right))
    return type(left) is type(right) and left == right


def same_result(expected: Any, found: Any, defaults: dict[str, list[Any]]) -> bool:
    """True if a result is the expected one.

    A name that is missing or null in the expected result can be missing in the found one, null, or
    one of the values that `defaults` has for the name. Two times are equal at the same moment.
    """
    if isinstance(expected, dict) and isinstance(found, dict):
        return all(
            _same_field(name, expected.get(name), found.get(name), defaults)
            for name in expected | found
        )
    if isinstance(expected, list) and isinstance(found, list):
        return len(expected) == len(found) and all(
            same_result(one, other, defaults) for one, other in zip(expected, found, strict=True)
        )
    if isinstance(expected, str) and isinstance(found, str) and expected != found:
        moment = _moment(expected)
        return moment is not None and moment == _moment(found)
    return same(expected, found)


def encoded(data: bytes) -> str:
    """Returns the content of the mark `$bytes`."""
    return base64.b64encode(data).decode("ascii")


def _same_field(name: str, expected: Any, found: Any, defaults: dict[str, list[Any]]) -> bool:
    if expected is None:
        return found is None or any(same(found, value) for value in defaults.get(name, []))
    return same_result(expected, found, defaults)


def _mark(value: dict[str, Any]) -> str | None:
    names = list(value)
    return names[0] if len(names) == 1 and names[0].startswith("$") else None


def _whole(content: str) -> int:
    if not re.fullmatch(r"-?\d+", content):
        raise ValueError(f"$int needs digits, and not {content!r}.")
    return int(content)


def _fraction(content: str) -> Decimal:
    if content not in ("nan", "inf", "-inf") and not re.fullmatch(
        r"-?\d+(\.\d+)?([eE][+-]?\d+)?", content
    ):
        raise ValueError(f"$float needs a number, nan, inf or -inf, and not {content!r}.")
    return Decimal(content)


def _data(content: dict[str, Any]) -> dict[str, Any]:
    return {name: resolve(item) for name, item in content.items()}


_READERS: dict[str, Callable[[Any], Any]] = {
    "$int": _whole,
    "$float": _fraction,
    "$bytes": base64.b64decode,
    "$data": _data,
    "$secret_value": str,
}


def _number(value: float | Decimal) -> Decimal:
    return Decimal(repr(value)) if isinstance(value, float) else Decimal(value)


def _text(value: str) -> str:
    return json.dumps(value, ensure_ascii=False)


def _moment(text: str) -> datetime | None:
    if not _TIME.fullmatch(text):
        return None
    found = datetime.fromisoformat(text)
    return found.replace(tzinfo=UTC) if found.tzinfo is None else found


def _no_constant(name: str) -> None:
    raise ValueError(f"{name} is no JSON.")
