"""Says of which type a value is, in the words of the IR."""

from dataclasses import dataclass, field
from typing import Any

from permit_specs import model_rules, schemas
from permit_specs.jsontext import Json
from permit_specs.spec_view import SpecView

_CONSTRAINTS = (
    "exclusiveMaximum",
    "exclusiveMinimum",
    "format",
    "maxItems",
    "maxLength",
    "maximum",
    "minItems",
    "minLength",
    "minimum",
    "pattern",
)
# The kind of the type says these.
_KIND_FORMATS = {"date-time", "uuid", "password", "int32", "int64"}
ANY = {"kind": "any"}
_ANY_OBJECT = {"kind": "map", "values": ANY}
TEXT = {"kind": "string"}
_ONE_OR_SEVERAL = (
    "One text or a list of texts. Write a list. Read one text as a list with one text."
)
_LIST_OR_PAGE = "A plain list, or a page with the list in `data`. Read both, and take the items."


@dataclass
class InlineEnum:
    """A list of values that belongs to some fields, and is no schema of the spec."""

    values: list[str]
    paths: set[str] = field(default_factory=set)


class ValueTypes:
    """Reads the types of one spec, and keeps the lists of values that it finds in fields."""

    def __init__(self, view: SpecView) -> None:
        self.inline_enums: dict[str, InlineEnum] = {}
        self._view = view
        self._rules = view.rules

    def of(self, path: str, name: str, definition: Json) -> Json:
        """Returns the type of a value.

        Args:
            path: the schema and the field, as models.json names them.
            name: the name of the field.
            definition: what the spec says about the value.
        """
        kind = self._rules.kind(path)
        found = schemas.forms(definition)
        if schemas.is_any(definition):
            return ANY
        if kind == model_rules.OBJECT:
            if not all("$ref" in form or form.get("type") == "object" for form in found):
                self._rules.problem(f"{path} is not an object any more: {definition}")
            return _ANY_OBJECT
        if kind == model_rules.ENUM:
            return self._inline_enum(path, found[0])
        found = [form for form in found if not self._view.is_omitted(form)]
        if not found:
            self._rules.problem(f"{path} holds only what models.json leaves out.")
            return TEXT
        if len(found) == 1:
            return self._single_type(path, name, found[0])
        if all(form.get("type") == "string" for form in found):
            return TEXT
        types = [self._single_type(path, name, form) for form in found]
        rule = self._rules.field_value(path, "rule")
        if rule is not None:
            name = self._rules.field_value(path, "name")
            return {"kind": "union", "name": name, "options": _unique(types), "rule": rule}
        if types == [TEXT, {"kind": "list", "items": TEXT}]:
            return {"kind": "union", "name": None, "options": types, "rule": _ONE_OR_SEVERAL}
        listed, paged = types[0], types[-1]
        if listed["kind"] == "list" and paged == {"kind": "page", "items": listed["items"]}:
            return {"kind": "union", "name": None, "options": types, "rule": _LIST_OR_PAGE}
        self._rules.problem(f"{path} has several forms. Choose one in models.json: {definition}")
        return TEXT

    def _single_type(self, path: str, name: str, form: Json) -> Json:
        if "$ref" in form:
            return self._named_type(path, schemas.references(form)[0])
        if form.get("enum") and self._rules.kind(path) is None:
            self._rules.problem(
                f"{path} has its own list of values. Name its model in models.json."
            )
        match form.get("type"):
            case "string":
                spec_format = form.get("format")
                return {"kind": spec_format} if spec_format in ("date-time", "uuid") else TEXT
            case "integer" | "number" | "boolean" as kind:
                return {"kind": kind}
            case "array":
                return {"kind": "list", "items": self._item(path, name, form["items"])}
            case "object":
                return self._map_type(path, name, form)
            case kind:
                self._rules.problem(f"{path} has a type that the kit does not know: {kind}")
                return TEXT

    def _named_type(self, path: str, schema: str) -> Json:
        rule = self._view.rule(schema)
        if rule.get("as") == model_rules.PAGE:
            items = self._view.page_items(schema)
            return {"kind": "page", "items": self.of(schema, "data", items)}
        if "name" not in rule:
            self._rules.problem(f"{path} holds {self._view.key(schema)}, which has no model.")
            return TEXT
        kind = "enum" if "enum" in self._view.schemas[schema] else "model"
        return {"kind": kind, "name": rule["name"]}

    def _item(self, path: str, name: str, definition: Json) -> Json:
        """Returns the type of the values in a list or a map, which cannot hold null."""
        if schemas.is_nullable(definition):
            self._rules.problem(f"{path} holds values that can be null, which no SDK reads.")
        return self.of(path, name, definition)

    def _map_type(self, path: str, name: str, form: Json) -> Json:
        if "properties" in form:
            self._rules.problem(f"{path} is an object without a name: {form}")
        values = form.get("additionalProperties")
        patterns = form.get("patternProperties")
        if patterns is not None:
            if len(patterns) != 1 or isinstance(values, dict):
                self._rules.problem(f"{path} is a map with several kinds of keys: {form}")
            values = next(iter(patterns.values()))
        # A map with values of several types, or of any type, is an object with any content.
        if not isinstance(values, dict) or not values or "anyOf" in values:
            return _ANY_OBJECT
        return {"kind": "map", "values": self._item(path, name, values)}

    def _inline_enum(self, path: str, form: Json) -> Json:
        name = self._rules.field_value(path, "name")
        known = self.inline_enums.setdefault(name, InlineEnum(form["enum"]))
        if known.values != form["enum"]:
            self._rules.problem(f"{path} has other values than the rest of {name}.")
        known.paths.add(path)
        return {"kind": "enum", "name": name}


def constraints(definition: Json) -> Json:
    """Returns the limits that the spec sets for a value, with those of the values in it.

    A value with several forms has none, because each form has its own.
    """
    found = schemas.forms(definition)
    if len(found) != 1:
        return {}
    form = found[0]
    result = {key: form[key] for key in _CONSTRAINTS if key in form}
    if result.get("format") in _KIND_FORMATS:
        del result["format"]
    keys = form.get("propertyNames", {})
    if "patternProperties" in form:
        keys = {"pattern": next(iter(form["patternProperties"]))}
        inner = next(iter(form["patternProperties"].values()))
    else:
        inner = form.get("items", form.get("additionalProperties"))
    if "pattern" in keys:
        result["keys"] = {"pattern": keys["pattern"]}
    if isinstance(inner, dict) and (limits := constraints(inner)):
        result["items"] = limits
    return dict(sorted(result.items()))


def default(definition: Json) -> Any:
    """Returns the default of the spec, or None if it has none.

    An object with defaults of its own is left out: they are those of its own model.
    """
    value = definition.get("default")
    return None if isinstance(value, dict) and value else value


def has_any_content(value: Json) -> bool:
    """Returns whether a value can hold anything: any JSON, or texts deeper than in one list."""
    kind = value["kind"]
    if kind == "any":
        return True
    if kind == "map":
        return value["values"] == TEXT or has_any_content(value["values"])
    if kind == "list":
        inner = value["items"]
        return inner == {"kind": "list", "items": TEXT} or has_any_content(inner)
    return False


def _unique(types: list[Json]) -> list[Json]:
    return [value for index, value in enumerate(types) if value not in types[:index]]
