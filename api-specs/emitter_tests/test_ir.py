"""Tests of a decision of the emitter against the IR of the kit."""

import json
import unittest
from pathlib import Path

import emitter

IR = json.loads(Path(__file__).parents[1].joinpath("ir.json").read_text(encoding="utf-8"))
REFUSED = {"RoleCreateBulk.description"}
"""Null is refused here, because a role that is replaced can have a description."""


def _null_has_no_use() -> set[str]:
    """Returns the fields of requests where the API reads null like a field that is left out."""
    return {
        f"{model['name']}.{field['name']}"
        for model in IR["models"]
        if model["direction"] != "reply"
        for field in model.get("fields", [])
        if field["nullable"] and not field["clears"] and not field["required"]
    }


class DecisionTest(unittest.TestCase):
    def test_a_person_has_decided_about_null_as_a_description(self) -> None:
        found = {name for name in _null_has_no_use() if name.endswith(".description")}
        decided = {name for name in emitter.LEFT_OUT if name.endswith(".description")}
        self.assertEqual(found, decided | REFUSED)

    def test_the_api_reads_null_like_a_field_that_is_left_out(self) -> None:
        self.assertLessEqual(emitter.LEFT_OUT, _null_has_no_use())

    def test_a_field_that_refuses_null_is_sent_as_null_if_it_is_left_out(self) -> None:
        sent_as_null = {
            f"{model['name']}.{field['name']}"
            for model in IR["models"]
            for field in model.get("fields", [])
            if field["required"] and field["nullable"] and not field["clears"]
        }
        self.assertLessEqual(emitter.NULL_REFUSED, sent_as_null)


if __name__ == "__main__":
    unittest.main()
