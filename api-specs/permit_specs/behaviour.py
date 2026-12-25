"""Checks behaviour.json, the record of what the API and the PDP do where a spec does not say.

A fact without a measurement must say what to check live. Each nullable field that a covered
request can hold needs a row that says what null does to it.
"""

from datetime import date

from permit_specs import registry as registries
from permit_specs import schemas
from permit_specs.jsontext import Json
from permit_specs.operations import operations

_SOURCE_KEYS = {"how", "what", "date"}
_FACT_KEYS = {"id", "finding", "sources", "liveCheck", "correction"}
_NULL_KEYS = {"field", "null", "source"}
_HOW = {"measured", "reported", "unmeasured"}
_CLEARS = "clears"
_NULL_EFFECTS = {_CLEARS, "ignored", "rejected"}


def cleared_fields(document: Json) -> set[str]:
    """Returns the fields of requests that null clears, such as `UserUpdate.email`."""
    return {row["field"] for row in document["nulls"] if row["null"] == _CLEARS}


def check(document: Json, spec: Json, registry: Json, correction_ids: set[str]) -> list[str]:
    """Returns every problem of the document, with the corrected spec of the API at hand."""
    if set(document) != {"facts", "nulls", "sources"}:
        return ["behaviour.json must have exactly the keys facts, nulls and sources."]
    problems: list[str] = []
    sources = document["sources"]
    _check_sources(sources, problems)
    _check_facts(document["facts"], sources, correction_ids, problems)
    _check_nulls(document["nulls"], sources, _nullable_request_fields(spec, registry), problems)
    return problems


def _nullable_request_fields(spec: Json, registry: Json) -> set[str]:
    routes = {row["route"] for row in registries.rows(registry, registries.API)}
    every = schemas.all_schemas(spec)
    names: set[str] = set()
    for operation in operations(spec):
        if operation.route in routes:
            names |= schemas.reached(operation.definition.get("requestBody"), every)
    return {
        f"{name}.{field}"
        for name in names
        for field, definition in schemas.shown_properties(every[name]).items()
        if schemas.is_nullable(definition)
    }


def _check_sources(sources: Json, problems: list[str]) -> None:
    for key, source in sources.items():
        if set(source) != _SOURCE_KEYS:
            problems.append(f"Source {key} must have exactly the keys date, how and what.")
            continue
        if source["how"] not in _HOW:
            problems.append(f"Source {key}: how must be measured, reported or unmeasured.")
        if not source["what"].strip():
            problems.append(f"Source {key} needs what it is.")
        try:
            date.fromisoformat(source["date"])
        except ValueError:
            problems.append(f"Source {key}: date must be a day such as 2026-12-22.")


def _check_facts(
    facts: list[Json], sources: Json, correction_ids: set[str], problems: list[str]
) -> None:
    ids: set[str] = set()
    for fact in facts:
        key = fact.get("id", "")
        name = f"Fact {key}"
        for unknown in fact.keys() - _FACT_KEYS:
            problems.append(f"{name}: unknown key {unknown}.")
        if not key or not (fact.get("finding") or "").strip():
            problems.append(f"{name} needs an id and a finding.")
        if key in ids:
            problems.append(f"{name} is listed twice.")
        ids.add(key)
        named = fact.get("sources", [])
        if not named:
            problems.append(f"{name} needs a source.")
            continue
        for source in named:
            if source not in sources:
                problems.append(f"{name}: unknown source {source}.")
        measured = any(sources.get(source, {}).get("how") == "measured" for source in named)
        if not measured and "liveCheck" not in fact:
            problems.append(f"{name}: no measurement supports it. Say what to check live.")
        if "correction" in fact and fact["correction"] not in correction_ids:
            problems.append(f"{name}: unknown correction {fact['correction']}.")


def _check_nulls(rows: list[Json], sources: Json, expected: set[str], problems: list[str]) -> None:
    found: set[str] = set()
    for row in rows:
        field = row.get("field", "")
        if set(row) != _NULL_KEYS:
            problems.append(f"{field} must have exactly the keys field, null and source.")
            continue
        if field in found:
            problems.append(f"{field} is listed twice.")
        found.add(field)
        if field not in expected:
            problems.append(f"{field} is not a nullable field of a request.")
        if row["null"] not in _NULL_EFFECTS:
            problems.append(f"{field}: null must be clears, ignored or rejected.")
        if row["source"] not in sources:
            problems.append(f"{field}: unknown source {row['source']}.")
    for field in sorted(expected - found):
        problems.append(f"{field} is nullable in a request. Record what null does.")
