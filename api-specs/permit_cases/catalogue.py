"""Puts all cases together: the content of every file of conformance/."""

from collections.abc import Iterator
from typing import Any

from permit_cases import (
    authzen,
    calls,
    checks,
    errors,
    facts,
    files,
    paging,
    retries,
    settings,
    values,
)
from permit_cases.decisions import Decisions
from permit_specs.jsontext import Json

_AUTHZEN = "Every method of authZen, what is no decision, and the pages of a search."
_CHECKS = (
    "The rules of every permission check: replies that are no decision, refused arguments, "
    "tenants, contexts and headers."
)
_FACTS = (
    "Facts through the PDP container: every such method, the wait for the change, and refused "
    "keys and scopes."
)
_PAGING = "Pages of lists, and iterators over all pages."
_ERRORS = "The kind of each error, and what is read from its body."
_RETRIES = "The resend rule of every method, and what ends a call."
_NULLS = "Fields that null clears, that are left out, and that cannot be null."
_ENCODING = "Keys, texts and numbers in paths, queries and bodies."
_REPLIES = "Replies that are no answer, and what is kept of those that are."
_REFUSALS = "Arguments that are refused before anything is sent."
_SECRETS = "Texts that no print, error or log may show."
_SETTINGS = "The scope of the API key, and settings that are refused."


def build(ir: Json) -> dict[str, str]:
    """Returns the text of every file by its name. The same IR always gives the same texts."""
    maker, decisions = calls.Calls(ir), Decisions(ir)
    found = {
        name: files.document(about, cases, reply_defaults(ir))
        for name, about, cases in (
            *_services(ir, maker, decisions),
            (
                "authZen",
                _AUTHZEN,
                _every_method(maker, decisions, "authZen") + authzen.cases(decisions),
            ),
            ("checks", _CHECKS, checks.cases(decisions)),
            ("facts", _FACTS, facts.cases(maker)),
            ("paging", _PAGING, paging.cases(maker)),
            ("errors", _ERRORS, errors.cases(maker)),
            ("retries", _RETRIES, retries.cases(maker)),
            ("nulls", _NULLS, values.nulls(maker)),
            ("encoding", _ENCODING, values.encoding(maker)),
            ("replies", _REPLIES, values.replies(maker)),
            ("refusals", _REFUSALS, settings.refusals(maker)),
            ("secrets", _SECRETS, settings.secrets(maker)),
            ("settings", _SETTINGS, settings.settings(maker)),
        )
    }
    return {f"{name}.json": files.write(content) for name, content in found.items()}


def _services(
    ir: Json, maker: calls.Calls, decisions: Decisions
) -> Iterator[tuple[str, str, list[Json]]]:
    for service in ir["services"]:
        name = service["name"]
        if name != "authZen":
            about = (
                f"Every method of {name}: all options, only what is required, unusual keys, an "
                "error, and refused keys."
            )
            yield name, about, _every_method(maker, decisions, name)


def reply_defaults(ir: Json) -> dict[str, list[Any]]:
    """Returns what an SDK can give for a field that the reply does not have, apart from null.

    That is the default of the spec, and an empty object or list for a field of that type.
    """
    empty: dict[str, Any] = {"map": {}, "list": []}
    found: dict[str, list[Any]] = {}
    for model in ir["models"]:
        for field in model.get("fields", []):
            if model["direction"] == "request":
                continue
            values = found.setdefault(field["name"], [])
            for value in (field["default"], empty.get(field["type"]["kind"])):
                if value is not None and value not in values:
                    values.append(value)
    return {name: found[name] for name in sorted(found) if found[name]}


def _every_method(maker: calls.Calls, decisions: Decisions, service: str) -> list[Json]:
    cases = decisions.of_service(service)
    for name, op in maker.operations.items():
        if op["service"] != service:
            continue
        shapes = (calls.ALL, calls.REQUIRED, calls.KEYS)
        cases += calls.distinct(maker.case(name, shape) for shape in shapes)
        cases += [maker.failure(name), *maker.refusals(name)]
    return cases
