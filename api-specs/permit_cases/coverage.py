"""Counts the operations that have the cases which each operation needs.

It reads what a case does, and not its name: a case with all options sets every one of them.
"""

from dataclasses import dataclass, field
from typing import Any

from permit_cases.examples import texts_in
from permit_cases.kinds import Kinds
from permit_cases.validate import Validator
from permit_specs.jsontext import Json

# Options that a case with all options cannot set, with the reason.
LEFT_OUT = {
    ("accessRequests.approve", "body.role"): "Approving gives the role of the request.",
    ("elements.approveAccessRequest", "body.role"): "Approving gives the role of the request.",
    ("policyGuards.createRule", "body.role_key"): "A rule has a role or a user set.",
    ("policyGuards.deleteRule", "body.role_key"): "A rule has a role or a user set.",
    ("authZen.searchSubjects", "body.page"): "The SDK sets it for the next page.",
    ("authZen.searchResources", "body.page"): "The SDK sets it for the next page.",
    ("authZen.searchActions", "body.page"): "The SDK sets it for the next page.",
    ("authZen.searchResources", "body.resource.id"): "The call searches for it.",
    ("authZen.searchResources", "body.resource.properties"): "The call searches for it.",
}
# The API needs a value here if the caller gives none, so every case has one.
_ALWAYS_GIVEN = {("RoleDerivationSettings", "no_direct_roles_on_object")}
_UNUSUAL = {"a space": " ", "a percent sign": "%", "a plus sign": "+"}


@dataclass
class Coverage:
    """The operations by what their cases show."""

    operations: list[str]
    full: set[str] = field(default_factory=set)
    required: set[str] = field(default_factory=set)
    unusual: set[str] = field(default_factory=set)
    without_text: set[str] = field(default_factory=set)
    slashes: set[tuple[str, str]] = field(default_factory=set)
    refused_slashes: set[tuple[str, str]] = field(default_factory=set)
    errors: set[str] = field(default_factory=set)

    def problems(self) -> list[str]:
        """Returns a line for each case that is missing."""
        every = set(self.operations)
        missing = {
            "with all options": every - self.full,
            "with only what is required": every - self.required,
            "with unusual keys": every - self.unusual - self.without_text,
            "with an error": every - self.errors,
        }
        found = [f"{name} has no case {what}." for what, names in missing.items() for name in names]
        found += [
            f"{name} has no case with a slash in {key}."
            for name, key in self.slashes - self.refused_slashes
        ]
        return sorted(found)

    def lines(self) -> list[str]:
        """Returns the summary."""
        total = len(self.operations)
        complete = {problem.split(" ")[0] for problem in self.problems()}
        none = ", ".join(sorted(self.without_text))
        return [
            f"{total - len(complete)} of {total} operations have all their cases.",
            f"  all options: {len(self.full)}",
            f"  only what is required: {len(self.required)}",
            f"  unusual keys or texts: {len(self.unusual)}, and {len(self.without_text)} take no "
            f"text of the caller ({none})",
            f"  an error: {len(self.errors)}",
            f"  a refused slash: {len(self.refused_slashes)} of {len(self.slashes)} keys of a path",
        ]


def measure(ir: Json, contents: dict[str, Json]) -> Coverage:
    """Returns the coverage of all cases."""
    validator, kinds = Validator(ir), Kinds(ir["models"])
    ids = [op["id"] for op in ir["operations"]] + [row["id"] for row in ir["container_routes"]]
    result = Coverage(ids)
    for content in contents.values():
        for case in content["cases"]:
            op = validator.operation(case)
            if op is None:
                continue
            name = case["operation"]
            keys = [row["key"] for row in op["arguments"] if row["in"] == "path"]
            result.slashes |= {(name, key) for key in keys}
            if not _has_text(op, through_pdp=name != op["id"]):
                result.without_text.add(name)
            if "fail" in case:
                _count_failure(result, case, name)
            elif "take" not in case and case["request"]:
                _count_success(result, kinds, case, op)
    return result


def _count_failure(result: Coverage, case: Json, name: str) -> None:
    path = case["args"].get("path", {})
    if case["fail"]["kind"] == "invalid_argument":
        result.refused_slashes |= {
            (name, key) for key, value in path.items() if isinstance(value, str) and "/" in value
        }
    elif "code" in case["fail"]:
        result.errors.add(name)


def _count_success(result: Coverage, kinds: Kinds, case: Json, op: Json) -> None:
    name, args = case["operation"], case["args"]
    left_out = {what for do, what in LEFT_OUT if do == case["do"]}
    unset, given = _options(kinds, op, args)
    if not unset - left_out:
        result.full.add(name)
    if not given:
        result.required.add(name)
    if _is_unusual(case, op):
        result.unusual.add(name)


def _options(kinds: Kinds, op: Json, args: Json) -> tuple[set[str], set[str]]:
    """Returns the options that a call leaves out, and those that it sets."""
    unset, given = set(), set()
    query = args.get("query", {})
    for row in op["query"]:
        name = row["name"]
        found = [key for key in query if key == name or (name == "attr_*" and key[:5] == "attr_")]
        (given if found else unset).add(f"query.{name}")
    if op["body"]:
        _body_options(kinds, op["body"]["type"], args.get("body"), "body", (unset, given))
    return unset, given


def _body_options(
    kinds: Kinds, kind: Json, value: Any, where: str, found: tuple[set[str], set[str]]
) -> None:
    unset, given = found
    if kind["kind"] == "list" and isinstance(value, list):
        _entries_options(kinds, kind["items"], value, where, found)
    elif kind["kind"] == "map" and isinstance(value, dict):
        _entries_options(kinds, kind["values"], list(value.values()), where, found)
    elif kind["kind"] == "model" and isinstance(value, dict):
        for one in kinds.models[kind["name"]]["fields"]:
            name = f"{where}.{one['name']}"
            has = value.get(one["name"]) is not None
            if has:
                _body_options(kinds, one["type"], value[one["name"]], name, found)
            if (kind["name"], one["name"]) in _ALWAYS_GIVEN:
                continue
            if not one["required"] or one["nullable"]:
                (given if has else unset).add(name)
    elif kind["kind"] == "model":
        unset.add(where)


def _entries_options(
    kinds: Kinds, kind: Json, values: list[Any], where: str, found: tuple[set[str], set[str]]
) -> None:
    """An option counts as set if one entry of the list sets it."""
    unset, given = found
    entries = [(set[str](), set[str]()) for _ in values]
    for value, entry in zip(values, entries, strict=True):
        _body_options(kinds, kind, value, where, entry)
    set_somewhere = set().union(*(entry[1] for entry in entries))
    given |= set_somewhere
    unset |= set().union(*(entry[0] for entry in entries)) - set_somewhere
    if not values:
        unset.add(f"{where}[]")


def _has_text(op: Json, *, through_pdp: bool) -> bool:
    """True if a text of the caller can be in the request."""
    if op["path_parameters"] and not through_pdp:
        return True
    rows = [row for row in op["query"] if row["type"]["kind"] == "string"]
    keys = [row for row in op["path_parameters"] if row["source"] == "argument"]
    return bool(rows or keys or op["body"])


def _is_unusual(case: Json, op: Json) -> bool:
    """True if a key, a filter or a text of the body has every unusual character.

    A key cannot have a slash. If the path has keys, each of them has the other characters.
    """
    args = case["args"]
    keys = list(args.get("path", {}).values())
    keys += [args["body"][row["field"]] for row in op["path_parameters"] if row["source"] == "body"]
    if keys:
        return all(_has_unusual(key) for key in keys)
    texts = texts_in([args.get("query"), args.get("body")])
    if any(_has_unusual(text) and "/" in text for text in texts):
        return True
    scope = case.get("client", {}).get("scope", {})
    return not texts and _has_unusual("".join(map(str, scope.values())))


def _has_unusual(text: str) -> bool:
    return all(sign in text for sign in _UNUSUAL.values()) and not text.isascii()
