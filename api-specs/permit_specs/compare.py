"""Compares the pinned specs with the published ones. It only reports, and changes no file.

The PDP container publishes its spec only in its image, so for that one the comparison is between
the pinned image and the tag `latest`.
"""

import re
from collections.abc import Callable
from dataclasses import dataclass, field
from pathlib import Path

from permit_specs import jsontext, pinned, published
from permit_specs.jsontext import Json
from permit_specs.normalize import normalize
from permit_specs.operations import operations

_TAGS = "https://hub.docker.com/v2/repositories/permitio/pdp-v2/tags?page_size=100"
_DIGEST = re.compile(r"sha256:[0-9a-f]{64}")
_LATEST = "latest"


@dataclass(frozen=True)
class Result:
    """What the comparison of one spec found.

    Attributes:
        spec: the name of the spec.
        state: `same`, `changed`, or `unknown` if it could not be compared.
        summary: what changed in a few words, or why there is no result.
        details: one line for each change.
    """

    spec: str
    state: str
    summary: str = ""
    details: list[str] = field(default_factory=list)


def compare(directory: Path, download: Callable[[str], str] = published.download) -> list[Result]:
    """Returns the result for each spec."""
    sources = jsontext.read(directory / pinned.SOURCES)
    results = []
    for name in pinned.NAMES:
        try:
            if name == pinned.PDP_CONTAINER:
                results.append(_compare_image(sources[name]["image"], download(_TAGS)))
            else:
                results.append(_compare_spec(directory, name, download(sources[name]["url"])))
        except (OSError, ValueError, LookupError, TypeError) as error:
            results.append(Result(name, "unknown", f"{type(error).__name__}: {error}"))
    return results


def report(results: list[Result]) -> str:
    """Returns the results as Markdown."""
    words = {"same": "same as pinned", "changed": "changed: ", "unknown": "not compared: "}
    lines = ["## Published API specs"]
    for result in results:
        summary = _code(result.summary) if result.summary else ""
        lines += ["", f"**{result.spec}**: {words[result.state]}{summary}", ""]
        lines += [f"- {_code(detail)}" for detail in result.details]
    return "\n".join(lines).rstrip() + "\n"


def _code(text: str) -> str:
    """Keeps text from outside on one line, and from formatting itself."""
    return "`" + " ".join(text.split()).replace("`", "'") + "`"


def _compare_spec(directory: Path, name: str, raw: str) -> Result:
    text = normalize(published.parse(name, raw))
    pinned_text = (directory / f"{name}.json").read_text(encoding="utf-8")
    if text == pinned_text:
        return Result(name, "same")
    before, after = jsontext.parse(pinned_text), jsontext.parse(text)
    counts: list[str] = []
    details: list[str] = []
    for kind, parts in (("operation", _operations), ("schema", _schemas)):
        for change, names in _changes(parts(before), parts(after)).items():
            if names:
                counts.append(f"{len(names)} {kind}{'s' if len(names) > 1 else ''} {change}")
                details += [f"{kind} {change}: {item}" for item in names]
    return Result(name, "changed", ", ".join(counts) or "other parts changed", details)


def _changes(before: Json, after: Json) -> dict[str, list[str]]:
    both = before.keys() & after.keys()
    return {
        "added": sorted(after.keys() - both),
        "removed": sorted(before.keys() - both),
        "changed": sorted(name for name in both if before[name] != after[name]),
    }


def _operations(spec: Json) -> Json:
    return {operation.route: operation.definition for operation in operations(spec)}


def _schemas(spec: Json) -> Json:
    return spec.get("components", {}).get("schemas", {})


def _compare_image(image: str, tags: str) -> Result:
    repository, _, digest = image.partition("@")
    found = {tag["name"]: tag.get("digest") for tag in jsontext.parse(tags)["results"]}
    latest = found.pop(_LATEST, None)
    if latest is None or not _DIGEST.fullmatch(latest):
        raise ValueError("Docker Hub gave no digest for the tag latest.")
    if latest == digest:
        return Result(pinned.PDP_CONTAINER, "same")
    names = sorted(name for name, of in found.items() if of == latest)
    newest = ", ".join(names) or "an image without another tag"
    return Result(
        pinned.PDP_CONTAINER,
        "changed",
        f"pinned {repository.partition(':')[2]}, and latest is {newest}",
        [f"latest: permitio/pdp-v2@{latest}"],
    )
