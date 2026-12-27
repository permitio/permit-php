"""Reads JSON documents and writes them in one fixed form."""

import hashlib
import json
from pathlib import Path
from typing import Any

Json = dict[str, Any]


def parse(text: str) -> Any:
    """Returns the value of a JSON text, and refuses a name that an object has twice."""
    return json.loads(text, object_pairs_hook=unique)


def read(path: Path) -> Json:
    """Returns the JSON object in a file."""
    try:
        value = parse(path.read_text(encoding="utf-8"))
    except ValueError as error:
        raise ValueError(f"{path.name} is no valid JSON: {error}") from error
    if not isinstance(value, dict):
        raise ValueError(f"{path.name} must hold a JSON object.")
    return value


def write(value: Any, *, sort_keys: bool = False) -> str:
    """Returns a value as JSON with two spaces for each level and a newline at the end."""
    text = json.dumps(value, indent=2, ensure_ascii=False, allow_nan=False, sort_keys=sort_keys)
    return text.replace("\u2028", "\\u2028").replace("\u2029", "\\u2029") + "\n"


def sha256(text: str) -> str:
    """Returns the SHA-256 of a text in UTF-8, in hexadecimal."""
    return hashlib.sha256(text.encode()).hexdigest()


def unique(pairs: list[tuple[str, Any]]) -> Json:
    """Returns the names and values of a JSON object, and refuses a name that it has twice."""
    found = dict(pairs)
    if len(found) != len(pairs):
        names = [name for name, _ in pairs]
        twice = sorted({name for name in names if names.count(name) > 1})
        raise ValueError(f"an object has the name {', '.join(twice)} twice")
    return found
