"""The part of a spec that the SDKs cover, as models.json shows it."""

from dataclasses import dataclass

from permit_specs import model_rules, schemas
from permit_specs.jsontext import Json
from permit_specs.model_rules import ModelRules


@dataclass(frozen=True)
class SpecPart:
    """The part of one spec that the SDKs cover.

    Attributes:
        name: the name of the pinned spec.
        prefix: what models.json writes before the name of a schema of this spec.
        spec: the corrected spec.
        routes: the covered operations that this spec describes.
        calls: for each covered operation its name, such as `users.list`, and its definition.
        early_access: the calls that can still change.
        cleared: the fields of requests that null clears.
    """

    name: str
    prefix: str
    spec: Json
    routes: frozenset[str]
    calls: dict[str, Json]
    early_access: set[str]
    cleared: set[str]


class SpecView:
    """Answers what the models show of the schemas of one spec."""

    def __init__(self, part: SpecPart, rules: ModelRules) -> None:
        self.part = part
        self.rules = rules
        self.schemas = schemas.all_schemas(part.spec)

    def key(self, schema: str) -> str:
        """Returns the name that models.json has for a schema."""
        return self.part.prefix + schema

    def rule(self, schema: str) -> Json:
        """Returns the row of models.json for a schema."""
        return self.rules.model(self.key(schema))

    def is_omitted(self, form: Json) -> bool:
        """Returns whether a form is a schema that models.json leaves out."""
        return "$ref" in form and all(
            self.rule(name).get("as") == model_rules.OMITTED for name in schemas.references(form)
        )

    def shown(self, schema: str) -> Json:
        """Returns the fields that the API documents and models.json does not leave out."""
        return {
            name: definition
            for name, definition in schemas.shown_properties(self.schemas[schema]).items()
            if self.rules.kind(f"{self.key(schema)}.{name}") != model_rules.OMITTED
        }

    def without_page(self, schema: str) -> list[str]:
        """Returns a schema, or what a page of the API is a list of."""
        if self.rule(schema).get("as") == model_rules.PAGE:
            return schemas.references(self.page_items(schema))
        return [schema]

    def page_items(self, schema: str) -> Json:
        """Returns what the items of a page are."""
        shown = {name: schemas.form(value) for name, value in self.shown(schema).items()}
        # Only some pages have pagination_count. It repeats the total, up to a limit.
        counts = {name: form for name, form in shown.items() if name != "data"}
        counts.pop("pagination_count", None)
        if not shown.get("data", "").startswith("[") or counts != {
            "page_count": "integer",
            "total_count": "integer",
        }:
            self.rules.problem(
                f"{self.key(schema)} is not a list with its counts any more: {shown}. Change how"
                " the SDKs read a page, then the kit."
            )
            return {}
        return self.schemas[schema]["properties"]["data"]["items"]
