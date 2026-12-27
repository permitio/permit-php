"""Reads the published specs. It sends no credentials."""

import re
import subprocess
import urllib.request
from pathlib import Path

from permit_specs import jsontext
from permit_specs.jsontext import Json
from permit_specs.operations import operations

_IMAGE = re.compile(r"permitio/pdp-v2:[\w.-]+@sha256:[0-9a-f]{64}")
_SPEC_LINE = "SPEC:"
_SECONDS = 60


def parse(name: str, raw: str) -> Json:
    """Returns a fetched document, and refuses one that is no spec."""
    spec = jsontext.parse(raw)
    if (
        not isinstance(spec, dict)
        or not {"openapi", "paths"} <= spec.keys()
        or not any(operations(spec))
    ):
        raise ValueError(f"The document fetched for {name} is no spec.")
    return spec


def download(url: str) -> str:
    """Returns the text at an HTTPS address."""
    if not url.startswith("https://"):
        raise ValueError(f"{url} is no https address.")
    request = urllib.request.Request(url, headers={"User-Agent": "permit-api-specs"})
    with urllib.request.urlopen(request, timeout=_SECONDS) as response:
        if response.status != 200:
            raise OSError(f"GET {url} answered {response.status}.")
        return response.read().decode("utf-8")


def read_from_image(image: str) -> str:
    """Asks the code of the PDP for its spec inside the image, without a network and a key."""
    if not _IMAGE.fullmatch(image):
        raise ValueError(
            f"Give the image as permitio/pdp-v2:<tag>@sha256:<digest>, and not {image}."
        )
    script = Path(__file__).with_name("dump_pdp_spec.py").read_text(encoding="utf-8")
    command = ["docker", "run", "--rm", "-i", "--network", "none", "--entrypoint", "python"]
    done = subprocess.run(
        [*command, image, "-"], input=script, stdout=subprocess.PIPE, text=True, check=False
    )
    for line in done.stdout.splitlines():
        if line.startswith(_SPEC_LINE):
            return line.removeprefix(_SPEC_LINE)
    raise OSError(f"{image} printed no spec (exit {done.returncode}):\n{done.stdout}")
