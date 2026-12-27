"""Compares operations.json, the decision for every operation, with the corrected specs."""

from collections import Counter
from collections.abc import Iterator
from dataclasses import dataclass, field

from permit_specs import pinned
from permit_specs.contract import Contract
from permit_specs.jsontext import Json
from permit_specs.operations import Operation, operations

API = "api"
PDP = "pdp"
SECTIONS = (API, PDP)
COVERED = "covered"
EXCLUDED = "excluded"
RESEND_RULES = ("if_failed", "if_failed_or_conflict", "if_refused", "never")

# Every Permit SDK covers the same operations. A change of these numbers is a change of all SDKs.
COVERED_COUNTS = {API: 190, PDP: 26}

_CONTAINER_FACTS = "/facts/"
_API_FACTS = "/v2/facts/{proj_id}/{env_id}/"
_FROM_SPEC = {"route", "id", "stage", "servedBy", "reply", "requires", "status", "note"}
_FROM_US = {"service", "method", "noMethod", "resend", "resendWhen", "waits"}


@dataclass
class _Expected:
    """What the specs say about a route. served_by is None outside the PDP."""

    operation: Operation
    served_by: str | None
    contract: Contract = field(default_factory=Contract)


def rows(registry: Json, section: str) -> Iterator[Json]:
    """Yields the rows of a section that an SDK covers."""
    return (row for row in registry[section] if row["status"] == COVERED)


def has_own_call(row: Json) -> bool:
    """Returns whether a covered row is a call of its own.

    The facts routes of the PDP container are second ways to the operations of the API.
    """
    return "method" in row and not is_container_facts(row["route"])


def call_name(row: Json) -> str:
    """Returns the name of the method of a row, such as `users.list`."""
    return f"{row['service']}.{row['method']}"


def is_container_facts(route: str) -> bool:
    """Returns whether a route is a facts route of the PDP container."""
    return route.partition(" ")[2].startswith(_CONTAINER_FACTS)


def api_route(route: str) -> str:
    """Returns the route of the API for a facts route of the PDP container."""
    return route.replace(f" {_CONTAINER_FACTS}", f" {_API_FACTS}", 1)


def container_route(route: str) -> str:
    """Returns the route of the PDP container for a facts route of the API."""
    return route.replace(f" {_API_FACTS}", f" {_CONTAINER_FACTS}", 1)


def summary(registry: Json) -> str:
    """Counts the rows, for the output of the check."""
    counts = {section: Counter(row["status"] for row in registry[section]) for section in SECTIONS}
    covered = " + ".join(f"{counts[section][COVERED]} of the {section}" for section in SECTIONS)
    total = sum(counts[section][COVERED] for section in SECTIONS)
    excluded = sum(counts[section][EXCLUDED] for section in SECTIONS)
    return f"{total} operations covered ({covered}), {excluded} excluded"


def check(registry: Json, specs: dict[str, Json]) -> list[str]:
    """Returns each way in which the registry does not match the specs, or an empty list."""
    if set(registry) != {"reasons", *SECTIONS}:
        return ["operations.json must have exactly the keys api, pdp and reasons."]
    return _Check(registry, specs).problems


class _Check:
    def __init__(self, registry: Json, specs: dict[str, Json]) -> None:
        self.problems: list[str] = []
        self._registry = registry
        expected = {API: _api_operations(specs), PDP: _pdp_operations(specs)}
        for section in SECTIONS:
            self._check_routes(section, expected[section])
            for row in registry[section]:
                self._check_decision(row, section)
            covered = sum(1 for _ in rows(registry, section))
            if covered != COVERED_COUNTS[section]:
                self.problems.append(
                    f"{covered} rows of {section} are covered, and not {COVERED_COUNTS[section]}."
                    " Every Permit SDK covers the same operations."
                )
        self._check_calls()
        self._check_reasons()

    def _check_routes(self, section: str, expected: dict[str, _Expected]) -> None:
        found: set[str] = set()
        for row in self._registry[section]:
            route = row["route"]
            if route in found:
                self.problems.append(f"Duplicate row: {route}")
            found.add(route)
            if route not in expected:
                self.problems.append(f"Stale row: {route} is not in the {section} spec.")
                continue
            spec = expected[route]
            self._check_fact(row, "id", spec.operation.id)
            self._check_fact(row, "stage", spec.operation.stage)
            self._check_fact(row, "servedBy", spec.served_by)
            if row["status"] != EXCLUDED:
                self._check_fact(row, "reply", spec.contract.reply())
                self._check_fact(row, "requires", spec.contract.requires())
        for route, spec in expected.items():
            if route not in found:
                self.problems.append(
                    f"Missing row: {route} ({spec.operation.id}, {spec.operation.stage}) has no"
                    " row in operations.json. Decide whether the SDKs cover it."
                )

    def _check_fact(self, row: Json, key: str, value: str | None) -> None:
        if row.get(key) != value:
            self.problems.append(
                f"{row['route']}: {key} is {row.get(key)}, but the spec says {value}."
            )

    def _check_decision(self, row: Json, section: str) -> None:
        route = row["route"]
        if row["status"] == COVERED:
            self._check_covered(row, section)
        elif row["status"] == EXCLUDED:
            if row.get("reason") not in self._registry["reasons"]:
                self.problems.append(f"{route}: reason must be a key of reasons.")
            unknown = set(row) - _FROM_SPEC - {"reason"} | row.keys() & {"reply", "requires"}
            if unknown:
                self.problems.append(f"{route}: an excluded row has no {_names(unknown)}.")
        else:
            self.problems.append(f"{route}: status must be covered or excluded.")

    def _check_covered(self, row: Json, section: str) -> None:
        route = row["route"]
        unknown = set(row) - _FROM_SPEC - _FROM_US
        if unknown:
            self.problems.append(f"{route}: a covered row has no {_names(unknown)}.")
        named = {"service", "method"} & row.keys()
        if len(named) != (0 if "noMethod" in row else 2):
            self.problems.append(f"{route}: give a service and a method, or noMethod with why.")
        rules = [row.get("resend"), *(when.get("resend") for when in row.get("resendWhen", []))]
        if not has_own_call(row):
            if {"resend", "resendWhen", "waits"} & row.keys():
                self.problems.append(f"{route}: the row of the API has the rules of this call.")
        elif not set(rules) <= set(RESEND_RULES):
            self.problems.append(f"{route}: resend must be one of {', '.join(RESEND_RULES)}.")
        if any(set(when) != {"field", "value", "resend"} for when in row.get("resendWhen", [])):
            self.problems.append(f"{route}: resendWhen needs a field, a value and resend.")
        if "waits" in row and (row["waits"] is not True or section != API):
            self.problems.append(f"{route}: only a row of the API can have waits, and it is true.")

    def _check_calls(self) -> None:
        """One method serves one operation, except that facts have a second route on the PDP."""
        api = {row["route"]: row for row in self._registry[API]}
        routes: dict[str, str] = {}
        for section in SECTIONS:
            for row in rows(self._registry, section):
                if not {"service", "method"} <= row.keys():
                    continue
                route, name = row["route"], call_name(row)
                if is_container_facts(route):
                    twin = api.get(api_route(route), {})
                    if "method" not in twin or call_name(twin) != name:
                        self.problems.append(
                            f"{route}: must name the same method as {api_route(route)}."
                        )
                elif name in routes:
                    self.problems.append(f"{route}: {name} already serves {routes[name]}.")
                routes.setdefault(name, route)

    def _check_reasons(self) -> None:
        used = {row.get("reason") for section in SECTIONS for row in self._registry[section]}
        for reason in self._registry["reasons"].keys() - used:
            self.problems.append(f"No row uses the reason {reason}.")


def _names(keys: set[str]) -> str:
    return ", ".join(sorted(keys))


def _api_operations(specs: dict[str, Json]) -> dict[str, _Expected]:
    return _operations(specs[pinned.CONTROL_PLANE], None)


def _operations(spec: Json, served_by: str | None) -> dict[str, _Expected]:
    found = {}
    for operation in operations(spec):
        expected = _Expected(operation, served_by)
        expected.contract.add(operation.definition, spec)
        found[operation.route] = expected
    return found


def _pdp_operations(specs: dict[str, Json]) -> dict[str, _Expected]:
    """Merges both PDPs.

    The operation of the container wins, because it serves every route. The contract is that of
    both, because the client does not know which PDP it calls.
    """
    found = _operations(specs[pinned.PDP_CONTAINER], "container")
    cloud_spec = specs[pinned.PDP_CLOUD]
    for route, cloud in _operations(cloud_spec, "cloud").items():
        if route in found:
            found[route].served_by = "container+cloud"
            found[route].contract.add(cloud.operation.definition, cloud_spec)
        else:
            found[route] = cloud
    return found
