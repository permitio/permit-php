"""Tests of the IR of a small API."""

import unittest
from unittest import mock

from permit_specs import ir, jsontext, references, registry
from permit_specs.jsontext import Json
from tests import small_kit
from tests.small_kit import TEXT, model, ref


class SmallIrTest(unittest.TestCase):
    def setUp(self) -> None:
        self.data = small_kit.data()
        self.schemas: Json = self.data.specs["control-plane"]["components"]["schemas"]
        counts = mock.patch.dict(registry.COVERED_COUNTS, small_kit.COUNTS)
        counts.start()
        self.addCleanup(counts.stop)

    def _build(self) -> Json:
        self.assertEqual(registry.check(self.data.registry, self.data.specs), [])
        described, problems = ir.build(self.data)
        self.assertEqual(problems, [])
        return described

    def _operation(self, name: str) -> Json:
        found = {f"{o['service']}.{o['method']}": o for o in self._build()["operations"]}
        return found[name]

    def _model(self, name: str) -> Json:
        return next(found for found in self._build()["models"] if found["name"] == name)

    def _field(self, model_name: str, name: str) -> Json:
        fields = self._model(model_name)["fields"]
        return next(found for found in fields if found["name"] == name)

    def _assert_problem(self, text: str) -> None:
        problems = ir.build(self.data)[1]
        self.assertTrue(any(text in problem for problem in problems), problems)


class OperationTest(SmallIrTest):
    def test_counts_every_covered_operation(self) -> None:
        described = self._build()
        self.assertEqual(
            described["counts"],
            {
                "covered": 5,
                "covered_api": 3,
                "covered_pdp": 2,
                "operations": 4,
                "container_routes": 1,
                "excluded": 1,
            },
        )
        self.assertEqual(described["container_routes"][0]["operation"], "pets.create")

    def test_is_sorted_and_the_same_each_time(self) -> None:
        first = self._build()
        names = [(o["service"], o["method"]) for o in first["operations"]]
        self.assertEqual(names, sorted(names))
        self.assertEqual([m["name"] for m in first["models"]], ["CheckResult", *_MODELS])
        self.assertEqual(jsontext.write(first), jsontext.write(self._build()))

    def test_describes_a_list(self) -> None:
        found = self._operation("pets.list")
        self.assertEqual(found["container_path"], "/facts/pets")
        self.assertEqual([p["source"] for p in found["path_parameters"]], ["scope", "scope"])
        self.assertEqual(found["reply"]["shapes"], ["page"])
        self.assertEqual(
            found["reply"]["result"],
            {"kind": "page", "items": {"kind": "model", "name": "PetRead"}},
        )
        self.assertEqual(
            found["paging"],
            {"default_size": 30, "max_size": 100, "iterator": {"name": "all", "doc": None}},
        )
        query = {parameter["name"]: parameter for parameter in found["query"]}
        self.assertEqual(list(query), ["attr_*", "kind", "page", "per_page"])
        self.assertTrue(query["kind"]["repeated"])
        self.assertEqual(query["kind"]["type"], {"kind": "string"})
        self.assertEqual(query["kind"]["refuses"], ["empty"])
        self.assertEqual(query["page"]["send"], "always")
        self.assertEqual(
            found["omitted"], [{"in": "query", "name": "old", "reason": "Deprecated."}]
        )

    def test_a_filter_with_a_list_has_to_refuse_an_empty_one(self) -> None:
        self.data.calls["filters"]["pet"][0]["refuses"] = ["blank"]
        self._assert_problem("pets.list: calls.json must say that kind refuses `empty`")

    def test_describes_a_creation(self) -> None:
        found = self._operation("pets.create")
        self.assertTrue(found["waits_for_sync"])
        self.assertEqual(found["body"]["form"], "one")
        self.assertEqual(found["arguments"][0]["type"], {"kind": "model", "name": "PetCreate"})
        self.assertEqual(found["reply"]["statuses"], [201])
        self.assertEqual(
            found["resend"],
            {
                "rule": "if_failed",
                "exceptions": [{"field": "color", "value": "red", "rule": "never"}],
            },
        )

    def test_describes_a_deletion(self) -> None:
        found = self._operation("pets.delete")
        self.assertEqual(found["stage"], "early-access")
        self.assertEqual(found["reply"]["form"], "none")
        self.assertIsNone(found["reply"]["result"])
        self.assertEqual(found["path_parameters"][2]["argument"], "pet")

    def test_describes_a_call_of_the_pdp(self) -> None:
        found = self._operation("permit.check")
        self.assertEqual((found["server"], found["name"]), ("pdp", "check"))
        self.assertIn("Only the PDP container", found["container_only"])
        self.assertEqual(found["reply"]["field"], "allow")
        self.assertEqual(found["reply"]["result"], {"kind": "boolean"})
        self.assertEqual(found["arguments"][0]["key"], "action")

    def test_reports_a_parameter_that_nobody_decided_on(self) -> None:
        self.data.calls["omitted"] = []
        self._assert_problem("does not offer the query parameter old")

    def test_reports_an_omitted_parameter_that_no_spec_has(self) -> None:
        self.data.calls["omitted"].append({"parameter": "header x", "reason": "None."})
        self._assert_problem("omits the header x, which the specs do not have")

    def test_reports_a_filter_that_the_spec_does_not_have(self) -> None:
        self.data.calls["filters"]["pet"].append({"name": "size", "doc": "By size."})
        self._assert_problem("the spec has no query parameter size")

    def test_reports_a_path_parameter_that_nothing_gives(self) -> None:
        self.data.calls["calls"][1]["arguments"] = []
        self._assert_problem("nothing gives the path parameter pet_id")

    def test_reports_a_body_field_that_does_not_exist(self) -> None:
        self.data.calls["calls"][3]["arguments"][0]["to"] = "body verb"
        self._assert_problem("the body has no field verb")

    def test_reports_calls_that_do_not_match_the_registry(self) -> None:
        self.data.calls["calls"][0]["call"] = "pets.make"
        self._assert_problem("calls.json has no row for pets.create")
        self._assert_problem("calls.json has a row for pets.make")

    def test_reports_a_link_that_leads_nowhere(self) -> None:
        self.data.calls["calls"][0]["doc"] = "See [[pets.gone]]."
        self._assert_problem("links to [[pets.gone]]")


_MODELS = ["Color", "PetCreate", "PetRead", "Query"]
_NUMBERS = {"kind": "map", "values": {"kind": "integer"}}


class ModelTest(SmallIrTest):
    def test_describes_where_a_model_is_used(self) -> None:
        read, create = self._model("PetRead"), self._model("PetCreate")
        self.assertEqual((read["direction"], create["direction"]), ("reply", "request"))
        self.assertEqual(read["returned_by"], ["pets.create", "pets.list"])
        self.assertEqual(
            read["doc"], "Returned by [[pets.create]] or [[pets.list]]. See [[pets.create]]."
        )
        self.assertEqual(create["required_arguments"], ["key"])
        self.assertEqual(self._model("Color")["part_of"], ["PetCreate"])
        self.assertTrue(self._model("CheckResult")["internal"])

    def test_names_no_call_that_returns_another_model(self) -> None:
        self.schemas["PetDetails"] = model({"key": TEXT}, "key")
        self.data.models["models"].append({"schema": "PetDetails", "name": "PetDetails"})
        paths = self.data.specs["control-plane"]["paths"]
        either = {"anyOf": [ref("PetRead"), ref("PetDetails")]}
        paths[f"{small_kit.SCOPE}/pets"]["post"]["responses"] = small_kit.reply(either, "201")
        self.data.calls["calls"][0]["reads"] = {"only": "PetRead"}
        self.assertEqual(self._model("PetRead")["returned_by"], ["pets.create", "pets.list"])
        self.assertEqual(self._model("PetDetails")["returned_by"], [])

    def test_names_no_call_that_can_return_nothing(self) -> None:
        pet = self.data.specs["control-plane"]["paths"][f"{small_kit.SCOPE}/pets/{{pet_id}}"]
        pet["delete"]["responses"] |= small_kit.reply(ref("PetRead"))
        self.assertEqual(self._model("PetRead")["returned_by"], ["pets.create", "pets.list"])

    def test_reports_a_name_that_is_another_field(self) -> None:
        self.data.models["names"]["born_at"] = "key"
        self._assert_problem("PetRead.born_at has the name key in an SDK, which is another")

    def test_describes_fields(self) -> None:
        key = self._field("PetCreate", "key")
        self.assertEqual((key["required"], key["nullable"]), (True, False))
        self.assertEqual((key["doc"], key["constraints"]), ("The key.", {"maxLength": 9}))
        self.assertTrue(self._field("PetCreate", "email")["clears"])
        self.assertFalse(self._field("PetRead", "email")["clears"])
        self.assertTrue(self._field("PetRead", "email")["redacted"])
        self.assertTrue(self._field("PetRead", "token")["secret"])
        self.assertEqual(self._field("PetRead", "born_at")["type"], {"kind": "date-time"})
        self.assertEqual(self._field("PetRead", "born_at")["sdk_name"], "birthday")
        self.assertEqual(self._field("Query", "action")["refuses"], ["blank"])

    def test_leaves_out_the_line_breaks_of_a_description(self) -> None:
        text = "\n    A  long\n    text.\n  \n    And more.\n"
        self.schemas["PetRead"]["properties"]["born_at"]["description"] = text
        self.assertEqual(self._field("PetRead", "born_at")["doc"], "A long text.\n\nAnd more.")

    def test_takes_no_default_for_a_field_that_must_be_there(self) -> None:
        allow = self._field("CheckResult", "allow")
        self.assertEqual((allow["required"], allow["default"]), (True, None))

    def test_a_reply_has_no_default_where_null_says_something(self) -> None:
        fields = self.schemas["PetRead"]["properties"]
        self.data.models["fields"][0]["field"] = "PetRead.attributes"
        null = {"type": "null"}
        for schema, expected in (
            ({**TEXT, "default": "a"}, "a"),
            ({"anyOf": [TEXT, null], "default": "a"}, None),
            ({"type": "array", "items": TEXT, "default": []}, []),
            ({"anyOf": [{"type": "array", "items": TEXT}, null], "default": []}, []),
            ({"anyOf": [{"type": "object"}, null], "default": {}}, {}),
        ):
            with self.subTest(schema), mock.patch.dict(fields, {"attributes": schema}):
                self.assertEqual(self._field("PetRead", "attributes")["default"], expected)

    def test_a_reply_has_no_default_for_an_object_with_a_model(self) -> None:
        self.schemas["Shape"] = model({"size": TEXT})
        self.data.models["models"].append({"schema": "Shape", "name": "Shape"})
        self.schemas["PetRead"]["properties"]["shape"] = {**ref("Shape"), "default": {}}
        self.assertIsNone(self._field("PetRead", "shape")["default"])

    def test_a_request_keeps_the_default_of_the_spec(self) -> None:
        email = {"anyOf": [TEXT, {"type": "null"}], "default": "a"}
        self.schemas["PetCreate"]["properties"]["email"] = email
        self.assertEqual(self._field("PetCreate", "email")["default"], "a")

    def test_leaves_out_what_no_operation_holds(self) -> None:
        self.schemas["Unused"] = model({"a": TEXT})
        self.assertNotIn("Unused", [found["schema"] for found in self._build()["models"]])

    def test_reads_every_type(self) -> None:
        fields = self.schemas["PetRead"]["properties"]
        any_object = {"kind": "map", "values": {"kind": "any"}}
        for schema, expected in (
            ({"type": "number"}, {"kind": "number"}),
            ({"type": "string", "format": "uuid"}, {"kind": "uuid"}),
            ({"anyOf": [TEXT, {"type": "string", "format": "uuid"}]}, {"kind": "string"}),
            ({"type": "array", "items": TEXT}, {"kind": "list", "items": {"kind": "string"}}),
            ({"type": "object", "additionalProperties": {"type": "integer"}}, _NUMBERS),
            ({"type": "object", "additionalProperties": True}, any_object),
            ({}, {"kind": "any"}),
        ):
            with self.subTest(expected), mock.patch.dict(fields, {"attributes": schema}):
                self.data.models["fields"][0]["field"] = "PetRead.attributes"
                self.assertEqual(self._field("PetRead", "attributes")["type"], expected)

    def test_names_a_list_of_values_that_belongs_to_a_field(self) -> None:
        self.schemas["PetRead"]["properties"]["size"] = {"type": "string", "enum": ["s", "m"]}
        self.data.models["fields"].append({"field": "PetRead.size", "as": "enum", "name": "Size"})
        self.assertEqual(self._field("PetRead", "size")["type"], {"kind": "enum", "name": "Size"})
        size = self._model("Size")
        self.assertEqual((size["values"], size["direction"]), (["s", "m"], "reply"))
        self.assertEqual((size["schema"], size["part_of"]), ("PetRead.size", ["PetRead"]))

    def test_describes_the_values_of_an_enum(self) -> None:
        color = self._model("Color")
        self.assertEqual(color["values"], ["red", "blue"])
        self.assertEqual(color["value_docs"], {"red": "Like a fox.", "blue": ""})

    def test_describes_the_values_of_an_enum_without_a_schema(self) -> None:
        self.schemas["PetRead"]["properties"]["size"] = {"type": "string", "enum": ["s", "m"]}
        self.data.models["fields"].append({"field": "PetRead.size", "as": "enum", "name": "Size"})
        self.data.models["notes"]["Size.s"] = "Up to 5 kg."
        self.assertEqual(self._model("Size")["value_docs"], {"s": "Up to 5 kg.", "m": ""})

    def test_reports_a_text_for_a_value_that_does_not_exist(self) -> None:
        self.data.models["notes"]["Color.green"] = "Like a frog."
        self._assert_problem("a row for Color.green, which no model uses")

    def test_reports_a_link_of_a_value_that_leads_nowhere(self) -> None:
        self.data.models["notes"]["Color.red"] = "See [[pets.gone]]."
        self._assert_problem("links to [[pets.gone]]")

    def test_reads_one_text_or_several(self) -> None:
        several = {"anyOf": [TEXT, {"type": "array", "items": TEXT}, {"type": "null"}]}
        self.schemas["PetRead"]["properties"]["audience"] = several
        found = self._field("PetRead", "audience")
        self.assertEqual(found["type"]["kind"], "union")
        self.assertEqual(len(found["type"]["options"]), 2)
        self.assertTrue(found["nullable"])

    def test_reports_what_nobody_decided_on(self) -> None:
        fields = self.schemas["PetRead"]["properties"]
        for name, schema, text in (
            ("password", TEXT, "PetRead.password can hold a credential"),
            ("phone", TEXT, "PetRead.phone can hold personal data"),
            ("extra", {"type": "object"}, "PetRead.extra can hold any content"),
            ("mixed", {"anyOf": [TEXT, {"type": "integer"}]}, "PetRead.mixed has several forms"),
            ("size", {"type": "string", "enum": ["s"]}, "PetRead.size has its own list of values"),
        ):
            with self.subTest(name), mock.patch.dict(fields, {name: schema}):
                self._assert_problem(text)

    def test_reports_a_time_and_any_content_in_a_request(self) -> None:
        fields = self.schemas["PetCreate"]["properties"]
        with mock.patch.dict(fields, {"at": {"type": "string", "format": "date-time"}}):
            self._assert_problem("PetCreate.at is a time in a request")
        with mock.patch.dict(fields, {"free": {}}):
            self._assert_problem("PetCreate.free can be anything, also in a request")

    def test_reports_other_required_fields(self) -> None:
        self.schemas["PetCreate"]["required"].append("color")
        self._assert_problem("required of PetCreate must list ['color', 'key']")

    def test_reports_a_page_with_other_fields(self) -> None:
        self.schemas["PetPage"]["properties"]["next"] = TEXT
        self._assert_problem("PetPage is not a list with its counts any more")

    def test_reports_a_new_schema_and_an_unused_row(self) -> None:
        self.schemas["PetRead"]["properties"]["owner"] = ref("Owner")
        self.schemas["Owner"] = model({"id": TEXT})
        self.data.models["notes"]["Gone"] = "Old."
        self._assert_problem("The schema Owner has no row in models.json")
        self._assert_problem("a row for Gone, which no model uses")

    def test_shares_a_model_between_schemas_with_the_same_fields(self) -> None:
        self.schemas["PetMade"] = model(
            {**self.schemas["PetRead"]["properties"], "chip": TEXT}, "key", "born_at"
        )
        created = self.data.specs["control-plane"]["paths"][f"{small_kit.SCOPE}/pets"]["post"]
        created["responses"] = small_kit.reply(ref("PetMade"), "201")
        row = {"schema": "PetMade", "as": "same", "of": "PetRead", "adds": ["chip"]}
        self.data.models["models"].append(row)
        self.assertTrue(self._field("PetRead", "chip")["only_some_calls"])
        self.assertEqual(self._field("PetRead", "chip")["doc"], "Only [[pets.create]] returns it.")
        row["adds"] = []
        self._assert_problem("PetMade and PetRead differ in ['chip']")


class ModelRulesTest(SmallIrTest):
    def test_reports_invalid_rows(self) -> None:
        for part, row, text in (
            ("models", {"schema": "X", "as": "later"}, "invalid model"),
            ("models", {"schema": "X", "as": "omitted"}, "X needs a reason"),
            ("models", {"schema": "X", "name": "APIKey"}, "write the acronym in APIKey"),
            ("models", {"schema": "X", "name": "Color"}, "uses the name Color twice"),
            ("models", {"schema": "Color", "name": "Shade"}, "lists the schema Color twice"),
            ("models", {"schema": "X", "as": "same", "of": "Y"}, "shares the model Y"),
            ("fields", {"field": "X.a", "as": "enum"}, "invalid field"),
            ("fields", {"field": "X.a", "as": "shown"}, "invalid field"),
            ("fields", {"field": "X.a", "as": "omitted"}, "X.a needs a reason"),
        ):
            with self.subTest(text):
                self.data.models[part].append(row)
                self._assert_problem(text)
                self.data.models[part].pop()

    def test_reports_a_shown_field_with_another_form(self) -> None:
        shown = {"field": "PetRead.token", "as": "shown", "form": "integer", "reason": "A number."}
        self.data.models["fields"][2] = shown
        self._assert_problem("PetRead.token is string now, and models.json shows it as integer")


class ReferencesTest(unittest.TestCase):
    def test_gives_both_parts_of_a_link(self) -> None:
        text = "See [[users.list]], [[UserRead]] and [[UserRead.email]]."
        found = references.render(text, lambda owner, member: f"<{owner}|{member}>")
        self.assertEqual(found, "See <users|list>, <UserRead|None> and <UserRead|email>.")


if __name__ == "__main__":
    unittest.main()
