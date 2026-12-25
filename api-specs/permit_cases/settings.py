"""Arguments and settings that are refused, the scope of the API key, and what is never shown."""

from typing import Any

from permit_cases.calls import ALL, FACTS, REFUSED, REQUIRED, SCOPE, Calls, vary
from permit_cases.files import SECRETS
from permit_cases.values import blank_fields
from permit_specs.jsontext import Json

_LOOKUP = {"server": "api", "method": "GET", "target": "/v2/api-key/scope"}
_BLANK = {"empty": "", "spaces": "  "}
# No server can have a name in `.invalid`, so an SDK that takes such a URL reaches nobody.
_URLS = {
    "empty": "",
    "no-scheme": "api.example.invalid",
    "other-scheme": "ftp://api.example.invalid",
    "no-host": "http://",
    "credentials": "https://user:hidden@api.example.invalid",
    "query": "https://api.example.invalid?token=hidden",
    "fragment": "https://api.example.invalid#hidden",
    "port-zero": "http://localhost:0",
    "port-too-large": "http://localhost:70000",
    "dots": "https://api.example.invalid/a/../b",
    "space-at-the-end": "https://api.example.invalid ",
    "newline": "https://api.example.invalid\n",
}
_ECHO = "It cannot use <{}> here"
# With this key, the path of the call is the one of another method.
_OTHER_ROUTES = {
    "apiKeys.get": ("api_key_id", "scope"),
    "resourceInstances.get": ("instance_id", "detailed"),
}
# Secrets of a proxy config that have no credential in them.
_NO_CREDENTIAL: dict[str, tuple[str, Any]] = {
    "an-empty-token": ("Bearer", ""),
    "a-blank-token": ("Bearer", "  "),
    "an-empty-login": ("Basic", ":"),
    "a-blank-login": ("Basic", "  :  "),
    "no-headers": ("Headers", {}),
    "an-empty-header": ("Headers", {"X-Region": "eu", "X-Key": ""}),
    "a-blank-header": ("Headers", {"X-Key": "  "}),
}


def refusals(maker: Calls) -> list[Json]:
    """Returns the cases of the file refusals.json: arguments that are never sent."""
    found = []
    for name, op in maker.operations.items():
        case = maker.case(name, REQUIRED)
        for row in op["query"]:
            if "blank" in row["refuses"]:
                found += _blank_filter(case, row)
            if "empty" in row["refuses"]:
                args = {**case["args"], "query": {row["name"]: []}}
                what = f"refuses-empty-list-in-{row['name']}"
                found.append(vary(case, what, args=args, **REFUSED))
            if row["name"] == "wait":
                found += _waits(maker, name)
        if any(row["in"] == "header" for row in op["arguments"]):
            found += _tokens(case)
        for argument in op["arguments"]:
            if argument["in"] == "path":
                path = {**case["args"]["path"], argument["key"]: " "}
                what = f"refuses-blank-{argument['key']}"
                found.append(vary(case, what, args={**case["args"], "path": path}, **REFUSED))
    return [
        *found,
        *_null_filters(maker),
        *blank_fields(maker),
        *_other_routes(maker),
        *_no_role(maker),
        *_reviews(maker),
        *_credentials(maker),
        *_no_credentials(maker),
        *_rules(maker),
        *_user_sets_with_a_resource(maker),
    ]


def _blank_filter(case: Json, row: Json) -> list[Json]:
    found = []
    for name, blank in _BLANK.items():
        value = ["a", blank] if row["repeated"] else blank
        args = {**case["args"], "query": {row["name"]: value}}
        skip = {"may_skip": ["typed"]} if row["type"]["kind"] == "enum" else {}
        what = f"refuses-{name}-{row['name']}"
        found.append(vary(case, what, args=args, **REFUSED, **skip))
    return found


def _null_filters(maker: Calls) -> list[Json]:
    """Returns one case for each service with filters: null for one that narrows its list."""
    found: dict[str, Json] = {}
    for name, op in maker.operations.items():
        filters = [row for row in op["query"] if row["source"] == "filter"]
        if op["service"] in found or not filters:
            continue
        option = min(filters, key=_order_for_null)["name"].replace("*", "tier")
        case = maker.case(name, REQUIRED)
        args = {**case["args"], "query": {option: None}}
        what = f"refuses-null-in-{option}"
        found[op["service"]] = vary(case, what, args=args, **REFUSED, may_skip=["typed"])
    return list(found.values())


def _order_for_null(row: Json) -> tuple[bool, bool, bool]:
    """A filter with several keys comes first, then one with a key or a text, then attributes."""
    return not row["repeated"], row["type"]["kind"] != "string", row["name"] == "attr_*"


def _other_routes(maker: Calls) -> list[Json]:
    """A key that is a word of the API there. Where it names no other route, it is sent."""
    found = []
    for name, (argument, key) in _OTHER_ROUTES.items():
        args = {"path": {argument: key}}
        case = maker.case(name, REQUIRED)
        found.append(vary(case, f"refuses-the-key-{key}", args=args, **REFUSED))
    through = maker.container_case("resourceInstances.get", REQUIRED)
    detailed = {"path": {"instance_id": "detailed"}}
    found.append(vary(through, "pdp-refuses-the-key-detailed", args=detailed, **REFUSED))
    sent = {
        "resourceInstances.get": ("takes-detailed-with-its-resource", "document:detailed"),
        "resourceInstances.update": ("takes-the-key-detailed", "detailed"),
        "resourceInstances.delete": ("takes-the-key-detailed", "detailed"),
    }
    for name, (what, key) in sent.items():
        case = maker.case(name, REQUIRED)
        args = {**case["args"], "path": {"instance_id": key}}
        found.append(vary(case, what, args=args, request=maker.request(name, args)))
    return found


def _no_role(maker: Calls) -> list[Json]:
    """An empty text for the role has a meaning of its own here: users without any role."""
    found = []
    for name in ("tenants.listTenantUsers", "users.list"):
        case = maker.case(name, REQUIRED)
        args = {**case["args"], "query": {"role": ""}}
        request = maker.request(name, args)
        found.append(vary(case, "empty-role", args=args, request=request))
    return found


def _waits(maker: Calls, name: str) -> list[Json]:
    """The API waits for up to a minute. Some calls leave out a wait of zero."""
    case = maker.case(name, REQUIRED)
    found = []
    for wait in (0, 60, 0.5):
        args = {**case["args"], "query": {"wait": wait}}
        what = f"wait-{str(wait).replace('.', '-')}"
        found.append(vary(case, what, args=args, request=maker.request(name, args)))
    for what, wait in {"below-zero": -1, "above-a-minute": 61}.items():
        args = {**case["args"], "query": {"wait": wait}}
        found.append(vary(case, f"refuses-wait-{what}", args=args, **REFUSED))
    return found


def _tokens(case: Json) -> list[Json]:
    return [
        vary(case, f"refuses-token-{name}", args={**case["args"], "token": token}, **REFUSED)
        for name, token in {"empty": "", "newline": "a\nb", "space": "a b"}.items()
    ]


def _reviews(maker: Calls) -> list[Json]:
    """Approving gives the role that the request asks for."""
    found = []
    for name in ("accessRequests.approve", "elements.approveAccessRequest"):
        case = maker.case(name, REQUIRED)
        args = {**case["args"], "body": {**case["args"]["body"], "role": "admin"}}
        found.append(vary(case, "refuses-a-role", args=args, **REFUSED))
    return found


def _credentials(maker: Calls) -> list[Json]:
    """The kind of the secret decides which auth mechanism fits."""
    create = maker.case("proxyConfigs.create", REQUIRED)
    found = []
    kinds = {
        "Bearer": "opaque-credential",
        "Basic": "user:opaque-credential",
        "Headers": {"X-Key": "opaque-credential"},
    }
    for mechanism, secret in kinds.items():
        body = {**create["args"]["body"], "auth_mechanism": mechanism, "secret": secret}
        request = {**create["request"], "body": body}
        what = f"secret-for-{mechanism.lower()}"
        found.append(vary(create, what, args={"body": body}, request=request))
    return found


def _no_credentials(maker: Calls) -> list[Json]:
    """A credential without content is refused. Some services take a user or a password alone."""
    found = []
    for name in ("proxyConfigs.create", "proxyConfigs.update"):
        case = maker.case(name, REQUIRED)

        def with_secret(mechanism: str, secret: Any, case: Json = case) -> Json:
            body = {**case["args"]["body"], "auth_mechanism": mechanism, "secret": secret}
            return {**case["args"], "body": body}

        for what, (mechanism, secret) in _NO_CREDENTIAL.items():
            args = with_secret(mechanism, secret)
            found.append(vary(case, f"refuses-{what}", args=args, **REFUSED))
        for what, secret in {"a-user-alone": "key:", "a-password-alone": ":key"}.items():
            args = with_secret("Basic", secret)
            request = maker.request(name, args)
            found.append(vary(case, f"takes-{what}", args=args, request=request))
    return found


def _user_sets_with_a_resource(maker: Calls) -> list[Json]:
    """A user set has no resource. Without a type, the API makes a user set."""
    case = maker.case("conditionSets.create", REQUIRED)
    body = {**case["args"]["body"], "resource_id": "document"}
    named = {**body, "type": "userset"}
    return [
        vary(case, "refuses-a-resource-without-a-type", args={"body": body}, **REFUSED),
        vary(case, "refuses-a-resource-of-a-user-set", args={"body": named}, **REFUSED),
    ]


def _rules(maker: Calls) -> list[Json]:
    """A rule of a policy guard for a role. The cases with all options have a user set."""
    found = []
    for name in ("policyGuards.createRule", "policyGuards.deleteRule"):
        case = maker.case(name, REQUIRED)
        args = {**case["args"], "body": {**case["args"]["body"], "role_key": "editor"}}
        request = maker.request(name, args)
        found.append(vary(case, "rule-for-a-role", args=args, request=request))
    return found


def secrets(maker: Calls) -> list[Json]:
    """Returns the cases of the file secrets.json: texts that no print, error or log shows."""
    found = []
    for name in maker.operations:
        case = maker.case(name, ALL)
        op = maker.operations[name]
        given = [(op["body"]["type"], case["args"]["body"])] if op["body"] else []
        given += [(op["reply"]["type"], case["reply"].get("body"))] if op["reply"]["type"] else []
        if private := maker.examples.private(given):
            client = {**case.get("client", {}), "log": True}
            hides = [{"$secret": "api_key"}, *private]
            found.append(vary(case, "shows-no-secret", client=client, hides=hides))
        if echo := _echo(maker, case):
            found.append(echo)
    return [*found, _refused_approval(maker), *_keys(maker)]


def _echo(maker: Calls, case: Json) -> Json | None:
    """An error can repeat a credential of the request."""
    op = maker.operations[case["do"]]
    if not op["body"]:
        return None
    body = (op["body"]["type"], case["args"]["body"])
    secrets = maker.examples.private([body], marks=("secret",))
    if not secrets:
        return None
    text = " ".join(_ECHO.format(secret) for secret in secrets)
    reply = {"status": 400, "body": {"message": text, "additional_info": {"input": text}}}
    failure = {"kind": "api", "status": 400, "says": [op["name"]]}
    client = {**case.get("client", {}), "log": True}
    changes = {"client": client, "reply": reply, "fail": failure, "hides": secrets}
    return vary(case, "hides-an-echo", **changes)


def _refused_approval(maker: Calls) -> Json:
    """The reply can have the address of the invite, which is not the one of the request."""
    case = maker.case("userInvites.approve", REQUIRED)
    asked, stored, name = case["args"]["body"]["email"], "bea.stone@example.org", "Bea Stone"
    code = "INVITE_REFUSED"
    body = {
        "id": "request-1",
        "title": "The title",
        "error_code": code,
        "message": f"The invite is for {name} <{stored}>, and not for {asked}",
    }
    return vary(
        case,
        "hides-the-text-of-the-reply",
        client={**case["client"], "log": True},
        reply={"status": 400, "body": body},
        fail={
            "kind": "api",
            "status": 400,
            "code": code,
            "request_id": body["id"],
            "says": ["approve_user_invite"],
        },
        hides=[asked, stored, name],
    )


def _keys(maker: Calls) -> list[Json]:
    """The API key is hidden wherever it comes from."""
    get, create = maker.case("users.get", REQUIRED), maker.case("users.create", REQUIRED)
    shown = {"client": {"scope": SCOPE, "log": True}, "hides": [{"$secret": "api_key"}]}
    key = SECRETS["api_key"]
    refused = {"kind": "unauthorized", "status": 401, "says": ["get_user"]}
    reply = {"status": 401, "body": {"message": f"Bearer {key} is not valid", "title": key}}
    broken = {"status": 200, "body": {**get["ok"], "key": [key]}}
    unread = {"kind": "unexpected_response", "status": 200, "says": ["get_user"]}
    lost = {"kind": "connection", "says": ["create_user"]}
    return [
        vary(get, "hides-the-key-in-an-error", reply=reply, fail=refused, **shown),
        vary(get, "hides-the-key-in-a-broken-reply", reply=broken, fail=unread, **shown),
        vary(create, "hides-the-key-after-a-lost-connection", reply="drop", fail=lost, **shown),
    ]


def settings(maker: Calls) -> list[Json]:
    """Returns the cases of the file settings.json."""
    return [*_scope(maker), *_other_scope(maker), *_refused(maker)]


def _scope(maker: Calls) -> list[Json]:
    """Without a scope in the settings, the first call asks the API for the one of its key."""
    get, project = maker.case("users.get", REQUIRED), maker.case("environments.list", REQUIRED)
    known = {"organization_id": "o", "project_id": "p", "environment_id": "e"}
    no_project = {"organization_id": "o", "project_id": None}
    first = {"client": {}, "request": [_LOOKUP, get["request"]]}
    unknown = {"kind": "unexpected_response", "status": 200, "says": ["get_api_key_scope"]}

    def lookup(body: Json) -> Json:
        return {"status": 200, "body": body}

    found = [
        vary(get, "looks-up-the-scope", **first, reply=[lookup(known), get["reply"]]),
        vary(
            get,
            "looks-up-the-scope-once",
            client={},
            repeat=3,
            request=[_LOOKUP, *[get["request"]] * 3],
            reply=[lookup(known), *[get["reply"]] * 3],
        ),
        vary(
            get,
            "scope-with-later-fields",
            **first,
            reply=[lookup({**known, "added": [1]}), get["reply"]],
        ),
        vary(
            get,
            "scope-of-a-project",
            client={},
            request=[_LOOKUP],
            reply=[lookup({**known, "environment_id": None})],
            fail={"kind": "invalid_argument"},
        ),
        vary(
            get,
            "scope-of-an-organization",
            client={},
            request=[_LOOKUP],
            reply=[lookup(no_project)],
            fail={"kind": "invalid_argument"},
        ),
        vary(
            get,
            "refused-lookup-is-not-kept",
            client={},
            repeat=2,
            request=[_LOOKUP, _LOOKUP, get["request"]],
            reply=[{"status": 401, "body": {}}, lookup(known), get["reply"]],
        ),
        vary(
            get,
            "refused-lookup",
            client={},
            request=[_LOOKUP],
            reply=[{"status": 401, "body": {}}],
            fail={"kind": "unauthorized", "status": 401, "says": ["get_api_key_scope"]},
        ),
    ]
    for name, body in {"empty-object": {}, "number": {**known, "project_id": 1}}.items():
        case = {"client": {}, "request": [_LOOKUP], "reply": [lookup(body)], "fail": unknown}
        found.append(vary(get, f"scope-reply-{name}", **case))
    return [*found, vary(project, "needs-no-scope", client={})]


def _other_scope(maker: Calls) -> list[Json]:
    get, create = maker.case("users.get", REQUIRED), maker.container_case("users.create", REQUIRED)
    other = {"project": "other project", "environment": "staging"}
    request = maker.request("users.get", get["args"], other)
    known = {"request": [], "reply": []}
    scope = maker.case("permit.getScope", REQUIRED)
    project = {"project": "p"}
    return [
        vary(get, "another-scope", derive={"scope": other}, request=request),
        vary(
            get,
            "another-scope-without-a-lookup",
            client={},
            derive={"scope": other},
            request=request,
        ),
        vary(get, "needs-the-environment", client={"scope": project}, **REFUSED),
        vary(scope, "of-the-settings", client={"scope": SCOPE}, **known, ok=SCOPE),
        vary(scope, "of-another-scope", derive={"scope": other}, **known, ok=other),
        vary(get, "longer-timeout", derive={"timeout_ms": 60_000}),
        vary(create, "pdp-needs-no-scope"),
    ]


def _refused(maker: Calls) -> list[Json]:
    """Settings that cannot work fail when the client is made, and not at the first call."""
    get = maker.case("users.get", REQUIRED)
    nothing = {"request": [], "reply": [], "fail": {"kind": "invalid_config"}}
    found = []
    for option in ("api_url", "pdp_url"):
        for name, url in _URLS.items():
            client = {"scope": SCOPE, option: url}
            hides = {"hides": ["hidden"]} if "hidden" in url else {}
            what = f"refuses-{option.replace('_', '-')}-{name}"
            found.append(vary(get, what, client=client, **nothing, **hides))
    table: dict[str, Any] = {
        "empty-api-key": {"api_key": ""},
        "blank-api-key": {"api_key": " "},
        "api-key-with-a-space": {"api_key": "hidden key"},
        "api-key-with-a-newline": {"api_key": "hidden\nkey"},
        "timeout-zero": {"timeout_ms": 0},
        "timeout-below-zero": {"timeout_ms": -1},
        "api-timeout-zero": {"api_timeout_ms": 0},
        "pdp-timeout-zero": {"pdp_timeout_ms": 0},
        "backoff-below-zero": {"retry": {"attempts": 2, "backoff_ms": -1}},
        "no-attempts": {"retry": {"attempts": 0, "backoff_ms": 1}},
        "blank-default-tenant": {"default_tenant": " "},
        "project-with-a-slash": {"scope": {**SCOPE, "project": "a/b"}},
        "environment-of-dots": {"scope": {**SCOPE, "environment": ".."}},
        "wait-without-the-pdp": {"wait_for_sync": {"ms": 1000}},
        "wait-below-zero": {**FACTS, "wait_for_sync": {"ms": -1}},
    }
    for name, option in table.items():
        client = {"scope": SCOPE, **option}
        hides = {"hides": ["hidden"]} if "hidden" in str(option) else {}
        case = maker.container_case("users.get", REQUIRED) if "facts_via_pdp" in option else get
        found.append(vary(case, f"refuses-{name}", client=client, **nothing, **hides))
    for name, wait in {"zero": 0, "below-zero": -1}.items():
        found.append(
            vary(
                get, f"refuses-timeout-{name}-for-one-call", derive={"timeout_ms": wait}, **REFUSED
            )
        )
    return found
