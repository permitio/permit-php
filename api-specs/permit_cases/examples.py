"""Example values for every type of the IR, always the same for the same name."""

import zlib
from typing import Any

from permit_specs.jsontext import Json

UNUSUAL_KEY = "a b+c%é"
UNUSUAL_TEXT = 'a/b c+d%é"\\'
FREE_VALUES: Json = {
    "tier": "gold",
    "seats": 10,
    "ratio": 0.5,
    "active": True,
    "tags": ["a", None],
    "owner": {"team": "core"},
    "large": {"$int": "9007199254740993"},
}
_TEXTS = {
    "action": "read",
    "action_key": "read",
    "access_evaluation_endpoint": "https://pdp.example.com/access/v1/evaluation",
    "access_evaluations_endpoint": "https://pdp.example.com/access/v1/evaluations",
    "bearer_token": "webhook-token-0123456789",
    "description": "What it is for",
    "email": "ann@example.com",
    "element_bearer_token": "login-token-0123456789",
    "first_name": "Ann",
    "group_resource_type_key": "team",
    "group_tenant": "acme",
    "key": "item-1",
    "last_name": "Lee",
    "min_pdp_version": "0.9.0",
    "name": "The name",
    "object": "document:doc-1",
    "operator": "equals",
    "permission": "document:read",
    "permission_name": "document:read",
    "policy_decision_point": "https://pdp.example.com",
    "redirect_url": "https://example.com/login?token=redirect-token-0123456789",
    "relation": "parent",
    "requesting_user_email": "bob@example.com",
    "resource": "document",
    "resource_instance": "document:doc-1",
    "resource_key": "document",
    "role": "editor",
    "role_key": "editor",
    "search_action_endpoint": "https://pdp.example.com/access/v1/search/action",
    "search_resource_endpoint": "https://pdp.example.com/access/v1/search/resource",
    "search_subject_endpoint": "https://pdp.example.com/access/v1/search/subject",
    "secret": "stored-secret-0123456789",
    "subject": "folder:f1",
    "subject_resource": "folder",
    "support_link": "https://example.com/support",
    "tenant": "acme",
    "token": "session-token-0123456789",
    "url": "https://example.com/hook",
    "urn_namespace": "acme-docs",
    "user": "ann",
}
_LISTS = {
    "actions": ["read", "write"],
    "assigned_roles": ["document:doc-1#editor", "document:doc-2#viewer"],
    "extends": ["viewer", "commenter"],
    "permissions": ["document:read", "document:write"],
    "resource_types": ["document", "folder"],
    "resources": ["document:doc-1", "folder:f1"],
    "roles": ["editor", "viewer"],
    "tenants": ["acme", "globex"],
    "users": ["ann", "bob"],
}
_NAMES_IN_A_MAP = {
    "action_groups": "editing",
    "actions": "read",
    "attributes": "owner",
    "headers": "X-Region",
    "relations": "parent",
    "roles": "editor",
    "roles_to_levels": "LEVEL_1",
}
_TIMES = {
    "created_at": "2026-01-02T03:04:05Z",
    "updated_at": "2026-02-03T04:05:06.123456Z",
}
_NUMBERS = {"ttl": 900, "error_code": 404, "shard_id": 0, "num_shards": 3, "priority": 7}
_FIELDS: dict[tuple[str, str], Any] = {
    ("AccessRequestListItem", "type"): "access_request",
    ("AccessRequestRead", "type"): "access_request",
    ("OperationApprovalListItem", "type"): "operation_approval",
    ("OperationApprovalRead", "type"): "operation_approval",
    ("Jwks", "keys"): [{"kty": "RSA", "kid": "k1", "n": "AQAB", "e": "AQAB"}],
    ("ProxyConfigCreate", "auth_mechanism"): "Bearer",
    ("ProxyConfigUpdate", "auth_mechanism"): "Bearer",
    ("PolicyGuardConditionSet", "value"): "core",
    ("RelationCreate", "key"): "parent",
    ("ResourceCreate", "relations"): {"parent": "folder"},
    ("ResourceReplace", "relations"): {"parent": "folder"},
    ("ResourceUpdate", "relations"): {"parent": "folder"},
}
# The only setting of its model. The SDK sends false for it if the caller sets nothing.
_ALWAYS_SENT = {("RoleDerivationSettings", "no_direct_roles_on_object")}

_LONG = 6


class Examples:
    """Makes objects of the models: with every field, or with only the required ones."""

    def __init__(self, models: list[Json]) -> None:
        self._models = {model["name"]: model for model in models}

    def model(self, name: str, *, full: bool, text: str | None = None) -> Json:
        """Returns an object. `text` stands for every text that has no form of its own."""
        model = self._models[name]
        found: Json = {}
        for field in model["fields"]:
            given = field["required"] and not field["nullable"]
            if full or given or (name, field["name"]) in _ALWAYS_SENT:
                found[field["name"]] = self._field(name, field, full=full, text=text)
            elif field["required"] and (model["direction"] == "reply" or field["clears"]):
                found[field["name"]] = None
        return found

    def sent(self, kind: Json, value: Any) -> Any:
        """Returns what a client sends for the value of a caller.

        A field that the API requires and that null does not clear is sent as null if it is not
        set, and a setting that the API needs is sent as false.
        """
        if kind["kind"] == "list" and isinstance(value, list):
            return [self.sent(kind["items"], item) for item in value]
        if kind["kind"] == "map" and isinstance(value, dict):
            return {name: self.sent(kind["values"], item) for name, item in value.items()}
        if kind["kind"] != "model" or not isinstance(value, dict):
            return value
        found: Json = {}
        for field in self._models[kind["name"]]["fields"]:
            name = field["name"]
            if name in value:
                found[name] = self.sent(field["type"], value[name])
            elif (kind["name"], name) in _ALWAYS_SENT:
                found[name] = False
            elif field["required"] and field["nullable"] and not field["clears"]:
                found[name] = None
        return found

    def way_to(self, kind: Json, model: str) -> list[str] | None:
        """Returns the names from a type to a model in it, or None. A list has no name."""
        if kind["kind"] == "list":
            return self.way_to(kind["items"], model)
        if kind["kind"] == "map":
            way = self.way_to(kind["values"], model)
            return None if way is None else ["first", *way]
        if kind["kind"] != "model":
            return None
        if kind["name"] == model:
            return []
        for field in self._models[kind["name"]]["fields"]:
            way = self.way_to(field["type"], model)
            if way is not None:
                return [field["name"], *way]
        return None

    def along(self, kind: Json, way: list[str], inner: Any) -> Any:
        """Returns a value with only what is required, and with `inner` at the end of the way."""
        if kind["kind"] == "list":
            return [self.along(kind["items"], way, inner)]
        if not way:
            return inner
        if kind["kind"] == "map":
            return {way[0]: self.along(kind["values"], way[1:], inner)}
        fields = {field["name"]: field for field in self._models[kind["name"]]["fields"]}
        found = self.along(fields[way[0]]["type"], way[1:], inner)
        return {**self.model(kind["name"], full=False), way[0]: found}

    def private(
        self, values: list[tuple[Json, Any]], marks: tuple[str, ...] = ("secret", "redacted")
    ) -> list[str]:
        """Returns the texts that no print may show: those of fields with one of the marks.

        A text that is also in another field, or that is short, is not in the list, because it
        can be in a print for another reason.
        """
        found: dict[bool, set[str]] = {True: set(), False: set()}
        for kind, value in values:
            self._collect(kind, value, marks, found)
        return sorted(text for text in found[True] - found[False] if len(text) >= _LONG)

    def _collect(
        self, kind: Json, value: Any, marks: tuple[str, ...], found: dict[bool, set[str]]
    ) -> None:
        if kind["kind"] == "model" and isinstance(value, dict):
            fields = self._models[kind["name"]]["fields"]
            for field in fields:
                if any(field[mark] for mark in marks):
                    found[True] |= texts_in(value.get(field["name"]))
                else:
                    self._collect(field["type"], value.get(field["name"]), marks, found)
        elif kind["kind"] == "page" and isinstance(value, dict):
            self._collect({"kind": "list", "items": kind["items"]}, value["data"], marks, found)
        elif kind["kind"] in ("list", "page") and isinstance(value, list):
            for item in value:
                self._collect(kind["items"], item, marks, found)
        elif kind["kind"] == "map" and isinstance(value, dict):
            for item in value.values():
                self._collect(kind["values"], item, marks, found)
        else:
            found[False] |= texts_in(value)

    def value(self, name: str, kind: Json, *, full: bool, text: str | None = None) -> Any:
        """Returns a value of a type. Its name decides which text or number it is."""
        match kind["kind"]:
            case "string":
                return text or text_for(name)
            case "uuid":
                return uuid_for(name)
            case "date-time":
                return _TIMES.get(name, "2026-03-04T05:06:07Z")
            case "integer":
                return _NUMBERS.get(name, 10 + zlib.crc32(name.encode()) % 80)
            case "number":
                return 2.5
            case "boolean":
                return True
            case "any":
                return FREE_VALUES if full else {}
            case "enum":
                return self._models[kind["name"]]["values"][0]
            case "model":
                return self.model(kind["name"], full=full, text=text)
            case "union":
                return self.value(name, kind["options"][-1], full=full, text=text)
            case "list":
                return self._list(name, kind["items"], full=full, text=text)
            case "map":
                return self._map(name, kind["values"], full=full, text=text)
        raise ValueError(f"There is no example for the type {kind['kind']}.")

    def _field(self, model: str, field: Json, *, full: bool, text: str | None) -> Any:
        name, kind, default = field["name"], field["type"], field["default"]
        if (model, name) in _FIELDS:
            return _FIELDS[model, name]
        if kind["kind"] == "boolean":
            return default is not True
        if kind["kind"] == "enum":
            return next(v for v in self._models[kind["name"]]["values"] if v != default)
        return self.value(name, kind, full=full, text=text)

    def _list(self, name: str, items: Json, *, full: bool, text: str | None) -> list[Any]:
        if items["kind"] == "string":
            return [text] if text else _LISTS.get(name, [f"{name}-1", f"{name}-2"])
        if items["kind"] == "uuid":
            return [uuid_for(f"{name}-1"), uuid_for(f"{name}-2")]
        return [self.value(name, items, full=full, text=text)]

    def _map(self, name: str, values: Json, *, full: bool, text: str | None) -> Json:
        if values["kind"] == "any":
            return FREE_VALUES if full else {}
        if not full:
            return {}
        return {_NAMES_IN_A_MAP.get(name, "first"): self.value(name, values, full=full, text=text)}


def text_for(name: str) -> str:
    """Returns the example text of a name. Two names never have the same text by accident."""
    return _TEXTS.get(name, name.replace("_", "-") + "-1")


def uuid_for(name: str) -> str:
    """Returns the example ID of a name."""
    return f"{zlib.crc32(name.encode()):08x}-0000-4000-8000-000000000001"


def texts_in(value: Any) -> set[str]:
    """Returns every text of a value, at any depth, without the names of its fields."""
    match value:
        case str():
            return {value}
        case list():
            return set().union(*(texts_in(item) for item in value))
        case dict():
            return set().union(*(texts_in(item) for item in value.values()))
    return set()
