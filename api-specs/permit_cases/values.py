"""Values: null and left out, keys and texts that need encoding, numbers, and replies."""

from typing import Any

from permit_cases.calls import ALL, REFUSED, REQUIRED, SCOPE, Calls, vary
from permit_cases.marks import encoded, wire
from permit_cases.targets import encode, target
from permit_specs.jsontext import Json

_INVALID = {"$bytes": "Zmlu7aCA"}
_KEYS = {
    "e-mail": "ann@example.com",
    "space": "a b",
    "plus": "a+b",
    "percent": "100%",
    "accent": "été",
    "chinese": "密",
    "emoji": "😀",
    "pipe-ampersand-equals": "a:b|c&d=e",
    "braces": "{user_id}",
    "three-dots": "...",
    "dot-at-the-start": ".a",
    "dots-inside": "a..b",
    "unreserved": "a-b_c.d~e",
    "quotes": "a'b\"c",
    "brackets": "a[b]<c>",
    "separators": "a,b;c$d!e*f(g)",
    "space-at-the-ends": " a ",
}
# The API takes these, and the PDP does not.
_KEYS_FOR_THE_API = {
    "question-mark": "a?b",
    "number-sign": "a#b",
    "backslash": "a\\b",
    "escaped-slash": "a%2Fb",
    "escaped-dots": "%2e%2e",
    "semicolon-at-the-end": "a;",
}
_REFUSED_KEYS = {
    "empty": "",
    "space": " ",
    "tab": "\t",
    "dot": ".",
    "dots": "..",
    "dots-and-backslash": "..\\a",
    "backslash-and-dots": "a\\..",
    "slash": "a/b",
    "only-a-slash": "/",
    "other-path": "../tenants/t",
    "longer-path": "bob/roles",
}
_CONTROL = {"newline": "a\nb", "null-character": "a\0b", "control-character": "a\u0085b"}
_TEXTS = {
    "quotes-and-backslash": 'a"b\\c',
    "control-characters": "a\n\t\r\u0001b",
    "accent-and-emoji": "é密😀",
    "line-separators": "a\u2028b\u2029c",
    "html": "<a href='x'>&amp;</a>",
    "slashes": "a/b//c",
    "empty": "",
}
_NUMBERS = {
    "largest-with-64-bits": {"$int": str(2**63 - 1)},
    "smallest-with-64-bits": {"$int": str(-(2**63))},
    "above-2-to-53": {"$int": str(2**53 + 1)},
    "fraction": 0.1,
    "small": {"$float": "1.5e-07"},
    "zero": 0,
}
_WIDE = {"largest-without-a-sign": {"$int": str(2**64 - 1)}, "2-to-63": {"$int": str(2**63)}}
_TOO_LARGE = {"2-to-64": {"$int": str(2**64)}, "below-64-bits": {"$int": str(-(2**63) - 1)}}
_NO_NUMBERS = {"nan": "nan", "infinity": "inf", "minus-infinity": "-inf", "1e20": "1e20"}
# The API needs these, and the SDK sends null if the caller sets nothing. A caller who gives null
# may have looked for an object and found none, and the role would then be for the whole tenant.
_ONLY_LEFT_OUT = {("UserInviteCreate", "resource_instance_id")}
_BLANK = {"empty": "", "spaces": "  "}
_FIRST_SECOND, _LAST_SECOND = "1", "253402300799"
_ATTRIBUTE_TEXTS: dict[str, tuple[Any, str]] = {
    "text": ("Gold & more", "Gold & more"),
    "empty": ("", ""),
    "true": (True, "true"),
    "false": (False, "false"),
    "integer": (10, "10"),
    "negative": (-3, "-3"),
    "largest-integer": ({"$int": "9223372036854775807"}, "9223372036854775807"),
    "fraction": (0.5, "0.5"),
    "whole-fraction": ({"$float": "10.0"}, "10.0"),
    "minus-zero": ({"$float": "-0.0"}, "0.0"),
    "small-fraction": ({"$float": "-1.5e-07"}, "-0.00000015"),
    "whole-1e7": ({"$float": "1e7"}, "10000000.0"),
    "whole-1e15": ({"$float": "1e15"}, "1000000000000000.0"),
    "whole-1e16": ({"$float": "1e16"}, "10000000000000000"),
    "whole-2e23": ({"$float": "2e23"}, "200000000000000000000000"),
}


def nulls(maker: Calls) -> list[Json]:
    """Returns the cases of the file nulls.json."""
    models = {model["name"]: model for model in maker.models}
    found = []
    for name, model in models.items():
        fields = [f for f in model.get("fields", []) if model["direction"] != "reply"]
        cleared = [field for field in fields if field["clears"]]
        kept = [
            field
            for field in fields
            if field["nullable"]
            and not field["clears"]
            and (not field["required"] or (name, field["name"]) in _ONLY_LEFT_OUT)
        ]
        holder = _holder(maker, name)
        if not holder:
            continue
        for field in cleared:
            what = f"clears-{name}.{field['name']}"
            found.append(_with_field(maker, holder, name, {field["name"]: None}, what))
        if cleared:
            found.append(_with_field(maker, holder, name, {}, f"unset-{name}"))
        for field in kept:
            strict = field["required"] or field["refuses"] or not _only_creates(maker, name)
            reasons = ["typed"] if strict else ["typed", "null_left_out"]
            what = f"refuses-null-{name}.{field['name']}"
            case = _with_field(maker, holder, name, {field["name"]: None}, what)
            found.append(vary(case, what, **REFUSED, may_skip=reasons))
        for field in cleared:
            if field["required"]:
                found.append(_without(maker, holder, name, field["name"]))
    return [*found, *_empty_settings(maker)]


def _empty_settings(maker: Calls) -> list[Json]:
    """The API needs the only setting of a role derivation, so the SDK sends its default."""
    found = []
    for name, body in {
        "resourceRoles.updateRoleDerivationConditions": {},
        "resourceRoles.createRoleDerivation": {"when": {}},
    }.items():
        case = maker.case(name, REQUIRED)
        given = {**case["args"]["body"], **body} if body else {}
        args = {**case["args"], "body": given}
        request = maker.request(name, args)
        found.append(vary(case, "empty-settings", args=args, request=request))
    return found


def blank_fields(maker: Calls) -> list[Json]:
    """Returns a blank text for each field that refuses one, in every method that sends it."""
    found = []
    for model in maker.models:
        name = model["name"]
        fields = [f for f in model.get("fields", []) if "blank" in f["refuses"]]
        for holder in _holders(maker, name) if fields else []:
            for field in fields:
                for how, blank in _BLANK.items():
                    what = f"refuses-{how}-{name}.{field['name']}"
                    case = _with_field(maker, holder, name, {field["name"]: blank}, what)
                    found.append(vary(case, what, **REFUSED))
    return found


def _holders(maker: Calls, model: str) -> list[tuple[str, list[str]]]:
    """Returns every method whose body holds the model, and the way to it."""
    found = []
    for name, op in maker.operations.items():
        if op["body"]:
            way = maker.examples.way_to(op["body"]["type"], model)
            if way is not None:
                found.append((name, way))
    return found


def _holder(maker: Calls, model: str) -> tuple[str, list[str]] | None:
    """Returns the first method whose body holds the model, and the way to it."""
    return next(iter(_holders(maker, model)), None)


def _only_creates(maker: Calls, model: str) -> bool:
    """Whether a POST sends the model and no PATCH or DELETE does: null can only mean "not set"."""
    methods = {maker.operations[name]["http_method"] for name, _ in _holders(maker, model)}
    return "POST" in methods and not methods & {"PATCH", "DELETE"}


def _with_field(
    maker: Calls, holder: tuple[str, list[str]], model: str, fields: Json, what: str
) -> Json:
    name, way = holder
    op = maker.operations[name]
    case = maker.case(name, REQUIRED)
    inner = {**maker.examples.model(model, full=False), **fields}
    body = maker.examples.along(op["body"]["type"], way, inner)
    args = {**case["args"], "body": body}
    return vary(case, what, args=args, request=maker.request(name, args))


def _without(maker: Calls, holder: tuple[str, list[str]], model: str, field: str) -> Json:
    """Null clears this field, and the API requires it, so the caller has to decide."""
    what = f"needs-{model}.{field}"
    case = _with_field(maker, holder, model, {}, what)
    body = {name: value for name, value in case["args"]["body"].items() if name != field}
    args = {**case["args"], "body": body}
    return vary(case, what, args=args, **REFUSED, may_skip=["typed"])


def encoding(maker: Calls) -> list[Json]:
    """Returns the cases of the file encoding.json."""
    return [
        *_keys(maker),
        *_scopes(maker),
        *_queries(maker),
        *_bodies(maker),
        *_filters(maker),
        *_moments(maker),
    ]


def _keys(maker: Calls) -> list[Json]:
    get, through = maker.case("users.get", REQUIRED), maker.container_case("users.get", REQUIRED)
    found = []
    for name, key in {**_KEYS, **_KEYS_FOR_THE_API}.items():
        args = {"path": {"user_id": key}}
        request = maker.request("users.get", args)
        found.append(vary(get, f"key-{name}", args=args, request=request))
        if name in _KEYS:
            request = maker.request("users.get", args, through_pdp=True)
            found.append(vary(through, f"pdp-key-{name}", args=args, request=request))
    for name, key in _REFUSED_KEYS.items():
        args = {"path": {"user_id": key}}
        found.append(vary(get, f"refuses-key-{name}", args=args, **REFUSED))
        found.append(vary(through, f"pdp-refuses-key-{name}", args=args, **REFUSED))
    for name, key in _CONTROL.items():
        about = "Stricter than the Java SDK 3.0, which sends such a key to the API."
        args = {"path": {"user_id": key}}
        found.append(vary(get, f"refuses-key-{name}", about=about, args=args, **REFUSED))
    invalid = {"args": {"path": {"user_id": _INVALID}}, "may_skip": ["valid_text"]}
    found.append(vary(get, "refuses-key-invalid-text", **invalid, **REFUSED))
    return found


def _scopes(maker: Calls) -> list[Json]:
    get = maker.case("users.get", REQUIRED)
    found = []
    for name, key in {**_KEYS_FOR_THE_API, **_REFUSED_KEYS, "newline": "a\nb"}.items():
        for part in SCOPE:
            derive = {"scope": {**SCOPE, part: key}}
            found.append(vary(get, f"refuses-{part}-{name}", client={}, derive=derive, **REFUSED))
    return found


def _queries(maker: Calls) -> list[Json]:
    listed = maker.case("users.list", REQUIRED)
    texts = {
        **_KEYS,
        **_KEYS_FOR_THE_API,
        **{name: text for name, text in _TEXTS.items() if text},
        "slash": "a/b",
        "other-parameter": "a&b=c d+e#%2F",
    }
    found = []
    for name, text in texts.items():
        args = {"query": {"search": text}}
        request = maker.request("users.list", args)
        found.append(vary(listed, f"search-{name}", args=args, request=request))
    invalid = {"args": {"query": {"search": _INVALID}}, "may_skip": ["valid_text"]}
    found.append(vary(listed, "refuses-search-invalid-text", **invalid, **REFUSED))
    several = maker.case("roleAssignments.list", REQUIRED)
    args = {"query": {"role": ["b", "a", "a b&c"], "user": ["ann"]}}
    request = maker.request("roleAssignments.list", args)
    return [*found, vary(several, "one-pair-for-each-value", args=args, request=request)]


def _bodies(maker: Calls) -> list[Json]:
    found = []
    create = maker.case("tenants.create", REQUIRED)
    for name, text in _TEXTS.items():
        body = {"key": "acme", "name": text, "attributes": {text: [text]}}
        request = {**create["request"], "body": body}
        found.append(vary(create, f"text-{name}", args={"body": body}, request=request))
    body = {"key": "acme", "name": "Acme", "attributes": {"a": [_INVALID]}}
    invalid = {"args": {"body": body}, "may_skip": ["valid_text"]}
    found.append(vary(create, "refuses-invalid-text", **invalid, **REFUSED))
    for name, number in {**_NUMBERS, **_WIDE}.items():
        body = {"key": "acme", "name": "Acme", "attributes": {"n": number, "in": [{"n": number}]}}
        request = {**create["request"], "body": body}
        case = vary(create, f"number-{name}", args={"body": body}, request=request)
        found.append({**case, "may_skip": ["wide_integers"]} if name in _WIDE else case)
    refused = {name: (number, "wide_integers") for name, number in _TOO_LARGE.items()}
    refused |= {name: ({"$float": text}, "finite_numbers") for name, text in _NO_NUMBERS.items()}
    for name, (number, reason) in refused.items():
        body = {"key": "acme", "name": "Acme", "attributes": {"n": number}}
        skip = {} if name == "1e20" else {"may_skip": [reason]}
        found.append(vary(create, f"refuses-{name}", args={"body": body}, **REFUSED, **skip))
    return found


def _filters(maker: Calls) -> list[Json]:
    """An attribute filter has the text that the API stores for the value."""
    listed = maker.case("tenants.list", REQUIRED)
    found = []
    for name, (value, text) in _ATTRIBUTE_TEXTS.items():
        request = {
            **listed["request"],
            "target": f"/v2/facts/p/e/tenants?attr_a={encode(text)}&page=1",
        }
        args = {"query": {"attr_a": value}}
        found.append(vary(listed, f"attribute-{name}", args=args, request=request))
    refused = {
        "list": ["gold"],
        "object": {"tier": "gold"},
        "nan": {"$float": "nan"},
        "infinity": {"$float": "inf"},
        "null": None,
    }
    for name, value in refused.items():
        reasons = ["typed", "finite_numbers"] if name in ("nan", "infinity") else ["typed"]
        args = {"query": {"attr_a": value}}
        found.append(
            vary(listed, f"refuses-attribute-{name}", args=args, **REFUSED, may_skip=reasons)
        )
    args = {"query": {"attr_ ": "gold"}}
    found.append(vary(listed, "refuses-attribute-without-a-name", args=args, **REFUSED))
    return found


def _moments(maker: Calls) -> list[Json]:
    """The API takes whole seconds from 1 on, so a time in a second becomes its start or its end."""
    listed = maker.case("auditLogs.list", REQUIRED)
    names = ("timestamp_from", "timestamp_to")
    table: dict[str, tuple[list[str], list[int]]] = {
        "within-a-second": (
            ["2026-01-01T02:00:00.900+02:00", "2026-01-01T00:01:00.100Z"],
            [1767225600, 1767225661],
        ),
        "of-the-year-1970": (["1970-01-01T00:00:00Z", "1970-01-01T00:00:00Z"], [1, 1]),
    }
    path = maker.operations["auditLogs.list"]["path"]
    ids = {"proj_id": SCOPE["project"], "env_id": SCOPE["environment"]}
    found = []
    for name, (moments, seconds) in table.items():
        pairs = [(key, str(second)) for key, second in zip(names, seconds, strict=True)]
        request = {**listed["request"], "target": target(path, ids, [*pairs, ("page", "1")])}
        args = {"query": dict(zip(names, moments, strict=True))}
        # An SDK can take whole seconds.
        skip = {"may_skip": ["typed"]} if name == "within-a-second" else {}
        found.append(vary(listed, f"times-{name}", args=args, request=request, **skip))
    # The API ignores a time that comes alone, and lists everything.
    alone = {
        "timestamp_from": ("2026-01-01T00:00:00Z", ["1767225600", _LAST_SECOND]),
        "timestamp_to": ("2026-01-01T00:01:00Z", [_FIRST_SECOND, "1767225660"]),
    }
    for name, (moment, both) in alone.items():
        pairs = [*zip(names, both, strict=True), ("page", "1")]
        request = {**listed["request"], "target": target(path, ids, pairs)}
        args = {"query": {name: moment}}
        found.append(vary(listed, f"only-{name}", args=args, request=request))
    late = {"timestamp_from": "2026-01-01T00:01:00Z", "timestamp_to": "2026-01-01T00:00:00Z"}
    found.append(vary(listed, "refuses-an-end-before-the-start", args={"query": late}, **REFUSED))
    return found


def replies(maker: Calls) -> list[Json]:
    """Returns the cases of the file replies.json."""
    return [
        *_broken(maker),
        *_texts_of_replies(maker),
        *_fields(maker),
        *_nulls_in_replies(maker),
        *_other_success(maker),
        *_kept(maker),
    ]


def _broken(maker: Calls) -> list[Json]:
    """No method takes a reply without the fields that it needs."""
    found = []
    for name, op in maker.operations.items():
        if op["reply"]["form"] == "none":
            continue
        case = maker.case(name, REQUIRED)
        fails = {"kind": "unexpected_response", "status": 200}
        for what, text in {"html-reply": "<html></html>", "empty-reply": ""}.items():
            reply = {"status": 200, "text": text}
            found.append(vary(case, what, reply=reply, fail=fails))
    return found


def _texts_of_replies(maker: Calls) -> list[Json]:
    case = maker.case("users.get", REQUIRED)
    good = wire(case["ok"])
    fails = {"kind": "unexpected_response", "status": 200, "says": ["get_user"]}
    key = f'"key":{wire(case["ok"]["key"])}'
    broken: Json = {
        "null": "null",
        "list": f"[{good}]",
        "cut-text": good[:-1],
        "text-after-it": good + "x",
        "second-object": good + good,
        "name-twice": good.replace(key, f'"key":"a",{key}'),
        "comment": "/* */" + good,
        "comma-at-the-end": good[:-1] + ",}",
        "single-quotes": good.replace('"', "'"),
        "upper-case-literal": good[:-1] + ',"added":TRUE}',
        "invalid-text": {"$bytes": encoded(good.encode()[:-2] + b'\xed\xa0\x80"}')},
    }
    return [
        vary(case, f"reply-{name}", reply={"status": 200, "text": text}, fail=fails)
        for name, text in broken.items()
    ]


def _fields(maker: Calls) -> list[Json]:
    """A field that is always there has to be there, with its type."""
    case = maker.case("users.get", REQUIRED)
    good = case["ok"]
    model = next(model for model in maker.models if model["name"] == "UserRead")
    fails = {"kind": "unexpected_response", "status": 200}
    found = []
    for field in model["fields"]:
        name = field["name"]
        bodies = {f"wrong-type-of-{name}": {**good, name: {"a": 1} if name != "attributes" else 1}}
        if field["required"]:
            bodies[f"without-{name}"] = {key: v for key, v in good.items() if key != name}
        if field["required"] and not field["nullable"]:
            bodies[f"null-as-{name}"] = {**good, name: None}
        for what, body in bodies.items():
            found.append(vary(case, what, reply={"status": 200, "body": body}, fail=fails))
    return found


def _nulls_in_replies(maker: Calls) -> list[Json]:
    """A field that can be missing can also be null, whatever the spec says."""
    found, seen = [], set()
    for name, op in maker.operations.items():
        kind = op["reply"]["type"]
        if kind is None or op["reply"]["field"]:
            continue
        item = kind["items"] if kind["kind"] in ("list", "page") else kind
        for model in maker.models:
            fields = [f["name"] for f in model.get("fields", []) if not f["required"]]
            way = maker.examples.way_to(item, model["name"])
            if not fields or way is None or model["name"] in seen:
                continue
            seen.add(model["name"])
            inner = maker.examples.model(model["name"], full=False) | dict.fromkeys(fields)
            found.append(
                maker.answered(name, maker.examples.along(item, way, inner), model["name"])
            )
    return found


def _other_success(maker: Calls) -> list[Json]:
    """Every status from 200 to 299 is a success, also one that the spec does not list."""
    create, delete = maker.case("users.create", REQUIRED), maker.case("users.delete", REQUIRED)
    accepted = {"status": 202, "text": "accepted"}
    return [
        vary(create, "status-201", reply={**create["reply"], "status": 201}, ok=create["ok"]),
        vary(delete, "status-202-with-a-text", reply=accepted, ok=None),
    ]


def _kept(maker: Calls) -> list[Json]:
    """What an SDK keeps as it is: numbers, a value that a later API adds, and moments."""
    case = maker.case("users.get", REQUIRED)
    found = []
    for name, number in {**_NUMBERS, **_WIDE, "30-digits": {"$int": "9" * 30}}.items():
        body = {**case["ok"], "attributes": {"n": number, "in": [number]}}
        changed = vary(case, f"number-{name}", reply={"status": 200, "body": body}, ok=body)
        skip = name in _WIDE or name == "30-digits"
        found.append({**changed, "may_skip": ["wide_integers"]} if skip else changed)
    for name, text in {
        "offset": "2026-01-02T05:04:05+02:00",
        "no-zone": "2026-01-02T03:04:05",
        "microseconds": "2026-01-02T03:04:05.123456Z",
    }.items():
        body = {**case["ok"], "created_at": text}
        found.append(vary(case, f"time-{name}", reply={"status": 200, "body": body}, ok=body))
    never = {"status": 200, "body": {**case["ok"], "created_at": "2026-02-30T00:00:00Z"}}
    fails = {"kind": "unexpected_response", "status": 200}
    found.append(vary(case, "day-that-does-not-exist", reply=never, fail=fails))
    attribute = maker.case("resourceAttributes.get", REQUIRED)
    body = {**attribute["ok"], "type": "a_type_of_a_later_api"}
    found.append(vary(attribute, "later-type", reply={"status": 200, "body": body}, ok=body))
    return [*found, *_one_or_many(maker)]


def _one_or_many(maker: Calls) -> list[Json]:
    """The audience of a JWKS config is one text or several, and the SDK always gives a list."""
    case = maker.case("environments.get", ALL)
    plain = maker.case("environments.get", REQUIRED)
    found = []
    for name, sent in {"one": "https://a", "several": ["https://a", "https://b"]}.items():
        jwks = {**case["ok"]["jwks"], "audience": sent, "issuer": sent}
        listed = sent if isinstance(sent, list) else [sent]
        ok = {**plain["ok"], "jwks": {**jwks, "audience": listed, "issuer": listed}}
        reply = {"status": 200, "body": {**plain["ok"], "jwks": jwks}}
        found.append(vary(plain, f"{name}-audience", reply=reply, ok=ok))
    return found
