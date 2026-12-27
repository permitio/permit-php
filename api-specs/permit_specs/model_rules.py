"""The decisions of models.json: the name of each model, and the fields that need care.

A schema of the API has its own name here. One of a PDP has the name of its spec in front, such as
`pdp-container#User`.
"""

import re
from typing import Any

from permit_specs import schemas
from permit_specs.jsontext import Json

PAGE = "page"
EMPTY = "empty"
LIST = "list"
SAME = "same"
OMITTED = "omitted"
INTERNAL = "internal"
OBJECT = "object"
ENUM = "enum"
SECRET = "secret"
REDACTED = "redacted"
SHOWN = "shown"
REQUIRED = "required"

_DOCUMENT_KEYS = {"names", "notes", "spelling", "refuses", "models", "fields"}
# What an SDK refuses before it sends a value: a blank text, a text with a colon, an empty list.
REFUSALS = {"blank", "colon", "empty"}
_MODEL_KEYS = {"schema", "name", "required", "as", "of", "adds", "differs", "reason"}
_MODEL_KINDS = {None, PAGE, EMPTY, LIST, SAME, OMITTED, INTERNAL}
_NAMED = {None, INTERNAL}
_FIELD_KEYS = {"field", "as", "name", "form", "rule", "reason"}
_FIELD_KINDS = {OMITTED, OBJECT, ENUM, SECRET, REDACTED, SHOWN, REQUIRED}
_FIELDS_WITH_REASON = {OMITTED, OBJECT, SHOWN, REQUIRED}

# Starts a row that hides each field of that name with any content or personal data.
_EVERY_MODEL = "*."
_ONE_OF_TWO_ROWS = (
    " a row in models.json: redacted. Or give the field a row: shown, with its form and a reason."
)

# A field with such a name can hold a credential, so models.json must say what it is.
_SENSITIVE = re.compile(
    "secret|token|passw|credential|private|bearer|auth|jwk|header|cookie|session|invite_code"
    "|signature|certificate|url|(api|access)_?key",
    re.IGNORECASE,
)
# A field with such a name, after its schema, can hold the name of a person or an address.
_PERSONAL = re.compile(
    r"\..*(mail|phone|mobile|avatar|picture|photo|birth|gender|address|nickname|surname"
    r"|(first|last|full|middle|given|family|display|user|member|person)_?name)"
    r"|(User|Member|Person|Invite)[^.]*\.name$",
    re.IGNORECASE,
)


def _word(names: str) -> re.Pattern[str]:
    return re.compile(f"(?<![a-z])({names})s?(?![a-z])")


# As the two before, for names that are also a part of harmless words.
_SENSITIVE_WORD = _word(
    "signing_?key|encryption_?key|ssh_?key|connection_?string|dsn|jwt|passphrase|pwd|otp"
    "|recovery_?code|webhook|uri"
)
_PERSONAL_WORD = _word("ssn|national_?id|passport|dob|birth|tel|street|city|ip|contact")

# Two capitals in a row, unless the second starts a word, as in `UserARead`.
_ACRONYM = re.compile("[A-Z]{2}(?![a-z])")


def _words(name: str) -> str:
    """Returns a name such as clientIP as client_ip."""
    name = re.sub("([a-z0-9])([A-Z])", r"\1_\2", name)
    return re.sub("([A-Z])([A-Z][a-z])", r"\1_\2", name).lower()


class ModelRules:
    """Answers what models.json says, and collects the problems of the models."""

    def __init__(self, document: Json) -> None:
        self._problems: list[str] = []
        self._used: set[str] = set()
        self._models: dict[str, Json] = {}
        self._fields: dict[str, Json] = {}
        self._names: Json = document.get("names", {})
        self._notes: Json = document.get("notes", {})
        self._spelling: Json = document.get("spelling", {})
        self._refuses: Json = document.get("refuses", {})
        if set(document) != _DOCUMENT_KEYS:
            keys = ", ".join(sorted(_DOCUMENT_KEYS))
            self.problem(f"models.json must have exactly the keys {keys}.")
            return
        for row in document["models"]:
            self._add_model(row)
        for schema, row in self.shared().items():
            if self._models.get(row["of"], {}).get("name") is None:
                self.problem(f"models.json: {schema} shares the model {row['of']}, which has none.")
        for row in document["fields"]:
            self._add_field(row)
        for field, refused in self._refuses.items():
            if not set(refused) <= REFUSALS:
                self.problem(f"models.json: {field} refuses something unknown: {refused}")

    def _add_model(self, row: Json) -> None:
        schema, kind, name = row.get("schema"), row.get("as"), row.get("name")
        if (
            not set(row) <= _MODEL_KEYS
            or schema is None
            or kind not in _MODEL_KINDS
            or (kind in _NAMED) != (name is not None)
            or (kind == SAME) != ("of" in row)
            or (kind != SAME and {"adds", "differs"} & row.keys())
        ):
            self.problem(f"models.json has an invalid model: {row}")
            return
        if (kind in (OMITTED, INTERNAL) or "differs" in row) and "reason" not in row:
            self.problem(f"models.json: {schema} needs a reason.")
        if schema in self._models:
            self.problem(f"models.json lists the schema {schema} twice.")
        self._check_name(name)
        self._models[schema] = row

    def _add_field(self, row: Json) -> None:
        field, kind = row.get("field"), row.get("as")
        if (
            not set(row) <= _FIELD_KEYS
            or field is None
            or kind not in _FIELD_KINDS
            or (field.startswith(_EVERY_MODEL) and kind != REDACTED)
            or (kind == SHOWN) != ("form" in row)
            or (kind == ENUM and "name" not in row)
            or ("name" in row and kind not in (ENUM, SECRET))
            or (kind == SECRET and ("rule" in row) != ("name" in row))
            or ("rule" in row and kind != SECRET)
        ):
            self.problem(f"models.json has an invalid field: {row}")
            return
        if kind in _FIELDS_WITH_REASON and "reason" not in row:
            self.problem(f"models.json: {field} needs a reason.")
        if field in self._fields:
            self.problem(f"models.json lists the field {field} twice.")
        if kind == ENUM:
            self._check_name(row["name"])
        self._fields[field] = row

    def _check_name(self, name: str | None) -> None:
        """Names write an acronym as a word, such as ApiKeyRead for the schema APIKeyRead."""
        if name is None:
            return
        if _ACRONYM.search(name):
            self.problem(f"models.json: write the acronym in {name} as a word.")
        if any(row.get("name") == name for row in self._models.values()):
            self.problem(f"models.json uses the name {name} twice.")

    def shared(self) -> dict[str, Json]:
        """Returns the rows of the schemas that share the model of another one."""
        return {schema: row for schema, row in self._models.items() if row.get("as") == SAME}

    def model(self, schema: str) -> Json:
        """Returns the row of a schema, or an empty one after it adds a problem."""
        self._used.add(schema)
        row = self._models.get(schema)
        if row is None:
            self.problem(
                f"The schema {schema} has no row in models.json. If the spec renamed it, keep the"
                " name of the model and change its schema."
            )
            return {}
        return row

    def kind(self, field: str) -> str | None:
        """Returns what models.json says about a field, or None."""
        self._used.add(field)
        return self._fields.get(field, {}).get("as")

    def field_value(self, field: str, key: str) -> Any:
        """Returns a value of the row of a field, or None."""
        return self._fields.get(field, {}).get(key)

    def check_sensitive(self, field: str, name: str, definition: Json) -> None:
        """Adds a problem if a field can hold a credential and nobody has decided what to do."""
        sensitive = (
            _SENSITIVE.search(name)
            or _SENSITIVE_WORD.search(_words(name))
            or schemas.is_password(definition)
        )
        if sensitive and self.kind(field) is None:
            self.problem(
                f"{field} can hold a credential. Give it a row in models.json: secret, redacted or"
                " omitted, or shown with its form and a reason."
            )

    def check_shown(self, field: str, definition: Json) -> None:
        """Adds a problem if a field is shown, and has another form than when that was decided."""
        if self.kind(field) != SHOWN:
            return
        form, decided = schemas.form(definition), self.field_value(field, "form")
        if form != decided:
            self.problem(
                f"{field} is {form} now, and models.json shows it as {decided}. Decide again."
            )

    def redacts_any_content(self, field: str, name: str) -> bool:
        """Returns whether the text form of a model leaves out a field that can hold any content.

        The spec cannot say that it never holds a credential, so models.json must decide for each
        name.
        """
        kind = self.kind(_EVERY_MODEL + name)
        if kind is None:
            self.problem(
                f"{field} can hold any content. Give {_EVERY_MODEL}{name}{_ONE_OF_TWO_ROWS}"
            )
        return kind == REDACTED

    def redacts_personal_data(self, field: str, name: str) -> bool:
        """Returns whether the text form of a model leaves out a field with personal data.

        Its own row decides, or else the row for its name in every model.
        """
        personal = _PERSONAL.search(field) or _PERSONAL_WORD.search(_words(name))
        if not personal or self.kind(field) is not None:
            return False
        kind = self.kind(_EVERY_MODEL + name)
        if kind is None:
            self.problem(
                f"{field} can hold personal data. Give {_EVERY_MODEL}{name}{_ONE_OF_TWO_ROWS}"
            )
        return kind == REDACTED

    def sdk_name(self, field: str, name: str) -> str:
        """Returns the name that an SDK gives a field: for its model, or for its name."""
        for key in (field, name):
            self._used.add(key)
            if key in self._names:
                return self._names[key]
        return name

    def note(self, key: str) -> str:
        """Returns what models.json adds to the docs of a schema or a field, or an empty text."""
        self._used.add(key)
        return self._notes.get(key, "")

    def refuses(self, field: str) -> list[str]:
        """Returns what an SDK refuses as the value of a field."""
        self._used.add(f"{field} in refuses")
        return self._refuses.get(field, [])

    def only_some_calls_return(self, schema: str, name: str) -> bool:
        """Returns whether only some of the calls that return a model return one of its fields."""
        return any(
            row["of"] == schema and name in row.get("adds", []) for row in self.shared().values()
        )

    def spell(self, description: str) -> str:
        """Corrects the spelling of a description, which becomes public documentation."""
        for wrong, right in self._spelling.items():
            if wrong in description:
                self._used.add(wrong)
                description = description.replace(wrong, right)
        return description

    def problem(self, text: str) -> None:
        """Adds a problem."""
        self._problems.append(text)

    def problems_so_far(self) -> list[str]:
        """Returns the problems until now, without those of unused rows."""
        return list(self._problems)

    def problems(self) -> list[str]:
        """Returns every problem, with those of the rows that nothing used."""
        rows = [*self._models, *self._fields, *self._names, *self._notes, *self._spelling]
        rows += [f"{field} in refuses" for field in self._refuses]
        unused = [row for row in rows if row not in self._used]
        return [
            *self._problems,
            *(f"models.json has a row for {row}, which no model uses." for row in unused),
        ]
