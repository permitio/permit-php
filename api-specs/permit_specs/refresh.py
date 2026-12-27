"""Pins the current version of one spec, and records where it came from."""

from datetime import UTC, datetime
from pathlib import Path

from permit_specs import jsontext, pinned, published
from permit_specs.jsontext import Json
from permit_specs.normalize import normalize
from permit_specs.operations import operations


def refresh(directory: Path, name: str, image: str | None) -> str:
    """Fetches, normalizes and writes one spec, and returns what changed.

    Args:
        directory: the folder of the specs.
        name: the name of the spec.
        image: for the PDP container, the image with its digest, or None for the recorded one.
    """
    source = dict(jsontext.read(directory / pinned.SOURCES)[name])
    if name == pinned.PDP_CONTAINER:
        source["image"] = image or source["image"]
        raw = published.read_from_image(source["image"])
    elif image is not None:
        raise ValueError(f"{name} does not come from an image.")
    else:
        raw = published.download(source["url"])
    return pin(directory, name, raw, source, datetime.now(UTC).date().isoformat())


def pin(directory: Path, name: str, raw: str, source: Json, today: str) -> str:
    """Writes a spec and its record, unless the normalized spec and its source are unchanged."""
    spec = published.parse(name, raw)
    sources = jsontext.read(directory / pinned.SOURCES)
    text = normalize(spec)
    sha256 = jsontext.sha256(text)
    if source == sources[name] and sha256 == source["sha256"]:
        return "unchanged"
    sources[name] = {
        **source,
        "fetched": today,
        "sourceSha256": jsontext.sha256(raw),
        "sha256": sha256,
        "operations": sum(1 for _ in operations(spec)),
    }
    (directory / f"{name}.json").write_text(text, encoding="utf-8", newline="\n")
    (directory / pinned.SOURCES).write_text(jsontext.write(sources), encoding="utf-8", newline="\n")
    return "updated. Review the diff, then run the commands check and ir."
