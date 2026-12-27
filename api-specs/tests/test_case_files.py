"""Tests of the files of conformance/, of what checks them, and of what counts them."""

import copy
import os
import subprocess
import sys
import unittest
from pathlib import Path
from typing import Any, ClassVar

from permit_cases import catalogue, compare, coverage, files, stub, validate
from permit_specs import jsontext
from permit_specs.jsontext import Json

_HOME = Path(__file__).resolve().parent.parent
_REFUSED = {"kind": "invalid_argument"}
_FILTERS_WITH_A_LIST = {
    "auditLogs.list resources",
    "auditLogs.list users",
    "resourceInstances.list search",
    "resourceInstances.listDetailed search",
    "roleAssignments.list role",
    "roleAssignments.list tenant",
    "roleAssignments.list user",
    "roleAssignments.listDetailed role",
    "roleAssignments.listDetailed tenant",
    "roleAssignments.listDetailed user",
}


# An empty role lists the users without a role.
_MAY_BE_BLANK = {"tenants.listTenantUsers role", "users.list role"}


def _filters(case: Json) -> Json:
    return case["args"].get("query", {})


class CasesTest(unittest.TestCase):
    ir: ClassVar[Json]
    contents: ClassVar[dict[str, Json]]

    @classmethod
    def setUpClass(cls) -> None:
        cls.ir = jsontext.read(_HOME / "ir.json")
        cls.contents = files.read(_HOME / "conformance")
        cls.validator = validate.Validator(cls.ir)
        cls.cases = {c["id"]: c for content in cls.contents.values() for c in content["cases"]}

    def _changed(self, name: str, **changes: Any) -> list[str]:
        """Returns the problems of a case after some fields of it are other ones."""
        return self.validator.case({**copy.deepcopy(self.cases[name]), **changes})

    def _request(self, name: str, **changes: Any) -> list[str]:
        request = {**copy.deepcopy(self.cases[name]["request"]), **changes}
        return self._changed(name, request=request)

    def test_files_are_current(self) -> None:
        for name, text in catalogue.build(self.ir).items():
            with self.subTest(name):
                self.assertEqual((_HOME / "conformance" / name).read_text(encoding="utf-8"), text)

    def test_the_texts_do_not_depend_on_the_hash_seed(self) -> None:
        code = (
            "import hashlib; from pathlib import Path; from permit_cases import catalogue;"
            "from permit_specs import jsontext;"
            "texts = catalogue.build(jsontext.read(Path('ir.json')));"
            "print(hashlib.sha256(repr(list(texts.items())).encode()).hexdigest())"
        )
        found = {
            subprocess.run(  # noqa: S603 - it runs the tool of this folder
                [sys.executable, "-c", code],
                cwd=_HOME,
                env={**os.environ, "PYTHONHASHSEED": seed},
                capture_output=True,
                check=True,
            ).stdout
            for seed in ("1", "2")
        }
        self.assertEqual(len(found), 1)

    def test_every_case_fits_the_ir(self) -> None:
        self.assertEqual(self.validator.problems(self.contents), [])

    def test_every_service_and_subject_has_a_file(self) -> None:
        subjects = {
            "checks", "encoding", "errors", "facts", "nulls", "paging", "refusals", "replies",
            "retries", "secrets", "settings",
        }  # fmt: skip
        services = {service["name"] for service in self.ir["services"]}
        self.assertEqual({f"{name}.json" for name in services | subjects}, set(self.contents))

    def test_the_readme_describes_every_part_of_a_case(self) -> None:
        text = (_HOME / "conformance" / "README.md").read_text(encoding="utf-8")
        services = {f"{service['name']}.json" for service in self.ir["services"]}
        names = {
            *files.FILE_KEYS,
            *files.CASE_KEYS,
            *files.REASONS,
            *validate.CLIENT_KEYS,
            *validate.FAIL_KEYS,
            *(case["fail"]["kind"] for case in self.cases.values() if "fail" in case),
            *compare.ONLY_IF_NAMED,
            *(set(self.contents) - services),
        }
        self.assertEqual([name for name in sorted(names) if f"`{name}`" not in text], [])
        self.assertEqual([why for why in files.REASONS.values() if why not in text], [])
        self.assertIn(stub.CUT.decode(), text)

    def test_no_setting_leads_to_a_real_server(self) -> None:
        urls = {
            case["client"][name]
            for case in self.cases.values()
            for name in ("api_url", "pdp_url")
            if name in case.get("client", {})
        }
        self.assertGreater(len(urls), 5)
        for url in urls:
            with self.subTest(url):
                self.assertRegex(url, r"^$|^http://$|localhost|127\.0\.0\.1|example\.invalid")

    def test_covers_every_operation(self) -> None:
        found = coverage.measure(self.ir, self.contents)
        self.assertEqual(found.problems(), [])
        self.assertEqual(found.lines()[0], "216 of 216 operations have all their cases.")

    def test_finds_a_wrong_route(self) -> None:
        name = "users.get/required"
        self.assertIn("path", str(self._request(name, target="/v2/facts/p/e/tenants/ann")))
        self.assertIn("should be GET", str(self._request(name, method="POST")))
        self.assertIn("should be GET", str(self._request(name, server="pdp")))
        self.assertIn("the key user_id", str(self._request(name, target="/v2/facts/p/e/users/bob")))
        self.assertIn("the key env_id", str(self._request(name, target="/v2/facts/p/x/users/ann")))

    def test_finds_wrong_parameters(self) -> None:
        name, path = "users.list/required", "/v2/facts/p/e/users"
        for query, problem in {
            "": "the parameter page is [], and not ['1'].",
            "?page=2": "the parameter page is ['2'], and not ['1'].",
            "?page=1&page=1": "the parameter page is ['1', '1'], and not ['1'].",
            "?page=1&role=a": "the parameter role is ['a'], and not [].",
            "?page=1&x=1": "the operation has no parameter x.",
        }.items():
            with self.subTest(query):
                found = self._request(name, target=path + query)
                self.assertIn(f"request 1: {problem}", found)
        args = {"query": {"search": "ann"}}
        self.assertIn("parameter search is []", str(self._changed(name, args=args)))
        self.assertIn("no filter x", str(self._changed(name, args={"query": {"x": 1}})))

    def test_every_filter_with_a_list_refuses_an_empty_one(self) -> None:
        filters = {
            f"{op['service']}.{op['method']} {row['name']}"
            for op in self.ir["operations"]
            for row in op["query"]
            if row["repeated"]
        }
        self.assertEqual(filters, _FILTERS_WITH_A_LIST)
        cases = [case for case in self.cases.values() if [] in _filters(case).values()]
        refused = {f"{case['do']} {name}" for case in cases for name in _filters(case)}
        self.assertEqual(refused, filters)
        for case in cases:
            with self.subTest(case["id"]):
                self.assertEqual((case["request"], case["fail"]), ([], _REFUSED))
                self.assertNotIn("may_skip", case)

    def test_every_filter_with_a_text_refuses_a_blank_one(self) -> None:
        rows = {
            f"{op['service']}.{op['method']} {row['name']}": row
            for op in self.ir["operations"]
            for row in op["query"]
            if row["source"] == "filter" and row["type"]["kind"] in ("string", "enum")
            if row["name"] != "attr_*"
        }
        allowed = {name for name, row in rows.items() if "blank" not in row["refuses"]}
        self.assertEqual(allowed, _MAY_BE_BLANK)
        for name in rows.keys() - allowed:
            method, _, option = name.partition(" ")
            for what in ("empty", "spaces"):
                with self.subTest(name, what=what):
                    case = self.cases[f"{method}/refuses-{what}-{option}"]
                    self.assertEqual((case["request"], case["fail"]), ([], _REFUSED))

    def test_finds_a_blank_text_that_is_sent(self) -> None:
        for name, path, value, where in (
            ("users.list/all-pages", ("query", "search"), "", "the filter search"),
            ("auditLogs.list/required", ("query", "users"), ["ann", " "], "the filter users"),
            ("roleAssignments.assign/all", ("body", "tenant"), " ", "args.body.tenant"),
            ("users.unassignRole/all", ("body", "tenant"), "", "args.body.tenant"),
        ):
            with self.subTest(name, path=path):
                part, option = path
                args = copy.deepcopy(self.cases[name]["args"])
                args.setdefault(part, {})[option] = value
                problem = f"{where} is blank, so the call is refused."
                self.assertEqual(self._changed(name, args=args), [problem])

    def test_finds_a_key_that_leads_to_another_method(self) -> None:
        for name, key, path, other in (
            (
                "apiKeys.get/required",
                {"api_key_id": "scope"},
                "/v2/api-key/scope",
                "permit.getScope",
            ),
            (
                "resourceInstances.get/required",
                {"instance_id": "detailed"},
                "/v2/facts/p/e/resource_instances/detailed",
                "resourceInstances.listDetailed",
            ),
        ):
            with self.subTest(name):
                request = {**self.cases[name]["request"], "target": path}
                found = self._changed(name, args={"path": key}, request=request)
                problem = f"the path {path} is the one of {other}, so the call is refused."
                self.assertEqual(found, [f"request 1: {problem}"])

    def test_finds_a_resource_of_a_user_set_that_is_sent(self) -> None:
        name = "conditionSets.create/all"
        case = self.cases[name]
        without = {key: value for key, value in case["args"]["body"].items() if key != "type"}
        for body in (without, {**without, "type": "userset"}):
            with self.subTest(type=body.get("type")):
                request = {**case["request"], "body": body}
                found = self._changed(name, args={"body": body}, request=request)
                problem = "the user set has a resource_id, so the call is refused."
                self.assertEqual(found, [problem])

    def test_finds_a_secret_without_a_credential_that_is_sent(self) -> None:
        problem = "the secret has no credential, so the call is refused."
        for name in ("proxyConfigs.create/takes-a-user-alone", "proxyConfigs.update/all"):
            case = self.cases[name]
            for mechanism, secret in (
                ("Bearer", ""),
                ("Bearer", " \t"),
                ("Basic", " : "),
                ("Headers", {}),
                ("Headers", {"X-Region": "eu", "X-Key": " "}),
            ):
                with self.subTest(name, secret=secret):
                    changes = {"auth_mechanism": mechanism, "secret": secret}
                    args = {**case["args"], "body": {**case["args"]["body"], **changes}}
                    body = {**case["request"]["body"], **changes}
                    request = {**case["request"], "body": body}
                    self.assertEqual(self._changed(name, args=args, request=request), [problem])

    def test_a_refused_approval_hides_each_value_of_a_user(self) -> None:
        case = self.cases["userInvites.approve/hides-the-text-of-the-reply"]
        asked, *stored = case["hides"]
        self.assertEqual(asked, case["args"]["body"]["email"])
        for text in case["hides"]:
            self.assertIn(text, case["reply"]["body"]["message"])
        for text in stored:
            self.assertNotIn(text, str(case["args"]))

    def test_every_service_with_filters_refuses_null(self) -> None:
        services = {
            op["service"]
            for op in self.ir["operations"]
            if any(row["source"] == "filter" for row in op["query"])
        }
        cases = [case for case in self.cases.values() if None in _filters(case).values()]
        self.assertEqual({case["do"].partition(".")[0] for case in cases}, services)
        for case in [*cases, self.cases["permit.getUserPermissions/null-tenants"]]:
            with self.subTest(case["id"]):
                self.assertEqual((case["request"], case["fail"]), ([], _REFUSED))
                self.assertEqual(case["may_skip"], ["typed"])

    def test_finds_an_empty_filter_that_is_left_out(self) -> None:
        for name, option, value in (
            ("roleAssignments.list/required", "role", []),
            ("roleAssignments.list/required", "role", None),
            ("auditLogs.list/required", "users", []),
            ("users.list/required", "search", None),
            ("tenants.list/required", "attr_tier", None),
            ("users.list/all-pages", "role", None),
            ("users.getAssignedRoles/one-tenant", "tenant", None),
        ):
            with self.subTest(name, option=option, value=value):
                args = {"query": {**_filters(self.cases[name]), option: value}}
                problem = f"the filter {option} is null or empty, so the call is refused."
                self.assertEqual(self._changed(name, args=args), [problem])

    def test_finds_an_empty_filter_of_the_permissions_that_is_sent(self) -> None:
        name = "permit.getUserPermissions/required"
        case = self.cases[name]
        for option in ("tenants", "resources", "resource_types"):
            for value in ([], None):
                with self.subTest(option, value=value):
                    args = {"body": {**case["args"]["body"], option: value}}
                    body = {**case["request"]["body"], option: value}
                    problem = f"the filter {option} is null or empty, so the call is refused."
                    request = {**case["request"], "body": body}
                    self.assertEqual(self._changed(name, args=args, request=request), [problem])

    def test_finds_another_end_of_a_call_with_an_empty_filter(self) -> None:
        name = "roleAssignments.list/refuses-empty-list-in-role"
        problem = ["the filter role is null or empty, so the call is refused."]
        self.assertEqual(self._changed(name), [])
        self.assertEqual(self._changed(name, fail={"kind": "invalid_config"}), problem)
        nothing = {key: value for key, value in self.cases[name].items() if key != "fail"}
        self.assertEqual(self.validator.case({**nothing, "ok": []}), problem)

    def test_finds_another_way_to_write_a_target(self) -> None:
        name, path = "users.get/key-space", "/v2/facts/p/e/users"
        self.assertIn("a+b", str(self._request(name, target=f"{path}/a+b")))
        accent = self._request("users.get/key-accent", target=f"{path}/%c3%a9t%c3%a9")
        self.assertEqual(accent, ["request 1: '%c3%a9t%c3%a9' is not written as the README says."])

    def test_finds_a_wrong_page_of_an_iterator(self) -> None:
        name = "users.list/all-pages"
        requests = self.cases[name]["request"]
        again = [requests[0], requests[0], *requests[2:]]
        self.assertIn("the parameter page is ['1']", str(self._changed(name, request=again)))
        smaller = [{**r, "target": r["target"].replace("=100", "=99")} for r in requests]
        self.assertIn("the parameter per_page", str(self._changed(name, request=smaller)))
        replies = self.cases[name]["reply"]
        ended = self._changed(name, request=requests[:-1], reply=replies[:-1])
        self.assertEqual(ended, ["it needs another request, for the next page."])

    def test_finds_a_wrong_resend(self) -> None:
        name = "users.create/after-429"
        case = self.cases[name]
        unclear = [{"status": 503, "body": {}}, case["reply"][1]]
        never = self._changed(name, reply=unclear)
        self.assertIn("nobody sends the last 1 requests.", never)
        once = self._changed(name, request=case["request"][:1], reply=case["reply"][:1])
        self.assertEqual(once, ["the client sends the last request again."])
        other = [case["request"][0], {**case["request"][1], "body": {"key": "x"}}]
        self.assertIn("same request again", str(self._changed(name, request=other)))
        fast = [{**case["reply"][0], "headers": {"Retry-After": "61"}}, case["reply"][1]]
        self.assertIn("nobody sends the last 1 requests.", self._changed(name, reply=fast))

    def test_finds_a_missing_lookup_of_the_scope(self) -> None:
        name = "users.get/looks-up-the-scope"
        case = self.cases[name]
        found = self._changed(name, request=case["request"][1:], reply=case["reply"][1:])
        self.assertEqual(found, ["the client asks for the scope of its API key first."])
        given = self._changed(name, client={"scope": {"project": "p", "environment": "e"}})
        self.assertIn("the path /v2/api-key/scope is not the one of the operation.", str(given))

    def test_finds_a_wrong_question_to_the_pdp(self) -> None:
        name = "permit.check/required"
        body = self.cases[name]["request"]["body"]
        for part, value in {
            "user": {"key": "ann"},
            "resource": {**body["resource"], "tenant": "acme"},
            "context": {"region": "eu"},
        }.items():
            with self.subTest(part):
                found = self._request(name, body={**body, part: value})
                self.assertIn("request 1: the body is not what the caller gives.", found)
        decision = self._changed(name, ok=False)
        self.assertEqual(decision, ["ok is not what the reply says."])
        pages = self.cases["authZen.searchActions/two-pages"]["request"]
        again = self._changed("authZen.searchActions/two-pages", request=[pages[0]] * 2)
        self.assertEqual(again, ["request 2: the body is not what the caller gives."])

    def test_finds_a_wrong_body(self) -> None:
        name = "tenants.create/required"
        body = self.cases[name]["request"]["body"]
        self.assertIn("no field 'x'", str(self._request(name, body={**body, "x": 1})))
        self.assertIn("name is missing", str(self._request(name, body={"key": body["key"]})))
        self.assertIn("is no string", str(self._request(name, body={**body, "name": 1})))
        other = self._request(name, body={**body, "name": "Other"})
        self.assertEqual(other, ["request 1: the body is not what the caller gives."])
        get = self._request("users.get/required", body={})
        self.assertEqual(get, ["request 1: the body is missing, or there should be none."])

    def test_finds_wrong_headers(self) -> None:
        name = "users.create/pdp-waits"
        self.assertIn(
            "the headers are {'X-Wait-Timeout': '1.5'", str(self._request(name, headers={}))
        )
        headers = {"X-Wait-Timeout": "1"}
        found = self._request("users.get/required", headers=headers)
        self.assertEqual(found, ["request 1: the headers are {}."])
        tenant = self._request("permit.check/required", headers={"X-Tenant-ID": "acme"})
        self.assertEqual(tenant, ["request 1: the headers are {'X-Tenant-ID': 'default'}."])
        token = self._request("elements.listAccessRequests/required", headers={})
        self.assertIn("'Authorization': 'Bearer elements-token", str(token))

    def test_finds_a_wrong_reply(self) -> None:
        name = "users.get/required"
        user = self.cases[name]["reply"]["body"]
        without = {key: value for key, value in user.items() if key != "id"}
        reply = {"status": 200, "body": without}
        self.assertIn("id is missing", str(self._changed(name, reply=reply)))
        status = self._changed(name, reply={"status": 300, "body": user})
        self.assertEqual(status, ["the call fails: unexpected_response 300."])
        failed = self._changed("users.unassignRole/all", reply={"status": 400, "body": {}})
        self.assertEqual(failed, ["the call fails: api 400."])
        self.assertIn("another form", str(self._changed(name, reply={"stall": 1})))

    def test_finds_a_time_that_is_sent_alone(self) -> None:
        for given, other in (("from", "to"), ("to", "from")):
            with self.subTest(given):
                name = f"auditLogs.list/only-timestamp_{given}"
                target = self.cases[name]["request"]["target"]
                path, _, query = target.partition("?")
                parts = [p for p in query.split("&") if f"timestamp_{other}" not in p]
                found = self._request(name, target=f"{path}?{'&'.join(parts)}")
                self.assertIn(f"the parameter timestamp_{other} is []", str(found))

    def test_finds_a_wrong_timeout(self) -> None:
        for name in (
            "permit.check/timeout-of-the-pdp",
            "permit.check/no-timeout-of-the-api",
            "users.get/pdp-timeout-of-the-api",
            "users.get/pdp-no-timeout-of-the-pdp",
            "users.get/no-timeout-of-the-pdp",
        ):
            with self.subTest(name):
                kind = self.cases[name]["fail"]["kind"]
                other = {"timeout": "connection", "connection": "timeout"}[kind]
                found = self._changed(name, fail={"kind": other})
                self.assertIn(f"the failure is {kind}", str(found))

    def test_finds_a_wrong_result(self) -> None:
        name = "users.get/required"
        ok = {**self.cases[name]["ok"], "key": "bob"}
        self.assertEqual(self._changed(name, ok=ok), ["ok is not what the reply says."])
        page = self._changed("users.list/required", ok={"items": []})
        self.assertEqual(page, ["ok is not what the reply says."])
        nothing = self._changed("users.delete/all", ok={})
        self.assertEqual(nothing, ["ok is not what the reply says."])
        empty = self._changed("permit.bulkCheck/nothing-to-check", ok=[True])
        self.assertEqual(empty, ["it sends nothing, so the result is []."])
        scope = self._changed("permit.getScope/of-the-settings", ok={"project": "other"})
        self.assertIn("so the result is {'project': 'p', 'environment': 'e'}.", str(scope))

    def test_finds_a_wrong_failure(self) -> None:
        name = "users.get/error"
        good = self.cases[name]["fail"]
        for changes, problem in (
            ({"kind": "conflict"}, "the failure is not_found 404."),
            ({"status": 409}, "the failure is not_found 404."),
            ({"kind": "invalid_argument"}, "the failure is not_found 404."),
            ({"code": "OTHER"}, "the code is 'NOT_FOUND'."),
            ({"request_id": "other"}, "the request_id is 'request-1'."),
            ({"says": ["get_user", "other"]}, "nothing says 'other'."),
            ({"strange": 1}, "a failure has no strange."),
        ):
            with self.subTest(changes):
                self.assertEqual(self._changed(name, fail={**good, **changes}), [problem])
        case = {**self.cases["users.get/required"], "fail": good}
        case.pop("ok")
        self.assertEqual(self.validator.case(case), ["the call succeeds."])
        refused = self._changed("users.get/refuses-slash-in-user_id", fail={"kind": "timeout"})
        self.assertIn("so the failure is one of ['invalid_argument'", str(refused))

    def test_finds_a_case_of_another_form(self) -> None:
        name = "users.get/required"
        self.assertIn("unknown field x", str(self._changed(name, x=1)))
        self.assertIn("either ok or fail", str(self._changed(name, fail={"kind": "api"})))
        self.assertIn("ID does not start", str(self._changed(name, id="tenants.get/x")))
        self.assertIn("no setting x", str(self._changed(name, client={"x": 1})))
        self.assertIn("1 requests and 0 replies", str(self._changed(name, reply=[])))
        self.assertIn("no method users.x", str(self._changed(name, do="users.x", id="users.x/a")))
        self.assertIn("the operation is", str(self._changed(name, operation="list_users")))
        self.assertIn("no iterator", str(self._changed(name, take=None)))
        large = {"path": {"user_id": 2**53}}
        self.assertIn("needs the mark", str(self._changed(name, args=large)))

    def test_finds_a_wrong_file(self) -> None:
        content = copy.deepcopy(self.contents["nulls.json"])
        content["reasons"].pop("typed")
        content["cases"].append(content["cases"][0])
        found = self.validator.problems({"nulls.json": content})
        self.assertEqual(len(found), 2)
        self.assertIn("nulls.json: the reasons", found[0])
        self.assertIn("same ID", found[1])

    def test_counts_only_what_a_case_does(self) -> None:
        case = copy.deepcopy(self.cases["users.list/all"])
        content = {**self.contents["users.json"], "cases": [case]}
        found = coverage.measure(self.ir, {"users.json": content})
        self.assertEqual(found.full, {"list_users"})
        self.assertEqual(found.required | found.unusual | found.errors, set())
        case["args"]["query"].pop("search")
        without = coverage.measure(self.ir, {"users.json": content})
        self.assertIn("list_users has no case with all options.", without.problems())


if __name__ == "__main__":
    unittest.main()
