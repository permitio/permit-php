"""Loads the files in specs/ and checks each of them against the others."""

from dataclasses import dataclass
from pathlib import Path

from permit_specs import behaviour, corrections, jsontext, pinned, registry
from permit_specs.jsontext import Json


@dataclass(frozen=True)
class KitData:
    """The files in specs/, with the specs as corrected."""

    specs: dict[str, Json]
    sources: Json
    registry: Json
    behaviour: Json
    models: Json
    calls: Json


def load(directory: Path) -> tuple[KitData, list[str]]:
    """Returns the data, and every problem of the specs, the corrections and the decisions."""
    problems: list[str] = []
    specs = pinned.load(directory, problems)
    corrected = jsontext.read(directory / "corrections.json")
    problems += corrections.apply(corrected, specs)
    data = KitData(
        specs=specs,
        sources=jsontext.read(directory / pinned.SOURCES),
        registry=jsontext.read(directory / "operations.json"),
        behaviour=jsontext.read(directory / "behaviour.json"),
        models=jsontext.read(directory / "models.json"),
        calls=jsontext.read(directory / "calls.json"),
    )
    problems += registry.check(data.registry, specs)
    ids = {row["id"] for row in corrected["corrections"]}
    problems += behaviour.check(data.behaviour, specs[pinned.CONTROL_PLANE], data.registry, ids)
    return data, problems
