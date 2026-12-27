"""Plans the models of one spec, and says which of them each operation sends and returns.

It follows only the fields that the models show, from the operations that the SDKs cover.
"""

import re
from collections.abc import Iterable
from typing import Any

from permit_specs import contract, model_rules, schemas
from permit_specs.jsontext import Json
from permit_specs.model_rules import ModelRules
from permit_specs.spec_view import SpecPart, SpecView
from permit_specs.uses import Use, Uses
from permit_specs.value_types import (
    ANY,
    InlineEnum,
    ValueTypes,
    constraints,
    default,
    has_any_content,
)


class ModelPlan:
    """The models of one spec. Read them only if the rules have no problem.

    Args:
        part: the part of the spec that the SDKs cover.
        rules: what models.json says.
        only: the one model that a call returns, for each call whose reply has several forms.
    """

    def __init__(self, part: SpecPart, rules: ModelRules, only: dict[str, str]) -> None:
        self.models: list[Json] = []
        self._part = part
        self._rules = rules
        self._view = SpecView(part, rules)
        self._uses = Uses(self._view, only)
        self.types = ValueTypes(self._view)
        for schema in sorted(self._uses.of):
            self._add(schema, self._uses.of[schema])
        for name, enum in self.types.inline_enums.items():
            self.models.append(self._inline_enum(name, enum))

    def body(self, definition: Json) -> Json | None:
        """Returns what the body of a request is, or None if the operation has none."""
        content = definition.get("requestBody", {}).get("content")
        if content is None:
            return None
        schema = content[contract.JSON]["schema"]
        required = definition["requestBody"].get("required", False)
        if "$ref" in schema:
            name = schemas.references(schema)[0]
            if self._view.rule(name).get("as") == model_rules.LIST:
                field_name, definition = next(iter(self._view.shown(name).items()))
                value = self.types.of(
                    f"{self._view.key(name)}.{field_name}", field_name, definition
                )
                return {
                    "form": "wrapped_list",
                    "field": field_name,
                    "type": value,
                    "constraints": constraints(definition),
                    "required": required,
                }
        value = self.types.of("The request", "body", schema)
        return {
            "form": "list" if value["kind"] == "list" else "one",
            "field": None,
            "type": value,
            "constraints": constraints(schema),
            "required": required,
        }

    def reply(self, definition: Json, *, paged: bool, only: str | None = None) -> Json:
        """Returns what a successful reply is.

        Args:
            definition: the operation.
            paged: whether the call asks for one page of a list.
            only: the model that the call gets, if the spec also has others for parameters that
                no SDK sends.
        """
        statuses, shapes, items = [], set(), []
        for status, reply in definition["responses"].items():
            if not status.startswith("2"):
                continue
            statuses.append(int(status))
            content = reply.get("content", {}).get(contract.JSON)
            if content is None:
                shapes.add("no_body")
                continue
            for form in schemas.forms(content["schema"]):
                shape, value = self._reply_form(form)
                if only is not None and value != {"kind": "model", "name": only}:
                    continue
                shapes.add(shape)
                if value is not None and value not in items:
                    items.append(value)
        kind, value = "none", None
        if len(items) == 1 and "no_body" not in shapes:
            kind, value = "one", items[0]
            if shapes & {"list", "page"}:
                kind = "page" if paged else "list"
                value = {"kind": kind, "items": items[0]}
        elif len(items) > 1:
            self._rules.problem(f"A reply has several forms: {items}")
        return {
            "form": kind,
            "type": value,
            "shapes": sorted(shapes),
            "statuses": sorted(set(statuses)),
        }

    def _reply_form(self, form: Json) -> tuple[str, Json | None]:
        """Returns the shape of a reply, and the type of it or of its items."""
        if "$ref" in form:
            name = schemas.references(form)[0]
            kind = self._view.rule(name).get("as")
            if kind == model_rules.EMPTY:
                return "empty_object", None
            if kind == model_rules.PAGE:
                return "page", self.types.of(name, "data", self._view.page_items(name))
        value = self.types.of("The reply", "body", form)
        return ("list", value["items"]) if value["kind"] == "list" else ("object", value)

    def _add(self, schema: str, use: Use) -> None:
        rule, definition = self._view.rule(schema), self._view.schemas[schema]
        key, kind = self._view.key(schema), rule.get("as")
        if "enum" not in definition and not _has_fixed_fields(definition):
            self._rules.problem(f"{key} is not an object with fixed fields: {definition}")
            return
        if kind == model_rules.EMPTY and schemas.shown_properties(definition):
            self._rules.problem(f"{key} has fields now. Give it a name in models.json.")
        if kind == model_rules.LIST:
            self._check_list_body(schema, use)
        if "name" not in rule:
            return
        base = self._model_base(rule["name"], schema, use, internal=kind == model_rules.INTERNAL)
        doc = " ".join(filter(None, [self._usage(use), self._rules.note(key)]))
        if "enum" in definition:
            self.models.append({**base, **self._enum(key, doc, definition["enum"])})
            return
        fields = [
            self._field(schema, name, value, use)
            for name, value in self._view.shown(schema).items()
        ]
        self._check_sdk_names(key, fields)
        if use.request:
            missing = set(definition.get("required", [])) - self._view.shown(schema).keys()
            if missing:
                self._rules.problem(
                    f"{key} requires {sorted(missing)}, which the model does not have."
                )
            self._check_required(key, rule, fields)
        self.models.append(
            {
                **base,
                "kind": "object",
                "doc": doc,
                "required_arguments": rule.get("required", []) if use.request else [],
                "fields": sorted(fields, key=lambda item: item["name"]),
            }
        )

    def _model_base(self, name: str, schema: str, use: Use, *, internal: bool = False) -> Json:
        directions = {(True, False): "request", (False, True): "reply", (True, True): "both"}
        return {
            "name": name,
            "spec": self._part.name,
            "schema": schema.removeprefix(self._part.prefix),
            "stage": "ga" if use.released else "early-access",
            "internal": internal,
            "direction": directions[use.request, use.reply],
            "sent_by": sorted(use.sent_by),
            "returned_by": sorted(use.returned_by),
            "part_of": self._parent_names(use),
        }

    def _parent_names(self, use: Use) -> list[str]:
        """Returns the models that hold a schema, without those that callers do not see."""
        rules = [self._view.rule(parent) for parent in use.parents]
        return sorted(rule["name"] for rule in rules if "name" in rule and "as" not in rule)

    def _check_list_body(self, schema: str, use: Use) -> None:
        shown = list(self._view.shown(schema).values())
        if (
            len(shown) != 1
            or shown[0].get("type") != "array"
            or "required" not in self._view.schemas[schema]
            or use.reply
            or schema not in self._uses.roots
        ):
            self._rules.problem(
                f"{self._view.key(schema)} is not a request body with one list that it needs."
            )

    def _check_sdk_names(self, key: str, fields: list[Json]) -> None:
        """Reports a name of a field that the API uses for another field of the same model."""
        names = {field["name"] for field in fields}
        for field in fields:
            if field["sdk_name"] != field["name"] and field["sdk_name"] in names:
                self._rules.problem(
                    f"models.json: {key}.{field['name']} has the name {field['sdk_name']} in an"
                    " SDK, which is another field of the API. Give it a name that no field has."
                )

    def _check_required(self, key: str, rule: Json, fields: list[Json]) -> None:
        expected = sorted(f["name"] for f in fields if f["required"] and not f["nullable"])
        if sorted(rule.get("required", [])) != expected:
            self._rules.problem(
                f"models.json: required of {key} must list {expected}, in the order in which a"
                " caller gives them."
            )

    def _field(self, schema: str, name: str, definition: Json, use: Use) -> Json:
        rules, path = self._rules, f"{self._view.key(schema)}.{name}"
        is_boolean = all(form.get("type") == "boolean" for form in schemas.forms(definition))
        if not is_boolean:
            rules.check_sensitive(path, name, definition)
        rules.check_shown(path, definition)
        kind = rules.kind(path)
        value = self.types.of(path, name, definition)
        if use.request and value == ANY:
            rules.problem(f"{path} can be anything, also in a request.")
        if use.request and value == {"kind": "date-time"}:
            rules.problem(f"{path} is a time in a request, which no SDK writes yet.")
        redacted = kind == model_rules.REDACTED
        if not is_boolean and rules.redacts_personal_data(path, name):
            redacted = True
        # Any other row of the field itself has decided about its content.
        if kind in (None, model_rules.OBJECT) and has_any_content(value):
            redacted |= rules.redacts_any_content(path, name)
        listed = name in self._view.schemas[schema].get("required", [])
        required = listed or kind == model_rules.REQUIRED
        return {
            "name": name,
            "sdk_name": rules.sdk_name(path, name),
            "doc": self._field_doc(path, definition),
            "type": value,
            "required": required,
            "nullable": schemas.is_nullable(definition),
            "default": None if required else _default(definition, value, use),
            "clears": use.request and path in self._part.cleared,
            "secret": kind == model_rules.SECRET,
            "redacted": redacted,
            "only_some_calls": rules.only_some_calls_return(self._view.key(schema), name),
            "constraints": constraints(definition),
            "refuses": rules.refuses(path) if use.request else [],
        }

    def _field_doc(self, path: str, definition: Json) -> str:
        note = self._rules.note(path)
        description = _paragraphs(self._rules.spell(definition.get("description", "")))
        # The descriptions of the PDP specs are a few words, which a note says too.
        if note and self._part.prefix:
            return note
        return "\n\n".join(filter(None, [note, description]))

    def _usage(self, use: Use) -> str:
        sentences = []
        if use.sent_by:
            sentences.append(f"Sent by {_some(use.sent_by)}.")
        if use.returned_by:
            sentences.append(f"Returned by {_some(use.returned_by)}.")
        if not sentences and use.parents:
            sentences.append(f"A part of {_some(self._parent_names(use))}.")
        return " ".join(sentences)

    def _inline_enum(self, name: str, enum: InlineEnum) -> Json:
        """Returns the model of a list of values that belongs to some fields."""
        use = Use()
        for path in enum.paths:
            schema = path.rpartition(".")[0].removeprefix(self._part.prefix)
            use.add(self._uses.of[schema])
            use.parents.add(schema)
        first = min(enum.paths)
        return {
            **self._model_base(name, first, use),
            **self._enum(name, f"A value of `{first.rpartition('.')[2]}`.", enum.values),
        }

    def _enum(self, key: str, doc: str, values: list[str]) -> Json:
        """Returns what only a model of an enum has. `key` starts the notes of its values."""
        value_docs = {value: self._rules.note(f"{key}.{value}") for value in values}
        return {"kind": "enum", "doc": doc, "values": values, "value_docs": value_docs}


def _default(definition: Json, value: Json, use: Use) -> Any:
    """Returns the default of the spec, or None if it has none that an SDK can use.

    Null in a reply can say something of its own, such as a proxy config without a credential, and
    an object with a model has no empty form. Lists and maps have one.
    """
    has_empty_form = value["kind"] in ("list", "map")
    says_something = value["kind"] == "model" or schemas.is_nullable(definition)
    if use.reply and says_something and not has_empty_form:
        return None
    return default(definition)


def _has_fixed_fields(definition: Json) -> bool:
    others = {"patternProperties", "anyOf", "oneOf", "allOf"} & definition.keys()
    return (
        definition.get("type") == "object"
        and not definition.get("additionalProperties")
        and not others
    )


def _some(names: Iterable[str]) -> str:
    """Names up to three calls or models, and says how many more there are."""
    links = [f"[[{name}]]" for name in sorted(names)]
    if len(links) > 3:
        return f"{', '.join(links[:3])} and {len(links) - 3} more"
    if len(links) < 2:
        return "".join(links)
    return f"{', '.join(links[:-1])} or {links[-1]}"


def _paragraphs(text: str) -> str:
    """Returns a text without the line breaks and the indentation that its source had."""
    found = (" ".join(part.split()) for part in re.split(r"\n\s*\n", text))
    return "\n\n".join(filter(None, found))
