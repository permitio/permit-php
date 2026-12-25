"""Builds the IR: one description of all operations and models, for the emitters."""

from collections import Counter

from permit_specs import behaviour, pinned, references, registry, shared_models
from permit_specs.call_ir import CallDescriber, container_route, method_order
from permit_specs.calls import Calls
from permit_specs.jsontext import Json
from permit_specs.kitdata import KitData
from permit_specs.model_plan import ModelPlan
from permit_specs.model_rules import ModelRules
from permit_specs.operations import operations
from permit_specs.schemas import with_one_way_to_say_null
from permit_specs.spec_view import SpecPart

# Raise it when an emitter for the version before would read the IR in a wrong way.
FORMAT = 1

_SPECS_OF = {
    registry.API: (pinned.CONTROL_PLANE,),
    registry.PDP: (pinned.PDP_CONTAINER, pinned.PDP_CLOUD),
}


def build(data: KitData) -> tuple[Json, list[str]]:
    """Returns the IR, and every problem of the models and the calls.

    The IR is complete only if there is no problem.
    """
    calls = Calls(data.calls, data.registry)
    if calls.problems:
        return {}, calls.problems
    rules = ModelRules(data.models)
    if rules.problems_so_far():
        return {}, rules.problems_so_far()
    described: list[Json] = []
    models: list[Json] = []
    problems: list[str] = []
    for part in _parts(data, rules):
        plan = ModelPlan(part, rules, calls.only_models())
        describer = CallDescriber(plan, calls)
        for section, row in _rows(data):
            if row["route"] in part.routes:
                others = _other_definitions(data, section, part.name, row["route"])
                definition = part.calls[registry.call_name(row)]
                described.append(describer.describe(row, section, definition, others))
        models += plan.models
        problems += describer.problems
    routes = [
        container_route(row)
        for row in registry.rows(data.registry, registry.PDP)
        if not registry.has_own_call(row)
    ]
    ir = {
        "format": FORMAT,
        "counts": _counts(data.registry, described, routes),
        "specs": {name: dict(sorted(source.items())) for name, source in data.sources.items()},
        "services": [
            {
                "name": name,
                "through_container": name in calls.through_container,
                "doc": doc,
            }
            for name, doc in sorted(calls.services.items())
        ],
        "helpers": sorted(calls.helpers, key=lambda item: item["names"]),
        "operations": sorted(described, key=method_order),
        "container_routes": sorted(routes, key=lambda item: item["route"]),
        "models": sorted(models, key=lambda item: item["name"]),
    }
    problems += [*rules.problems(), *calls.unused(), *_twice(ir), *references.check(ir)]
    return ir, problems


def _rows(data: KitData) -> list[tuple[str, Json]]:
    return [
        (section, row)
        for section in registry.SECTIONS
        for row in registry.rows(data.registry, section)
        if registry.has_own_call(row)
    ]


def _parts(data: KitData, rules: ModelRules) -> list[SpecPart]:
    """Returns the part of each spec that the SDKs cover."""
    rows = _rows(data)
    parts = []
    taken: set[str] = set()
    for section, names in _SPECS_OF.items():
        by_route = {row["route"]: row for of, row in rows if of == section}
        for name in names:
            # The first spec that describes the reply of a call describes the call.
            routes = {
                operation.route
                for operation in operations(data.specs[name])
                if operation.route in by_route and "responses" in operation.definition
            } - taken
            taken |= routes
            prefix = "" if section == registry.API else f"{name}#"
            names_of = {route: registry.call_name(by_route[route]) for route in routes}
            spec = with_one_way_to_say_null(data.specs[name])
            spec = shared_models.share(spec, prefix, names_of, rules)
            parts.append(
                SpecPart(
                    name=name,
                    prefix=prefix,
                    spec=spec,
                    routes=frozenset(routes),
                    calls={
                        names_of[operation.route]: operation.definition
                        for operation in operations(spec)
                        if operation.route in routes
                    },
                    early_access={
                        names_of[route]
                        for route in routes
                        if by_route[route]["stage"] == "early-access"
                    },
                    cleared=behaviour.cleared_fields(data.behaviour),
                )
            )
    return parts


def _other_definitions(data: KitData, section: str, described_by: str, route: str) -> list[Json]:
    return [
        operation.definition
        for name in _SPECS_OF[section]
        if name != described_by
        for operation in operations(data.specs[name])
        if operation.route == route
    ]


def _counts(decisions: Json, described: list[Json], routes: list[Json]) -> Json:
    covered = {
        section: sum(1 for _ in registry.rows(decisions, section)) for section in registry.SECTIONS
    }
    excluded = sum(len(decisions[section]) for section in registry.SECTIONS) - sum(covered.values())
    return {
        "covered": sum(covered.values()),
        "covered_api": covered[registry.API],
        "covered_pdp": covered[registry.PDP],
        "operations": len(described),
        "container_routes": len(routes),
        "excluded": excluded,
    }


def _twice(ir: Json) -> list[str]:
    """Returns a problem for each name that the IR has twice."""
    names = {
        "operation": [operation["name"] for operation in ir["operations"]],
        "model": [model["name"] for model in ir["models"]],
    }
    return [
        f"Two of the {kind}s have the name {name}."
        for kind, found in names.items()
        for name, count in sorted(Counter(found).items())
        if count > 1
    ]
