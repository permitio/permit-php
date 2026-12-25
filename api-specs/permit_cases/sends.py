"""What a call sends, worked out from its arguments, the settings of the client and the IR.

The cases are made in another way, so a mistake in one of the two shows.
"""

import math
import re
from datetime import datetime
from decimal import Decimal
from typing import Any

from permit_cases import files, marks
from permit_specs.jsontext import Json

DEFAULT_TENANT = "default"
_VISIBLE = re.compile(r"[!-~]+")
_FIRST_WITHOUT_FRACTION = 10**16
# The spec has seconds here, and a case has a moment, as an SDK takes one.
MOMENTS = ("timestamp_from", "timestamp_to")
# The API needs both, so the SDK sends the first or the last second for the one that is missing.
_OPEN_ENDS = {"timestamp_from": "1970-01-01T00:00:01Z", "timestamp_to": "9999-12-31T23:59:59Z"}
_FREE_OBJECTS = ("attributes", "context", "properties")


def through_pdp(case: Json, op: Json) -> bool:
    """Returns whether the request goes to the PDP container in place of the API."""
    through = case.get("client", {}).get("facts_via_pdp", False)
    return through and op["container_path"] is not None and case["do"] != "users.getAssignedRoles"


def looks_up(case: Json, op: Json) -> bool:
    """Returns whether the client has to ask for the scope of its API key first."""
    given = {**case.get("client", {}), **case.get("derive", {})}
    needs = any(row["source"] == "scope" for row in op["path_parameters"])
    return needs and "scope" not in given and not through_pdp(case, op)


def query(case: Json, op: Json, page: int | None = None) -> dict[str, list[str]]:
    """Returns the values of each parameter. `page` is the page that an iterator reads."""
    given = marks.resolve(case["args"].get("query", {}))
    if case["do"] == "users.getAssignedRoles":
        given = {name: [value] for name, value in given.items()}
    if given.keys() & _OPEN_ENDS.keys():
        given = {**_OPEN_ENDS, **given}
    if page is not None:
        largest = op["paging"]["max_size"]
        given = {**given, "page": page, "per_page": min(given.get("per_page", largest), largest)}
    found = {}
    for row in op["query"]:
        attributes = [name for name in given if name.startswith("attr_")]
        for name in attributes if row["name"] == "attr_*" else [row["name"]]:
            value = given.get(name, row["default"] if row["send"] == "always" else None)
            texts = [] if value is None else _texts(row, value)
            if texts:
                found[name] = texts
    return found


def refused_filters(case: Json, op: Json, models: dict[str, Json]) -> list[str]:
    """Returns the filters of a call that are null or an empty list, so that nothing is sent.

    Such a value often comes from a lookup that found nothing. Without the filter, the call would
    return everything.
    """
    args = case["args"]
    rows = [(args.get("query", {}), row) for row in op["query"] if row["source"] == "filter"]
    if op["body"] and isinstance(args.get("body"), dict):
        fields = models.get(op["body"]["type"].get("name"), {}).get("fields", [])
        rows += [(args["body"], field) for field in fields if "empty" in field["refuses"]]
    return [
        name
        for given, row in rows
        for name, value in given.items()
        if row["name"] == ("attr_*" if name.startswith("attr_") else name)
        and (value is None or (value == [] and "empty" in row["refuses"]))
    ]


def refused_body(case: Json) -> str | None:
    """Returns why a body is refused, apart from what `refuses` of its fields says."""
    body = case["args"].get("body")
    match case["do"]:
        case "conditionSets.create":
            is_user_set = body.get("type", "userset") == "userset"
            if is_user_set and body.get("resource_id") is not None:
                return "the user set has a resource_id"
        case "proxyConfigs.create" | "proxyConfigs.update":
            if _has_no_credential(body.get("secret"), body.get("auth_mechanism")):
                return "the secret has no credential"
    return None


def _has_no_credential(secret: Any, mechanism: str | None) -> bool:
    if secret is None:
        return False
    if isinstance(secret, dict):
        return not secret or not all(value.strip() for value in secret.values())
    return not (secret.replace(":", "", 1) if mechanism == "Basic" else secret).strip()


def headers(case: Json, op: Json, body: Any, *, waits: bool) -> dict[str, str]:
    """Returns the headers of a request with this body. `waits` is for a change through the PDP."""
    found = {}
    if "token" in case["args"]:
        found["Authorization"] = f"Bearer {marks.resolve(case['args']['token'], files.SECRETS)}"
    for row in op["headers"]:
        tenant = {**body, **body.get("resource", {})}["tenant"] if row["argument"] is None else ""
        if _VISIBLE.fullmatch(tenant):
            found[row["name"]] = tenant
    settings = (case.get("client", {}), case.get("derive", {}))
    wait = {name: value for one in settings for name, value in one.get("wait_for_sync", {}).items()}
    if waits and wait:
        seconds, rest = divmod(wait["ms"], 1000)
        found["X-Wait-Timeout"] = f"{seconds}.{rest:03}".rstrip("0").rstrip(".")
        if "policy" in wait:
            found["X-Timeout-Policy"] = wait["policy"]
    return found


def question(case: Json, token: str | None = None) -> Any:
    """Returns the body of a call that asks for a decision. `token` is the next page of a search."""
    body = marks.resolve(case["args"]["body"])
    match case["do"]:
        case "permit.bulkCheck":
            return [_one(case, one) for one in body]
        case "permit.filterObjects":
            objects = body.pop("objects")
            return [_one(case, {**body, "resource": one}) for one in objects]
        case "authZen.evaluations":
            return {"evaluations": [_one(case, one) for one in body["evaluations"]]}
    page = {"page": {"next_token": token}} if token else {}
    return {**_one(case, body), **page}


def _one(case: Json, asked: Json) -> Json:
    client = marks.resolve(case.get("client", {}))
    found = {name: _short(name, value) for name, value in asked.items()}
    context = merged(client.get("context", {}), found.pop("context", {}))
    if case["do"].startswith("permit.") and "resource" in found:
        resource = {"tenant": client.get("default_tenant", DEFAULT_TENANT), **found["resource"]}
        if case["do"] != "permit.checkInAllTenants":
            resource["context"] = {"tenant": resource["tenant"], **resource.get("context", {})}
        found["resource"] = {name: v for name, v in resource.items() if v is not None}
    return {**found, **({"context": context} if context else {})}


def merged(shared: Json, own: Json) -> Json:
    """Returns the context of a client with that of a call in it. An object in both is merged."""
    both = {**shared, **own}
    for name in shared.keys() & own.keys():
        if isinstance(shared[name], dict) and isinstance(own[name], dict):
            both[name] = merged(shared[name], own[name])
    return both


def _short(name: str, value: Any) -> Any:
    """Writes a user or a resource that is given as a text, and leaves out empty objects."""
    if name == "user" and isinstance(value, str):
        return {"key": value}
    if name == "resource" and isinstance(value, str):
        kind, colon, key = value.partition(":")
        return {"type": kind, **({"key": key} if colon else {})}
    if name in ("user", "resource", "subject"):
        return {n: v for n, v in value.items() if v != {} or n not in _FREE_OBJECTS}
    return value


def _texts(row: Json, value: Any) -> list[str]:
    if (row["send"] == "if_true" and value is False) or (
        row["send"] == "if_not_zero" and value == 0
    ):
        return []
    return [_text(row["name"], one) for one in (value if row["repeated"] else [value])]


def _text(name: str, value: Any) -> str:
    if isinstance(value, bool):
        return "true" if value else "false"
    if name in MOMENTS:
        seconds = datetime.fromisoformat(value).timestamp()
        return str(max(1, math.floor(seconds) if name == MOMENTS[0] else math.ceil(seconds)))
    if isinstance(value, Decimal) and name == "attr_*":
        return _stored(value)
    return str(value)


def _stored(value: Decimal) -> str:
    """Returns the text that the API stores for a decimal attribute."""
    text = f"{abs(value) if value == 0 else value:f}"
    if abs(value) >= _FIRST_WITHOUT_FRACTION:
        return text.partition(".")[0]
    return text if "." in text else f"{text}.0"
