"""Finds the schemas that the covered operations send and return."""

from collections.abc import Iterable
from dataclasses import dataclass, field

from permit_specs import contract, model_rules, schemas
from permit_specs.jsontext import Json
from permit_specs.spec_view import SpecView


@dataclass
class Use:
    """Where a schema is used.

    Attributes:
        request: whether a request can hold it.
        reply: whether a reply can hold it.
        released: whether a call that is not early access holds it.
        sent_by: the calls whose body it is.
        returned_by: the calls that return it to the caller.
        parents: the schemas that hold it.
    """

    request: bool = False
    reply: bool = False
    released: bool = False
    sent_by: set[str] = field(default_factory=set)
    returned_by: set[str] = field(default_factory=set)
    parents: set[str] = field(default_factory=set)

    def add(self, other: "Use") -> None:
        """Adds where another use is, without its calls and parents."""
        self.request |= other.request
        self.reply |= other.reply
        self.released |= other.released


class Uses:
    """The schemas of one spec that the covered operations hold, each with its use.

    Args:
        view: the spec.
        only: the one model that a call returns, for each call whose reply has several forms.
    """

    def __init__(self, view: SpecView, only: dict[str, str]) -> None:
        self.of: dict[str, Use] = {}
        self.roots: set[str] = set()
        self._view = view
        self._only = only
        for call, definition in view.part.calls.items():
            self._find_uses(call, definition)

    def _find_uses(self, call: str, definition: Json) -> None:
        released = call not in self._view.part.early_access
        for parameter in definition.get("parameters", []):
            if parameter["in"] == "query":
                for name in schemas.references(parameter["schema"]):
                    self._visit(name, Use(request=True, released=released), set())
                    self.of[name].sent_by.add(call)
        for name in self._root_names(definition.get("requestBody", {})):
            self.roots.add(name)
            self._visit(name, Use(request=True, released=released), set())
            for sent in self._seen_by_callers(name):
                self.of[sent].sent_by.add(call)
        replies = [
            reply for status, reply in definition["responses"].items() if status.startswith("2")
        ]
        # A call with a reply that can have no body returns nothing.
        returns = all(contract.JSON in reply.get("content", {}) for reply in replies)
        for name in [name for reply in replies for name in self._root_names(reply)]:
            self.roots.add(name)
            self._visit(name, Use(reply=True, released=released), set())
            if returns and self._only.get(call) in (None, self._view.rule(name).get("name")):
                for returned in self._seen_by_callers(name):
                    self.of[returned].returned_by.add(call)

    def _seen_by_callers(self, schema: str) -> set[str]:
        """Returns a schema, and if callers do not see its model also what it holds."""
        seen = {schema}
        if self._view.rule(schema).get("as") in (model_rules.LIST, model_rules.INTERNAL):
            for name in schemas.references(self._view.shown(schema)):
                if name in self.of:
                    seen |= self._seen_by_callers(name)
        return seen

    def _root_names(self, body: Json) -> Iterable[str]:
        """Returns the schemas that a body is, or is a list or a page of."""
        content = body.get("content", {}).get(contract.JSON)
        if content is None:
            return []
        found: set[str] = set()
        for form in schemas.forms(content["schema"]):
            if not self._view.is_omitted(form):
                for name in schemas.references(form):
                    found.update(self._view.without_page(name))
        return sorted(found)

    def _visit(self, schema: str, how: Use, seen: set[str]) -> None:
        if schema in seen:
            return
        seen.add(schema)
        self.of.setdefault(schema, Use()).add(how)
        for name, definition in self._view.shown(schema).items():
            if self._view.rules.kind(f"{self._view.key(schema)}.{name}") == model_rules.OBJECT:
                continue
            for child in schemas.references(definition):
                for item in self._view.without_page(child):
                    self._visit(item, how, seen)
                    self.of[item].parents.add(schema)
