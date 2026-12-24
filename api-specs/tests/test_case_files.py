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
            *validate.KINDS,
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
        self.assertIn("page is missing", str(self._request(name, target=path)))
        self.assertIn("no parameter x", str(self._request(name, target=f"{path}?page=1&x=1")))
        twice = self._request(name, target=f"{path}?page=1&page=1")
        self.assertIn("more than once", str(twice))
        args = {"query": {"search": "ann"}}
        self.assertIn("parameter search is None", str(self._changed(name, args=args)))
        self.assertIn("no filter x", str(self._changed(name, args={"query": {"x": 1}})))

    def test_finds_a_wrong_body(self) -> None:
        name = "tenants.create/required"
        body = self.cases[name]["request"]["body"]
        self.assertIn("no field 'x'", str(self._request(name, body={**body, "x": 1})))
        self.assertIn("name is missing", str(self._request(name, body={"key": body["key"]})))
        self.assertIn("is no string", str(self._request(name, body={**body, "name": 1})))
        other = self._request(name, body={**body, "name": "Other"})
        self.assertEqual(other, ["request 1: the body is not what the caller gives."])
        get = self._request("users.get/required", body={})
        self.assertEqual(get, ["request 1: the operation has no body."])

    def test_finds_wrong_headers(self) -> None:
        name = "users.create/pdp-waits"
        self.assertIn("X-Wait-Timeout does not fit", str(self._request(name, headers={})))
        headers = {"X-Wait-Timeout": "1"}
        self.assertIn("no header", str(self._request("users.get/required", headers=headers)))

    def test_finds_a_wrong_reply(self) -> None:
        name = "users.get/required"
        user = self.cases[name]["reply"]["body"]
        without = {key: value for key, value in user.items() if key != "id"}
        reply = {"status": 200, "body": without}
        self.assertIn("id is missing", str(self._changed(name, reply=reply)))
        status = self._changed(name, reply={"status": 201, "body": user})
        self.assertIn("the status is one of [200]", str(status))
        self.assertIn("another form", str(self._changed(name, reply={"stall": 1})))

    def test_finds_a_wrong_result(self) -> None:
        name = "users.get/required"
        ok = {**self.cases[name]["ok"], "key": "bob"}
        self.assertEqual(self._changed(name, ok=ok), ["ok is not what the reply says."])
        page = self._changed("users.list/required", ok={"items": []})
        self.assertEqual(page, ["ok is another page."])
        self.assertIn("no result", str(self._changed("users.delete/all", ok={})))

    def test_finds_a_wrong_failure(self) -> None:
        name = "users.get/error"
        self.assertIn("no failure", str(self._changed(name, fail={"kind": "strange"})))
        conflict = self._changed(name, fail={"kind": "conflict", "status": 404})
        self.assertEqual(conflict, ["404 means not_found."])
        other = self._changed(name, fail={"kind": "conflict", "status": 409})
        self.assertIn("the last reply has the status 404", str(other))
        refused = self._changed(name, fail={"kind": "invalid_argument"})
        self.assertEqual(refused, ["it sends something."])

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
