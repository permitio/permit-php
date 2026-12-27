"""The call data of calls.json: what a call of an SDK takes, returns, refuses and says.

A spec does not know the arguments of a method, their order, or the text of its documentation.
"""

import re

from permit_specs import registry as registries
from permit_specs.jsontext import Json
from permit_specs.model_rules import REFUSALS

_DOCUMENT_KEYS = {"throughContainer", "services", "filters", "omitted", "helpers", "calls"}
_REQUIRED = {"call", "doc", "java"}
_OPTIONAL = {
    "name",
    "returns",
    "arguments",
    "pathFromBody",
    "filters",
    "iterator",
    "headers",
    "secrets",
    "reads",
    "elsewhere",
    "errors",
    "refuses",
}
_TARGET = re.compile(r"path \w+|body|body [\w.]+|header Authorization|query \w+")
_SEND = {"if_set", "if_not_zero", "always"}
_ERRORS = {
    "api",
    "conflict",
    "forbidden",
    "not_found",
    "unauthorized",
    "unexpected_response",
    "validation",
}
ATTRIBUTES = "attr_*"


class Calls:
    """Answers what calls.json says, and collects its problems."""

    def __init__(self, document: Json, registry: Json) -> None:
        self.problems: list[str] = []
        self._used: set[str] = set()
        self._rows: dict[str, Json] = {}
        self._omitted: list[Json] = []
        self._filters: Json = {}
        self.services: Json = {}
        self.helpers: list[Json] = []
        self.through_container: list[str] = []
        if set(document) != _DOCUMENT_KEYS:
            keys = ", ".join(sorted(_DOCUMENT_KEYS))
            self.problems.append(f"calls.json must have exactly the keys {keys}.")
            return
        self.services = document["services"]
        self.helpers = document["helpers"]
        self.through_container = document["throughContainer"]
        self._filters = document["filters"]
        self._omitted = document["omitted"]
        for group in self._filters.values():
            for row in group:
                if not set(row.get("refuses", [])) <= REFUSALS:
                    self.problems.append(f"The filter {row['name']} refuses something unknown.")
        for row in document["calls"]:
            self._add(row)
        self._check_names(registry)

    def _add(self, row: Json) -> None:
        name = row.get("call", "")
        if _REQUIRED - row.keys() or row.keys() - _REQUIRED - _OPTIONAL:
            self.problems.append(f"calls.json has an invalid call: {name}")
            return
        if name in self._rows:
            self.problems.append(f"calls.json lists {name} twice.")
        self._rows[name] = row
        for argument in row.get("arguments", []):
            target, send = argument["to"], argument.get("send", "if_set")
            if not _TARGET.fullmatch(target) or send not in _SEND:
                self.problems.append(f"{name}: the argument {argument['name']} is invalid.")
        for error in row.get("errors", []):
            if error["error"] not in _ERRORS:
                self.problems.append(f"{name}: unknown error {error['error']}.")
        group = row.get("filters")
        if group is not None and group not in self._filters:
            self.problems.append(f"{name}: calls.json has no filters {group}.")

    def _check_names(self, registry: Json) -> None:
        expected = {
            registries.call_name(row)
            for section in registries.SECTIONS
            for row in registries.rows(registry, section)
            if registries.has_own_call(row)
        }
        for name in sorted(expected - self._rows.keys()):
            self.problems.append(f"calls.json has no row for {name}.")
        for name in sorted(self._rows.keys() - expected):
            self.problems.append(f"calls.json has a row for {name}, which operations.json has not.")
        services = {name.partition(".")[0] for name in expected}
        if services != self.services.keys():
            self.problems.append(f"calls.json must describe the services {sorted(services)}.")
        if not set(self.through_container) <= services:
            self.problems.append("calls.json: throughContainer names an unknown service.")
        used = {row.get("filters") for row in self._rows.values()}
        for name in sorted(self._filters.keys() - used):
            self.problems.append(f"No call uses the filters {name}.")

    def row(self, call: str) -> Json:
        """Returns the row of a call."""
        return self._rows[call]

    def only_models(self) -> dict[str, str]:
        """Returns the one model that a call gets, for each call that has it in `reads`."""
        reads = {call: row.get("reads", {}) for call, row in self._rows.items()}
        return {call: read["only"] for call, read in reads.items() if "only" in read}

    def filters(self, call: str) -> list[Json]:
        """Returns the filters that a list takes."""
        group = self._filters.get(self._rows[call].get("filters", ""), [])
        return [row for row in group if call in row.get("calls", [call])]

    def omitted(self, call: str, where: str, name: str) -> str | None:
        """Returns why an SDK does not offer a parameter of a call, or None."""
        key = f"{where} {name}"
        for row in self._omitted:
            if row["parameter"] == key and call in row.get("calls", [call]):
                self._used.add(f"{key} of {call}" if "calls" in row else key)
                return row["reason"]
        return None

    def unused(self) -> list[str]:
        """Returns a problem for each omitted parameter that no call has."""
        expected = [
            f"{row['parameter']} of {call}" if "calls" in row else row["parameter"]
            for row in self._omitted
            for call in row.get("calls", [""])
        ]
        return [
            f"calls.json omits the {name}, which the specs do not have."
            for name in expected
            if name not in self._used
        ]
