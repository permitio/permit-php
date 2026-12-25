"""Tests of the marks, the exact comparison, the targets and the examples of the wire cases."""

import unittest
from decimal import Decimal

from permit_cases import marks, targets
from permit_cases.examples import Examples
from permit_cases.kinds import Kinds
from permit_specs.jsontext import Json

_TEXT = {"kind": "string"}


def _field(name: str, kind: Json, **changes: bool) -> Json:
    flags = ("required", "nullable", "clears", "secret", "redacted")
    return {"name": name, "type": kind, "default": None, **dict.fromkeys(flags, False), **changes}


def _model(name: str, direction: str, *fields: Json) -> Json:
    return {"name": name, "direction": direction, "kind": "object", "fields": list(fields)}


class MarksTest(unittest.TestCase):
    def test_reads_every_digit(self) -> None:
        self.assertEqual(marks.parse("[18446744073709551615]"), [2**64 - 1])
        self.assertEqual(
            marks.parse("0.1000000000000000000001"), Decimal("0.1000000000000000000001")
        )

    def test_refuses_what_is_no_strict_json(self) -> None:
        for text in ('{"a":1,"a":1}', "NaN", "[1]x", "{'a':1}"):
            with self.subTest(text), self.assertRaises(ValueError):
                marks.parse(text)

    def test_resolves_marks_at_any_depth(self) -> None:
        value = {"a": [{"$int": "9007199254740993"}, {"$float": "1e20"}], "b": {"$secret": "key"}}
        found = marks.resolve(value, {"key": "text"})
        self.assertEqual(found, {"a": [9007199254740993, Decimal("1e20")], "b": "text"})
        self.assertEqual(marks.resolve({"$bytes": "/w=="}), b"\xff")
        self.assertEqual(marks.resolve({"$secret_value": "a"}), "a")
        self.assertEqual(marks.resolve({"$data": {"$int": {"$int": "1"}}}), {"$int": 1})

    def test_refuses_an_unknown_mark(self) -> None:
        for value in ({"$no": 1}, {"$int": "1.5"}, {"$float": "one"}, {"$secret": "other"}):
            with self.subTest(value), self.assertRaises(ValueError):
                marks.resolve(value, {"key": "text"})

    def test_an_object_with_two_names_is_no_mark(self) -> None:
        self.assertEqual(marks.resolve({"$int": "1", "a": 1}), {"$int": "1", "a": 1})

    def test_compares_numbers_by_their_value(self) -> None:
        self.assertTrue(marks.same(10, Decimal("1.0e1")))
        self.assertTrue(marks.same(0.1, Decimal("0.1")))
        self.assertFalse(marks.same(9007199254740993, 9007199254740992.0))
        self.assertFalse(marks.same(1, True))
        self.assertFalse(marks.same("1", 1))

    def test_compares_objects_without_order_and_lists_with_it(self) -> None:
        self.assertTrue(marks.same({"a": 1, "b": None}, {"b": None, "a": 1}))
        self.assertFalse(marks.same({"a": None}, {}))
        self.assertFalse(marks.same([1, 2], [2, 1]))
        self.assertFalse(marks.same([1], [1, 1]))

    def test_writes_every_digit(self) -> None:
        value = {"a": [2**64, Decimal("0.10"), True, None], "é": "\n"}
        self.assertEqual(marks.wire(value), '{"a":[18446744073709551616,0.10,true,null],"é":"\\n"}')

    def test_a_result_can_leave_out_null_and_give_a_default(self) -> None:
        defaults = {"roles": [[]]}
        self.assertTrue(marks.same_result({"a": 1, "b": None}, {"a": 1, "roles": []}, defaults))
        self.assertFalse(marks.same_result({"a": 1}, {"a": 1, "other": []}, defaults))
        self.assertFalse(marks.same_result({"a": 1}, {}, defaults))
        self.assertFalse(marks.same_result({"roles": [1]}, {"roles": []}, defaults))

    def test_a_result_can_write_a_time_in_another_way(self) -> None:
        for text in (
            "2026-01-02T05:04:05+02:00",
            "2026-01-02T03:04:05.000Z",
            "2026-01-02T03:04:05",
        ):
            self.assertTrue(marks.same_result("2026-01-02T03:04:05Z", text, {}), text)
        self.assertFalse(marks.same_result("2026-01-02T03:04:05Z", "2026-01-02T03:04:06Z", {}))
        self.assertFalse(marks.same("2026-01-02T03:04:05Z", "2026-01-02T03:04:05+00:00"))


class TargetsTest(unittest.TestCase):
    def test_encodes_all_but_the_unreserved_characters(self) -> None:
        self.assertEqual(targets.encode("a b/c%d+é~"), "a%20b%2Fc%25d%2B%C3%A9~")

    def test_fills_the_path_and_adds_the_query(self) -> None:
        found = targets.target("/a/{x}/b", {"x": "1 2"}, [("q", "a&b"), ("q", "")])
        self.assertEqual(found, "/a/1%202/b?q=a%26b&q=")
        self.assertEqual(targets.target("/a", {}, []), "/a")

    def test_the_order_of_names_does_not_matter_but_that_of_values_does(self) -> None:
        self.assertEqual(targets.split("/a?b=1&a=2"), targets.split("/a?a=2&b=1"))
        self.assertNotEqual(targets.split("/a?b=1&b=2"), targets.split("/a?b=2&b=1"))

    def test_reads_the_keys_of_a_path(self) -> None:
        self.assertEqual(targets.keys_in("/a/x%2Fy/b", "/a/{k}/b"), {"k": "x/y"})
        self.assertIsNone(targets.keys_in("/a/x/y/b", "/a/{k}/b"))


class ExamplesTest(unittest.TestCase):
    def setUp(self) -> None:
        inner = _model("Inner", "request", _field("note", _TEXT, redacted=True))
        pet = _model(
            "Pet",
            "request",
            _field("key", _TEXT, required=True),
            _field("sent_as_null", _TEXT, required=True, nullable=True),
            _field("decided", _TEXT, required=True, nullable=True, clears=True),
            _field("inner", {"kind": "list", "items": {"kind": "model", "name": "Inner"}}),
            _field("password", _TEXT, secret=True),
        )
        self.pet = {"kind": "model", "name": "Pet"}
        self.examples = Examples([inner, pet])

    def test_leaves_out_what_is_not_required(self) -> None:
        found = self.examples.model("Pet", full=False)
        self.assertEqual(found, {"key": "item-1", "decided": None})

    def test_sets_every_field(self) -> None:
        found = self.examples.model("Pet", full=True)
        self.assertEqual(found.keys(), {"key", "sent_as_null", "decided", "inner", "password"})
        self.assertEqual(found["inner"], [{"note": "note-1"}])

    def test_sends_null_for_a_required_field_that_null_does_not_clear(self) -> None:
        sent = self.examples.sent(self.pet, {"key": "a", "decided": "b"})
        self.assertEqual(sent, {"key": "a", "decided": "b", "sent_as_null": None})

    def test_finds_the_way_to_a_model(self) -> None:
        way = self.examples.way_to(self.pet, "Inner")
        self.assertEqual(way, ["inner"])
        self.assertIsNone(self.examples.way_to(self.pet, "Other"))
        found = self.examples.along(self.pet, way or [], {"note": None})
        self.assertEqual(found, {"key": "item-1", "decided": None, "inner": [{"note": None}]})

    def test_lists_the_private_texts(self) -> None:
        pet = {"key": "a-long-key", "inner": [{"note": "private"}], "password": "hidden"}
        self.assertEqual(self.examples.private([(self.pet, pet)]), ["hidden", "private"])
        self.assertEqual(self.examples.private([(self.pet, pet)], marks=("secret",)), ["hidden"])
        known = {**pet, "key": "private"}
        self.assertEqual(self.examples.private([(self.pet, known)]), ["hidden"])


class KindsTest(unittest.TestCase):
    def setUp(self) -> None:
        self.kinds = Kinds(
            [
                _model("Read", "reply", _field("id", _TEXT, required=True), _field("n", _TEXT)),
                _model("Made", "request", _field("id", _TEXT, required=True), _field("n", _TEXT)),
            ]
        )

    def _problems(self, kind: Json, value: object) -> list[str]:
        return self.kinds.problems(kind, value, "x")

    def test_finds_a_missing_an_unknown_and_a_null_field(self) -> None:
        read = {"kind": "model", "name": "Read"}
        self.assertEqual(self._problems(read, {"id": "a", "n": None}), [])
        self.assertEqual(self._problems(read, {}), ["x.id is missing."])
        self.assertEqual(self._problems(read, {"id": None}), ["x.id is null."])
        self.assertEqual(self._problems(read, {"id": "a", "b": 1}), ["x has no field 'b' in Read."])

    def test_a_request_sends_null_only_where_the_api_takes_it(self) -> None:
        made = {"kind": "model", "name": "Made"}
        self.assertEqual(self._problems(made, {"id": "a", "n": None}), ["x.n is null."])

    def test_finds_another_type(self) -> None:
        wrong = {
            "string": 1,
            "boolean": "true",
            "integer": True,
            "number": "1",
            "uuid": "a",
            "date-time": "soon",
        }
        for kind, value in wrong.items():
            with self.subTest(kind):
                self.assertEqual(len(self._problems({"kind": kind}, value)), 1)

    def test_looks_into_lists_maps_unions_and_pages(self) -> None:
        texts = {"kind": "list", "items": _TEXT}
        self.assertEqual(self._problems(texts, ["a", 1]), ["x[1] is no string: 1."])
        in_map = {"kind": "map", "values": _TEXT}
        self.assertEqual(self._problems(in_map, {"a": 1}), ["x[a] is no string: 1."])
        self.assertEqual(self._problems({"kind": "union", "options": [_TEXT, texts]}, ["a"]), [])
        page = {"kind": "page", "items": _TEXT}
        self.assertEqual(self._problems(page, {"data": ["a"], "total_count": 1}), [])
        self.assertEqual(self._problems(page, ["a"]), [])
        self.assertEqual(len(self._problems(page, {"data": [1], "total_count": "1"})), 2)

    def test_takes_the_marks_of_a_type(self) -> None:
        self.assertEqual(self._problems({"kind": "integer"}, {"$int": "1"}), [])
        self.assertEqual(len(self._problems({"kind": "boolean"}, {"$int": "1"})), 1)


if __name__ == "__main__":
    unittest.main()
