"""The committed specs, and the record in sources.json of where each one came from."""

from pathlib import Path

from permit_specs import jsontext
from permit_specs.jsontext import Json
from permit_specs.normalize import normalize

CONTROL_PLANE = "control-plane"
PDP_CONTAINER = "pdp-container"
PDP_CLOUD = "pdp-cloud"
NAMES = (CONTROL_PLANE, PDP_CONTAINER, PDP_CLOUD)
SOURCES = "sources.json"


def load(directory: Path, problems: list[str]) -> dict[str, Json]:
    """Reads the specs as pinned, and adds a problem for each that its record does not match."""
    sources = jsontext.read(directory / SOURCES)
    specs: dict[str, Json] = {}
    for name in NAMES:
        path = directory / f"{name}.json"
        text = path.read_text(encoding="utf-8")
        specs[name] = jsontext.read(path)
        source = sources.get(name)
        if source is None:
            problems.append(f"{SOURCES} has no record of {name}.")
            continue
        if jsontext.sha256(text) != source.get("sha256"):
            problems.append(
                f"{name}.json does not match its SHA-256 in {SOURCES}. Pinned specs are not"
                " edited by hand: use the command refresh, or corrections.json."
            )
        if text != normalize(specs[name]):
            problems.append(f"{name}.json is not in normal form. Pin it with the command refresh.")
    return specs
