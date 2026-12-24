"""Tests of the JSON text, the normal form, the pinned specs and the corrections."""

import tempfile
import unittest
from pathlib import Path

from permit_specs import corrections, jsontext, pinned
from permit_specs.normalize import normalize


class JsonTextTest(unittest.TestCase):
    def test_refuses_a_name_that_an_object_has_twice(self) -> None:
        with self.assertRaisesRegex(ValueError, "the name a twice"):
            jsontext.parse('{"b": {"a": 1, "a": 2}}')

    def test_names_the_file_that_is_no_json(self) -> None:
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder, "calls.json")
            path.write_text("{", encoding="utf-8")
            with self.assertRaisesRegex(ValueError, r"calls\.json is no valid JSON"):
                jsontext.read(path)
            path.write_text("[]", encoding="utf-8")
            with self.assertRaisesRegex(ValueError, "must hold a JSON object"):
                jsontext.read(path)

    def test_keeps_the_text_of_numbers_and_other_letters(self) -> None:
        text = '{\n  "a": 1.0,\n  "b": 9007199254740993,\n  "c": "ü<\\u2028",\n  "d": []\n}\n'
        self.assertEqual(jsontext.write(jsontext.parse(text)), text)


class NormalizeTest(unittest.TestCase):
    def test_sorts_and_removes_examples_but_not_names_and_values(self) -> None:
        spec = {
            "paths": {"/b": {"get": {"examples": [1], "summary": "x"}}},
            "components": {
                "schemas": {
                    "example": {
                        "example": "x",
                        "properties": {"example": {"type": "string", "example": "y"}},
                        "default": {"example": 1},
                    }
                }
            },
        }
        expected = {
            "components": {
                "schemas": {
                    "example": {
                        "default": {"example": 1},
                        "properties": {"example": {"type": "string"}},
                    }
                }
            },
            "paths": {"/b": {"get": {"summary": "x"}}},
        }
        self.assertEqual(normalize(spec), jsontext.write(expected))


class PinnedTest(unittest.TestCase):
    def test_reports_a_spec_that_was_edited_by_hand(self) -> None:
        with tempfile.TemporaryDirectory() as folder:
            sources = {}
            for name in pinned.NAMES:
                text = normalize({"paths": {}, "openapi": "3.1.0"})
                Path(folder, f"{name}.json").write_text(text, encoding="utf-8")
                sources[name] = {"sha256": jsontext.sha256(text)}
            Path(folder, "sources.json").write_text(jsontext.write(sources), encoding="utf-8")
            problems: list[str] = []
            pinned.load(Path(folder), problems)
            self.assertEqual(problems, [])
            Path(folder, "pdp-cloud.json").write_text('{"paths": {}}', encoding="utf-8")
            pinned.load(Path(folder), problems)
            self.assertEqual(len(problems), 2)
            self.assertIn("does not match its SHA-256", problems[0])
            self.assertIn("not in normal form", problems[1])


class CorrectionsTest(unittest.TestCase):
    def _apply(self, change: dict, spec: dict) -> list[str]:
        correction = {
            "id": "one",
            "spec": "control-plane",
            "ticket": "PER-1",
            "reason": "It is wrong.",
            "changes": [change],
        }
        return corrections.apply({"corrections": [correction]}, {"control-plane": spec})

    def test_replaces_adds_and_removes(self) -> None:
        spec = {"a": {"b/c": 1, "d": [1, 2]}}
        self.assertEqual(self._apply({"path": "/a/b~1c", "expect": 1, "value": 2}, spec), [])
        self.assertEqual(self._apply({"path": "/a/new", "value": None}, spec), [])
        self.assertEqual(self._apply({"path": "/a/d/0", "expect": 1}, spec), [])
        self.assertEqual(spec, {"a": {"b/c": 2, "d": [2], "new": None}})

    def test_reports_what_the_spec_does_not_have_any_more(self) -> None:
        for change in (
            {"path": "/a", "expect": 1, "value": 2},
            {"path": "/a", "value": 1},
            {"path": "/missing", "expect": 1},
        ):
            with self.subTest(change):
                (problem,) = self._apply(change, {"a": True})
                self.assertIn("is stale", problem)

    def test_reports_an_invalid_correction(self) -> None:
        self.assertIn("a change needs a path", self._apply({"path": "/a"}, {"a": 1})[0])
        self.assertIn("no object to change", self._apply({"path": "/a/b", "value": 1}, {"a": 1})[0])
        document = {"corrections": [{"id": "x"}]}
        self.assertIn("must have exactly the keys", corrections.apply(document, {})[0])


if __name__ == "__main__":
    unittest.main()
