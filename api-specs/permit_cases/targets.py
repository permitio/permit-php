"""Request targets: how a client writes a key or a query, and how a target is taken apart."""

import re
from urllib.parse import unquote_to_bytes

_PLAIN = frozenset(b"ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-._~")
_PARAMETER = re.compile(r"\{(\w+)\}")


def encode(text: str) -> str:
    """Returns a text as one segment of a path, or as a name or value of a query."""
    return "".join(chr(b) if b in _PLAIN else f"%{b:02X}" for b in text.encode())


def decode(text: str) -> str:
    """Returns the text of an encoded segment, name or value."""
    return unquote_to_bytes(text).decode("utf-8")


def target(path: str, keys: dict[str, str], query: list[tuple[str, str]]) -> str:
    """Returns the target for a path such as `/users/{user_id}`, the keys and the query."""
    filled = _PARAMETER.sub(lambda found: encode(keys[found[1]]), path)
    pairs = "&".join(f"{encode(name)}={encode(value)}" for name, value in query)
    return f"{filled}?{pairs}" if pairs else filled


def split(text: str) -> tuple[str, list[tuple[str, str]]]:
    """Returns the path and the encoded pairs of the query, sorted by name.

    Pairs with the same name keep their order.
    """
    path, _, query = text.partition("?")
    pairs = [tuple(pair.partition("=")[::2]) for pair in query.split("&")] if query else []
    return path, sorted(pairs, key=lambda pair: pair[0])


def keys_in(path: str, template: str) -> dict[str, str] | None:
    """Returns the decoded keys of a path, or None if it does not fit the template."""
    pattern = "".join(
        f"(?P<{part[1:-1]}>[^/]*)" if part.startswith("{") else re.escape(part)
        for part in re.split(r"(\{\w+\})", template)
    )
    found = re.fullmatch(pattern, path)
    return {name: decode(value) for name, value in found.groupdict().items()} if found else None
