"""A small API with one list, one creation and one PDP check, for the tests."""

import copy
from typing import Any

from permit_specs.jsontext import Json
from permit_specs.kitdata import KitData

TEXT = {"type": "string"}
SCOPE = "/v2/facts/{proj_id}/{env_id}"


def ref(name: str) -> Json:
    """Returns a reference to a schema."""
    return {"$ref": f"#/components/schemas/{name}"}


def reply(schema: Json, status: str = "200") -> Json:
    """Returns the replies of an operation with one successful reply."""
    return {status: {"content": {"application/json": {"schema": schema}}}}


def body(schema: Json) -> Json:
    """Returns the body of a request."""
    return {"required": True, "content": {"application/json": {"schema": schema}}}


def model(fields: Json, *required: str) -> Json:
    """Returns a schema with fixed fields."""
    return {"type": "object", "properties": fields, "required": list(required)}


def _api() -> Json:
    return {
        "openapi": "3.1.0",
        "paths": {
            f"{SCOPE}/pets": {
                "get": {
                    "operationId": "list_pets",
                    "parameters": [
                        {"in": "query", "name": "page", "schema": {"type": "integer"}},
                        {
                            "in": "query",
                            "name": "per_page",
                            "schema": {"type": "integer", "default": 30, "maximum": 100},
                        },
                        {
                            "in": "query",
                            "name": "kind",
                            "schema": {
                                "anyOf": [{"type": "array", "items": TEXT}, {"type": "null"}]
                            },
                        },
                        {"in": "query", "name": "old", "schema": TEXT},
                    ],
                    "responses": reply(ref("PetPage")),
                },
                "post": {
                    "operationId": "create_pet",
                    "requestBody": body(ref("PetCreate")),
                    "responses": reply(ref("PetRead"), "201"),
                },
            },
            f"{SCOPE}/pets/{{pet_id}}": {
                "delete": {
                    "operationId": "delete_pet",
                    "summary": "Delete a pet (EAP)",
                    "responses": {"204": {"description": "gone"}},
                }
            },
            "/v2/internal": {"get": {"operationId": "internal", "responses": reply({})}},
        },
        "components": {
            "schemas": {
                "PetPage": model(
                    {
                        "data": {"type": "array", "items": ref("PetRead")},
                        "total_count": {"type": "integer"},
                        "page_count": {"type": "integer"},
                    },
                    "data",
                ),
                "PetCreate": model(
                    {
                        "key": {**TEXT, "description": "The key.", "maxLength": 9},
                        "email": {"anyOf": [TEXT, {"type": "null"}]},
                        "color": ref("Color"),
                    },
                    "key",
                ),
                "PetRead": model(
                    {
                        "key": TEXT,
                        "email": {"anyOf": [TEXT, {"type": "null"}]},
                        "token": TEXT,
                        "born_at": {"type": "string", "format": "date-time"},
                        "attributes": {"type": "object"},
                    },
                    "key",
                    "born_at",
                ),
                "Color": {"type": "string", "enum": ["red", "blue"]},
            }
        },
    }


def _pdp() -> Json:
    return {
        "openapi": "3.1.0",
        "paths": {
            "/allowed": {
                "post": {
                    "operationId": "is_allowed",
                    "requestBody": body(ref("Query")),
                    "responses": reply(ref("Result")),
                }
            },
            "/facts/pets": {
                "post": {"operationId": "create_pet_facts", "responses": reply({}, "201")}
            },
        },
        "components": {
            "schemas": {
                "Query": model({"action": TEXT}, "action"),
                "Result": model({"allow": {"type": "boolean", "default": False}}),
            }
        },
    }


def _registry() -> Json:
    return {
        "reasons": {"internal": "Not for callers."},
        "api": [
            _row("GET", "/pets", "list_pets", "list", reply="page", resend="if_failed"),
            _row(
                "POST",
                "/pets",
                "create_pet",
                "create",
                reply="one",
                resend="if_failed",
                resendWhen=[{"field": "color", "value": "red", "resend": "never"}],
                waits=True,
            ),
            _row(
                "DELETE",
                "/pets/{pet_id}",
                "delete_pet",
                "delete",
                stage="early-access",
                reply="none",
                resend="if_failed",
            ),
            {
                "route": "GET /v2/internal",
                "id": "internal",
                "stage": "ga",
                "status": "excluded",
                "reason": "internal",
            },
        ],
        "pdp": [
            {
                "route": "POST /allowed",
                "id": "is_allowed",
                "stage": "ga",
                "servedBy": "container",
                "reply": "one",
                "status": "covered",
                "service": "permit",
                "method": "check",
                "resend": "if_failed",
            },
            {
                "route": "POST /facts/pets",
                "id": "create_pet_facts",
                "stage": "ga",
                "servedBy": "container",
                "status": "covered",
                "service": "pets",
                "method": "create",
            },
        ],
    }


def _row(verb: str, path: str, operation: str, method: str, **more: Any) -> Json:
    return {
        "route": f"{verb} {SCOPE}{path}",
        "id": operation,
        "stage": "ga",
        "status": "covered",
        "service": "pets",
        "method": method,
        **more,
    }


def _models() -> Json:
    return {
        "names": {"born_at": "birthday"},
        "notes": {
            "Color.red": "Like a fox.",
            "PetRead": "See [[pets.create]].",
            "PetRead.key": "Unique.",
        },
        "spelling": {},
        "refuses": {"pdp-container#Query.action": ["blank"]},
        "models": [
            {"schema": "Color", "name": "Color"},
            {"schema": "PetCreate", "name": "PetCreate", "required": ["key"]},
            {"schema": "PetPage", "as": "page"},
            {"schema": "PetRead", "name": "PetRead"},
            {"schema": "pdp-container#Query", "name": "Query", "required": ["action"]},
            {
                "schema": "pdp-container#Result",
                "as": "internal",
                "name": "CheckResult",
                "reason": "The method returns the decision.",
            },
        ],
        "fields": [
            {"field": "*.attributes", "as": "redacted", "reason": "Personal data."},
            {"field": "*.email", "as": "redacted"},
            {"field": "PetRead.token", "as": "secret"},
            {
                "field": "pdp-container#Result.allow",
                "as": "required",
                "reason": "No reply without a decision.",
            },
        ],
    }


def _calls() -> Json:
    return {
        "throughContainer": ["pets"],
        "services": {"permit": "Checks.", "pets": "The pets."},
        "filters": {
            "pet": [
                {
                    "name": "kind",
                    "doc": "Lists some kinds.",
                    "value": "The kinds.",
                    "refuses": ["empty"],
                },
                {"name": "attr_*", "doc": "By attribute.", "value": "A text."},
            ]
        },
        "omitted": [{"parameter": "query old", "reason": "Deprecated."}],
        "helpers": [{"names": ["permit.close"], "doc": "Closes the client.", "java": ["close()"]}],
        "calls": [
            {
                "call": "pets.create",
                "doc": "Creates a pet.",
                "arguments": [{"name": "pet", "to": "body", "doc": "The pet."}],
                "java": ["PetRead create(PetCreate pet)"],
            },
            {
                "call": "pets.delete",
                "doc": "Deletes a pet.",
                "arguments": [{"name": "pet", "to": "path pet_id", "doc": "The key."}],
                "java": ["void delete(String pet)"],
            },
            {
                "call": "pets.list",
                "doc": "Lists the pets, as [[pets.all]] does.",
                "filters": "pet",
                "iterator": {"name": "all"},
                "java": ["Page<PetRead> list(PetListOptions options)"],
            },
            {
                "call": "permit.check",
                "name": "check",
                "doc": "Checks.",
                "arguments": [{"name": "action", "to": "body action", "doc": "The action."}],
                "reads": {"field": "allow", "type": "boolean"},
                "java": ["boolean check(String action)"],
            },
        ],
    }


COUNTS = {"api": 3, "pdp": 2}


def data() -> KitData:
    """Returns new data of a small kit without a problem."""
    return copy.deepcopy(
        KitData(
            specs={
                "control-plane": _api(),
                "pdp-container": _pdp(),
                "pdp-cloud": {"openapi": "3.1.0", "paths": {}, "components": {"schemas": {}}},
            },
            sources={"control-plane": {"url": "https://api.example.com"}},
            registry=_registry(),
            behaviour={"facts": [], "sources": {}, "nulls": _nulls()},
            models=_models(),
            calls=_calls(),
        )
    )


def _nulls() -> list[Json]:
    return [{"field": "PetCreate.email", "null": "clears", "source": "api"}]
