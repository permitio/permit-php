"""The operations of a spec."""

import re
from collections.abc import Iterator
from dataclasses import dataclass

from permit_specs.jsontext import Json

_METHODS = {"get", "put", "post", "delete", "patch", "head", "options", "trace"}
# Marks a path that takes any method. A correction can use it; OpenAPI has no such key.
_ANY_METHOD = "x-any-method"
_EARLY_ACCESS = re.compile(r"\bEAP\b")


@dataclass(frozen=True)
class Operation:
    """One operation of a spec.

    Attributes:
        route: the method and the path, as the spec writes them.
        definition: the operation as the spec has it.
    """

    route: str
    definition: Json

    @property
    def id(self) -> str | None:
        """The operationId."""
        return self.definition.get("operationId")

    @property
    def stage(self) -> str:
        """`deprecated` if marked so, `early-access` if the summary or a tag says EAP, or `ga`."""
        if self.definition.get("deprecated"):
            return "deprecated"
        texts = [self.definition.get("summary") or "", *self.definition.get("tags", [])]
        return "early-access" if any(_EARLY_ACCESS.search(text) for text in texts) else "ga"


def operations(spec: Json) -> Iterator[Operation]:
    """Yields the operations of a spec, in its order."""
    for path, item in spec["paths"].items():
        for key, definition in item.items():
            if key in _METHODS or key == _ANY_METHOD:
                method = "ANY" if key == _ANY_METHOD else key.upper()
                yield Operation(f"{method} {path}", definition)
