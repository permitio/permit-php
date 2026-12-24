"""Compares what an SDK sent and returned with what a case expects.

README.md of conformance/ has the same rules in words, for a runner in another language.
"""

from dataclasses import dataclass
from itertools import zip_longest

from permit_cases import files, marks, targets
from permit_specs.jsontext import Json

ONLY_IF_NAMED = ("X-Tenant-ID", "X-Wait-Timeout", "X-Timeout-Policy")
_NOT_EMPTY = ("User-Agent", "X-Permit-SDK-Version")


@dataclass(frozen=True)
class Request:
    """A request as the stub server got it."""

    server: str
    method: str
    target: str
    headers: list[tuple[str, str]]
    body: bytes

    def header(self, name: str) -> str | None:
        """Returns the value of a header, with a comma between several, or None."""
        found = [value for key, value in self.headers if key.lower() == name.lower()]
        return ", ".join(found) if found else None


def request_problems(content: Json, case: Json, requests: list[Request]) -> list[str]:
    """Returns every difference between the requests of a case and those that arrived."""
    expected = files.one_or_many(case["request"])
    problems = []
    if len(expected) != len(requests):
        problems.append(f"{len(requests)} requests arrived, and not {len(expected)}.")
    pairs = zip_longest(expected, requests)
    for number, (wanted, found) in enumerate(pairs, start=1):
        if wanted and found:
            problems += [
                f"Request {number}: {problem}" for problem in _differences(content, wanted, found)
            ]
        elif found:
            problems.append(f"Request {number}: nobody expected {found.method} {found.target}.")
    return problems


def result_problems(content: Json, case: Json, result: Json) -> list[str]:
    """Returns every difference between the result of a case and the one of the SDK.

    `result` has `ok`, `fail` or `unsupported`, and optionally `texts`: all that the SDK showed.
    """
    if "unsupported" in result:
        return _reason_problems(case, result["unsupported"])
    if ("ok" in result) == ("fail" in result):
        return [f"The result needs ok, fail or unsupported, and is {result}."]
    problems = _hidden_problems(content, case, result.get("texts", []))
    secrets = content["secrets"]
    if "ok" in case:
        if "ok" not in result:
            return [*problems, f"The call failed: {result['fail']}."]
        expected, found = (marks.resolve(side["ok"], secrets) for side in (case, result))
        if not marks.same_result(expected, found, content["defaults"]):
            problems.append(f"The result is {found}, and not {expected}.")
        return problems
    if "fail" not in result:
        return [*problems, f"The call returned {result['ok']}, and did not fail."]
    return problems + _failure_problems(case["fail"], marks.resolve(result["fail"], secrets))


def _differences(content: Json, wanted: Json, found: Request) -> list[str]:
    problems = [
        f"the {name} is {getattr(found, name)}, and not {wanted[name]}."
        for name in ("server", "method")
        if getattr(found, name) != wanted[name]
    ]
    if targets.split(found.target) != targets.split(wanted["target"]):
        problems.append(f"the target is {found.target}, and not {wanted['target']}.")
    problems += _body_problems(content, wanted, found)
    return problems + _header_problems(content, wanted, found)


def _body_problems(content: Json, wanted: Json, found: Request) -> list[str]:
    if "body" not in wanted:
        return ["it has a body, and should have none."] if found.body else []
    if not found.body:
        return ["it has no body."]
    try:
        sent = marks.parse(found.body)
    except ValueError as error:
        return [f"the body is no JSON: {error}."]
    expected = marks.resolve(wanted["body"], content["secrets"])
    if marks.same(expected, sent):
        return []
    return [f"the body is {found.body.decode()}, and not {marks.wire(expected)}."]


def _header_problems(content: Json, wanted: Json, found: Request) -> list[str]:
    expected = {
        "authorization": f"Bearer {content['secrets']['api_key']}",
        "accept": "application/json",
        "content-type": "application/json" if "body" in wanted else None,
        **{name.lower(): None for name in ONLY_IF_NAMED},
        **{name.lower(): value for name, value in wanted.get("headers", {}).items()},
    }
    problems = [
        f"the header {name} is {found.header(name)!r}, and not {value!r}."
        for name, value in expected.items()
        if found.header(name) != value
    ]
    empty = [name for name in _NOT_EMPTY if not found.header(name)]
    return problems + [f"it has no header {name}." for name in empty]


def _reason_problems(case: Json, reason: str) -> list[str]:
    if reason in case.get("may_skip", []):
        return []
    return [f"The case does not list {reason!r} as a reason to skip it."]


def _hidden_problems(content: Json, case: Json, texts: list[str]) -> list[str]:
    hidden = marks.resolve(case.get("hides", []), content["secrets"])
    return [f"The SDK shows {text!r}." for text in hidden if any(text in shown for shown in texts)]


def _failure_problems(wanted: Json, found: Json) -> list[str]:
    message = found.get("message") or ""
    problems = [
        f"The message of the failure does not say {text!r}: {message}"
        for text in wanted.get("says", [])
        if text not in message
    ]
    for name, value in wanted.items():
        if name == "says":
            continue
        allowed = files.one_or_many(value) if name == "kind" else [marks.resolve(value)]
        if not any(marks.same(one, found.get(name)) for one in allowed):
            problems.append(f"The {name} of the failure is {found.get(name)!r}, and not {value!r}.")
    return problems
