"""Pages: what a list sends and returns, and when the iterator over all pages ends."""

from typing import Any

from permit_cases.calls import ALL, REFUSED, REQUIRED, SCOPE, Calls, vary
from permit_specs.jsontext import Json

_NO_LIST = {
    "empty-object": {},
    "null": None,
    "null-data": {"data": None, "total_count": 1},
    "object-as-data": {"data": {}, "total_count": 1},
    "null-entry": [None],
    "null-entry-in-data": {"data": [None], "total_count": 1},
    "empty-entry": [{}],
    "text": "roles",
}


def cases(maker: Calls) -> list[Json]:
    """Returns the cases of the file paging.json."""
    found = [case for name in maker.operations for case in _operation(maker, name)]
    return [*found, *_ends(maker), *_lists(maker), *_local(maker), *_assigned(maker)]


def _operation(maker: Calls, name: str) -> list[Json]:
    """Reads three pages with each iterator: two with an entry, and an empty one."""
    op = maker.operations[name]
    if not op["paging"] or not op["paging"]["iterator"]:
        return []
    required, full = maker.case(name, REQUIRED), maker.case(name, ALL)
    items = [required["ok"]["items"][0], full["ok"]["items"][0]]
    largest = op["paging"]["max_size"]
    pages = [[items[0]], items, []]
    left_out = ("page", "per_page", "include_total_count")
    given = {name: v for name, v in full["args"]["query"].items() if name not in left_out}
    filtered = {**full["args"], "query": given}
    later = {**required["args"], "query": {"page": 2}}
    found = [
        _read(maker, required, "all-pages", pages, args=required["args"], per_page=largest),
        _read(maker, required, "starts-at-a-page", pages, args=later, per_page=largest),
        _read(
            maker, full, "all-pages-with-filters", [[items[0]], []], args=filtered, per_page=largest
        ),
    ]
    return found if given else found[:-1]


def _read(
    maker: Calls, case: Json, what: str, pages: list[list[Json]], args: Json, per_page: int
) -> Json:
    """Returns a case that reads all pages from the first one, or from the page of `args`."""
    first = args.get("query", {}).get("page", 1)
    requests = [
        _request(maker, case, args, first + number, per_page) for number in range(len(pages))
    ]
    replies = [_reply(maker, case, page) for page in pages]
    items = [item for page in pages for item in page]
    return vary(case, what, take=None, args=args, request=requests, reply=replies, ok=items)


def _request(maker: Calls, case: Json, args: Json, page: int, per_page: int) -> Json:
    query = {**args.get("query", {}), "page": page, "per_page": per_page}
    return maker.request(case["do"], {**args, "query": query})


def _reply(maker: Calls, case: Json, items: list[Json]) -> Json:
    if maker.operations[case["do"]]["reply"]["shapes"] == ["list"]:
        return {"status": 200, "body": items}
    return {"status": 200, "body": {"data": items, "total_count": 2, "page_count": 1}}


def _ends(maker: Calls) -> list[Json]:
    """The rules for the end. The total of a reply does not end it, and nor does a short page."""
    roles = maker.case("roles.list", REQUIRED)
    a, b, c = ({**roles["ok"]["items"][0], "key": key} for key in "abc")

    def read(what: str, pages: list[list[Json]], query: Json | None = None, **changes: Any) -> Json:
        size = min((query or {}).get("per_page", 100), 100)
        args = {"query": query} if query else {}
        return {**_read(maker, roles, what, pages, args, size), **changes}

    failure = read("error-on-the-second-page", [[a], [b]])
    replies = [failure["reply"][0], {"status": 403, "body": {}}]
    refused = {"kind": "forbidden", "status": 403}
    again = read("second-page-again-after-a-failure", [[a], [b], []])
    first, second, last = again["request"]
    clear, unclear = again["reply"], {"status": 503, "body": {}}
    return [
        read("no-pages", [[]]),
        read("reads-past-a-short-page-and-the-total", [[a, b], [c], []]),
        read("largest-page", [[]], {"per_page": 500}),
        read("smaller-pages", [[a], []], {"per_page": 7}),
        read("ends-if-a-page-comes-three-times", [[a, b], [a, b], [a, b]], ok=[a, b]),
        read("goes-on-after-a-repeated-page", [[a], [a], [b], []], ok=[a, b]),
        read("reads-only-the-pages-that-it-needs", [[a, b]], take=2),
        read("stops-in-the-middle-of-a-page", [[a], [b, c]], take=2, ok=[a, b]),
        vary(failure, "error-on-the-second-page", reply=replies, fail=refused),
        vary(
            again,
            "second-page-again-after-a-failure",
            client={"scope": SCOPE, "retry": {"attempts": 2, "backoff_ms": 1}},
            request=[first, second, second, last],
            reply=[clear[0], unclear, *clear[1:]],
        ),
    ]


def _lists(maker: Calls) -> list[Json]:
    roles = maker.case("roles.list", REQUIRED)
    role = roles["ok"]["items"][0]
    counts: Json = {"total_count": 0, "page_count": 0}
    no_items = {"status": 200, "body": {"data": [], **counts}}
    plain, bare = {"status": 200, "body": [role]}, {"status": 200, "body": {"data": [role]}}
    fails = {"kind": "unexpected_response", "status": 200}
    found = [
        vary(roles, "empty-page", reply=no_items, ok={"items": [], **counts}),
        vary(roles, "plain-list", reply=plain, ok={"items": [role]}),
        vary(roles, "page-without-counts", reply=bare, ok={"items": [role]}),
        *(
            vary(roles, f"reply-{name}", reply={"status": 200, "body": body}, fail=fails)
            for name, body in _NO_LIST.items()
        ),
    ]
    for option in ("page", "per_page"):
        for value in (0, -1):
            what = f"refuses-{option.replace('_', '-')}-{value}"
            found.append(vary(roles, what, args={"query": {option: value}}, **REFUSED))
            found.append(
                {
                    **vary(
                        roles, f"{what}-for-all-pages", args={"query": {option: value}}, **REFUSED
                    ),
                    "take": None,
                }
            )
    return found


def _local(maker: Calls) -> list[Json]:
    """The PDP container replies with a plain list, and each entry has to be complete."""
    case = maker.case("permit.getLocalRoleAssignments", REQUIRED)
    good = {"user": "ann", "role": "viewer", "tenant": "acme"}
    bodies: dict[str, Any] = {
        "empty-object": {},
        "null": None,
        "null-entry": [None],
        "empty-entry": [{}],
    }
    for field in good:
        bodies[f"without-{field}"] = [{k: v for k, v in good.items() if k != field}]
        bodies[f"null-{field}"] = [{**good, field: None}]
    fails = {"kind": "unexpected_response", "status": 200}
    cloud = {"kind": "not_found", "status": 404, "says": ["container"]}
    return [
        *(
            vary(case, f"reply-{name}", reply={"status": 200, "body": body}, fail=fails)
            for name, body in bodies.items()
        ),
        vary(case, "only-the-container-has-it", reply={"status": 404, "text": ""}, fail=cloud),
    ]


def _assigned(maker: Calls) -> list[Json]:
    """users.getAssignedRoles reads the pages of roleAssignments.list with a filter."""
    listed = maker.case("roleAssignments.list", REQUIRED)
    item = listed["ok"]["items"][0]
    case = {**listed, "do": "users.getAssignedRoles"}
    found = []
    for name, query in {
        "all-tenants": {"user": "a|b"},
        "one-tenant": {"user": "a|b", "tenant": "acme"},
    }.items():
        filters = {"query": {name: [value] for name, value in query.items()}}
        requests = [_request(maker, listed, filters, page, 1000) for page in (1, 2)]
        replies = [_reply(maker, listed, page) for page in ([item], [])]
        changes = {"take": None, "args": {"query": query}, "request": requests, "reply": replies}
        found.append(vary(case, name, **changes, ok=[item]))
        through = {"client": {"scope": SCOPE, "facts_via_pdp": True}}
        found.append(vary(found[-1], f"{name}-not-through-the-pdp", **through))
    for name, query in {
        "blank-user": {"user": " "},
        "blank-tenant": {"user": "ann", "tenant": ""},
    }.items():
        found.append(
            {**vary(case, f"refuses-{name}", args={"query": query}, **REFUSED), "take": None}
        )
    for name, query in {
        "null-user": {"user": None},
        "null-tenant": {"user": "ann", "tenant": None},
    }.items():
        null = {"args": {"query": query}, "take": None, "may_skip": ["typed"]}
        found.append(vary(case, f"refuses-{name}", **null, **REFUSED))
    return found
