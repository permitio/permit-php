"""What the specs say about the parameters and the successful reply of an operation."""

from permit_specs import schemas
from permit_specs.jsontext import Json

JSON = "application/json"
NONE = "none"
ONE = "one"
LIST = "list"
PAGE = "page"


class Contract:
    """Collects what one or more specs say about one operation."""

    def __init__(self) -> None:
        self._replies: set[str] = set()
        self._required: set[str] = set()

    def add(self, definition: Json, spec: Json) -> None:
        """Adds what one spec says. Both PDPs can serve the same operation."""
        for status, reply in definition.get("responses", {}).items():
            if status.startswith("2"):
                self._replies.update(reply_shapes(reply, spec))
        for parameter in definition.get("parameters", []):
            # The route shows the parameters of the path.
            if parameter.get("required") and parameter["in"] != "path":
                self._required.add(f"{parameter['in']} {parameter['name']}")

    def reply(self) -> str | None:
        """Returns none, one, list or page, or None if the specs leave it open.

        It is none if any successful reply has no body, because a caller cannot count on one. It
        is page for a list or a page, because an SDK reads both in the same way. Any other mix is
        no form that a row can have, so the text names its parts.
        """
        if NONE in self._replies:
            return NONE
        if self._replies == {LIST, PAGE}:
            return PAGE
        return " or ".join(sorted(self._replies)) or None

    def requires(self) -> str | None:
        """Returns the required parameters outside the path, or None if there are none."""
        return ", ".join(sorted(self._required)) or None


def reply_shapes(reply: Json, spec: Json) -> set[str]:
    """Returns the forms that the body of one reply can have."""
    content = reply.get("content")
    if content is None:
        return {NONE}
    if JSON not in content:
        return set(content)
    return _shapes(content[JSON]["schema"], spec)


def _shapes(schema: Json, spec: Json) -> set[str]:
    if "anyOf" in schema:
        return set().union(*(_shapes(form, spec) for form in schema["anyOf"]))
    if "$ref" in schema:
        named = schemas.references(schema)
        return set().union(*(_shapes(schemas.all_schemas(spec)[name], spec) for name in named))
    if schemas.is_any(schema):
        return set()
    kind = schema.get("type")
    if kind == "array":
        return {LIST}
    if kind == "null":
        return {"null"}
    return {PAGE if is_page(schema) else ONE}


def is_page(schema: Json) -> bool:
    """Returns whether a schema is an object with the items of a page and their counts."""
    return {"data", "total_count", "page_count"} <= schema.get("properties", {}).keys()
