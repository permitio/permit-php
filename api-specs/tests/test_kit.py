"""Tests of the files of this folder: the pinned specs, the decisions and ir.json."""

import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from typing import Any

from permit_specs import ir, jsontext, kitdata
from permit_specs.jsontext import Json

_HOME = Path(__file__).resolve().parent.parent


class KitTest(unittest.TestCase):
    described: Json

    @classmethod
    def setUpClass(cls) -> None:
        data, problems = kitdata.load(_HOME / "specs")
        cls.described, more = ir.build(data)
        if problems or more:
            raise AssertionError([*problems, *more])

    def _operation(self, name: str) -> Json:
        service, method = name.split(".")
        return next(
            found
            for found in self.described["operations"]
            if (found["service"], found["method"]) == (service, method)
        )

    def test_covers_216_operations(self) -> None:
        counts = self.described["counts"]
        self.assertEqual((counts["covered_api"], counts["covered_pdp"]), (190, 26))
        self.assertEqual((counts["covered"], counts["excluded"]), (216, 96))
        rows = self.described["operations"] + self.described["container_routes"]
        self.assertEqual(len({row["route"] for row in rows}), 216)

    def test_ir_is_current(self) -> None:
        text = (_HOME / "ir.json").read_text(encoding="utf-8")
        self.assertEqual(text, jsontext.write(self.described))

    def test_every_named_type_is_a_model(self) -> None:
        models = {model["name"]: model["kind"] for model in self.described["models"]}
        for value in _types(self.described):
            if value.get("kind") in ("model", "enum") and "schema" not in value:
                self.assertIn(value["name"], models)
                self.assertEqual(value["kind"] == "enum", models[value["name"]] == "enum")

    def test_every_model_is_reached(self) -> None:
        named = {value["name"] for value in _types(self.described) if "schema" not in value}
        self.assertEqual({model["name"] for model in self.described["models"]} - named, set())

    def test_every_list_can_be_read_page_by_page(self) -> None:
        for operation in self.described["operations"]:
            with self.subTest(operation["name"]):
                paged = operation["reply"]["form"] == "page"
                self.assertEqual(paged, operation["paging"] is not None)

    def test_only_reads_and_repeatable_calls_are_sent_again(self) -> None:
        rules = {
            "users.get": "if_failed",
            "users.create": "if_refused",
            "users.sync": "if_failed_or_conflict",
            "apiKeys.rotateSecret": "never",
            "permit.check": "if_failed",
        }
        for name, rule in rules.items():
            self.assertEqual(self._operation(name)["resend"]["rule"], rule)

    def test_decisions_come_from_one_field(self) -> None:
        for name in ("permit.check", "permit.checkUrl", "permit.bulkCheck"):
            self.assertEqual(self._operation(name)["reply"]["field"], "allow")
        decision = next(m for m in self.described["models"] if m["name"] == "AuthZenDecision")
        field = next(f for f in decision["fields"] if f["name"] == "decision")
        self.assertTrue(field["required"])

    def test_runs_from_any_folder(self) -> None:
        with tempfile.TemporaryDirectory() as folder:
            done = subprocess.run(
                [sys.executable, "-B", str(_HOME / "kit.py"), "check"],
                cwd=folder,
                capture_output=True,
                text=True,
                check=False,
            )
        self.assertEqual((done.returncode, done.stderr), (0, ""))
        self.assertIn("216 operations covered (190 of the api + 26 of the pdp)", done.stdout)


def _types(value: Any) -> list[Json]:
    """Returns every part of the IR that has a kind and a name."""
    if isinstance(value, list):
        return [found for item in value for found in _types(item)]
    if not isinstance(value, dict):
        return []
    found = [part for item in value.values() for part in _types(item)]
    return [*found, value] if {"kind", "name"} <= value.keys() and value["name"] else found


if __name__ == "__main__":
    unittest.main()
