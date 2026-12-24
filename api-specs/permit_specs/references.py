"""The links between the texts of the IR: `[[users.list]]`, `[[UserRead]]`, `[[UserRead.email]]`."""

import re
from collections.abc import Callable, Iterator
from typing import Any

from permit_specs.jsontext import Json

_LINK = re.compile(r"\[\[([^\[\]]*)\]\]")


def render(text: str, link: Callable[[str, str | None], str]) -> str:
    """Returns a text with each link in the form that a language wants.

    Args:
        text: a text of the IR.
        link: gets the two parts of a link, such as `users` and `list`, or `UserRead` and `email`,
            or a model and None. It returns what to write in place of the link.
    """

    def replace(match: re.Match[str]) -> str:
        owner, _, member = match[1].partition(".")
        return link(owner, member or None)

    return _LINK.sub(replace, text)


def check(ir: Json) -> list[str]:
    """Returns a problem for each link of the IR that leads nowhere."""
    known = set(_targets(ir))
    found = {name for text in _texts(ir) for name in _LINK.findall(text)}
    return [f"A text links to [[{name}]], which does not exist." for name in sorted(found - known)]


def _targets(ir: Json) -> Iterator[str]:
    for operation in ir["operations"]:
        service = operation["service"]
        yield f"{service}.{operation['method']}"
        if operation["paging"] and operation["paging"]["iterator"]:
            yield f"{service}.{operation['paging']['iterator']['name']}"
    for helper in ir["helpers"]:
        yield from helper["names"]
    for model in ir["models"]:
        if not model["internal"]:
            yield model["name"]
            yield from (f"{model['name']}.{field['name']}" for field in model.get("fields", []))


def _texts(value: Any) -> Iterator[str]:
    if isinstance(value, str):
        yield value
    elif isinstance(value, dict):
        for member in value.values():
            yield from _texts(member)
    elif isinstance(value, list):
        for item in value:
            yield from _texts(item)
