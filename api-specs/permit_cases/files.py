"""The files of conformance/: their form, how they are written, and how they are read."""

import json
from pathlib import Path
from typing import Any

from permit_cases import marks
from permit_specs.jsontext import Json

FORMAT = 1
FILE_KEYS = ("format", "about", "secrets", "reasons", "defaults", "cases")
REQUIRED_KEYS = ("id", "operation", "do", "args", "request", "reply")
CASE_KEYS = (
    "id",
    "operation",
    "do",
    "about",
    "client",
    "derive",
    "repeat",
    "take",
    "args",
    "request",
    "reply",
    "ok",
    "fail",
    "hides",
    "may_skip",
)
SECRETS = {"api_key": "conformance-key-0123456789", "elements": "elements-token-0123456789"}
REASONS = {
    "typed": "The types of the language do not let a caller write this call.",
    "wide_integers": "The language has no whole number above 2^63 - 1 that keeps every digit.",
    "finite_numbers": "The language has no such number.",
    "null_left_out": "The SDK documents that null means not set here, as the API takes it.",
    "valid_text": "The language has no text that is not valid Unicode.",
}


def document(about: str, cases: list[Json], defaults: Json) -> Json:
    """Returns the content of one file. It names only the reasons that a case of it uses."""
    used = {reason for case in cases for reason in case.get("may_skip", [])}
    return {
        "format": FORMAT,
        "about": about,
        "secrets": SECRETS,
        "reasons": {name: text for name, text in REASONS.items() if name in used},
        "defaults": defaults,
        "cases": [{name: case[name] for name in CASE_KEYS if name in case} for case in cases],
    }


def write(content: Json) -> str:
    """Returns the text of a file: each field of a case is one line."""
    head = [f"  {_compact(name)}: {_compact(content[name])}," for name in FILE_KEYS[:-1]]
    cases = [_case(case) for case in content["cases"]]
    return "\n".join(["{", *head, '  "cases": [', ",\n".join(cases), "  ]", "}", ""])


def read(directory: Path) -> dict[str, Json]:
    """Returns the content of every case file by its name, with every number exact."""
    return {
        path.name: marks.parse(path.read_text(encoding="utf-8"))
        for path in sorted(directory.glob("*.json"))
    }


def one_or_many(value: Any) -> list[Any]:
    """Returns the requests or the replies of a case as a list."""
    return value if isinstance(value, list) else [value]


def _case(case: Json) -> str:
    fields = [f"      {_compact(name)}: {_compact(value)}" for name, value in case.items()]
    return "    {\n" + ",\n".join(fields) + "\n    }"


def _compact(value: Any) -> str:
    text = json.dumps(value, ensure_ascii=False, allow_nan=False)
    return text.replace("\u2028", "\\u2028").replace("\u2029", "\\u2029")
