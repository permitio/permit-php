"""Tests of the registry, the contract of an operation and the record of behaviour."""

import unittest
from unittest import mock

from permit_specs import behaviour, registry
from permit_specs.contract import Contract
from permit_specs.jsontext import Json
from permit_specs.kitdata import KitData
from tests import small_kit
from tests.small_kit import ref, reply


class RegistryTest(unittest.TestCase):
    def setUp(self) -> None:
        self.data: KitData = small_kit.data()
        self.api: list[Json] = self.data.registry["api"]
        self.pdp: list[Json] = self.data.registry["pdp"]
        counts = mock.patch.dict(registry.COVERED_COUNTS, small_kit.COUNTS)
        counts.start()
        self.addCleanup(counts.stop)

    def _problems(self) -> list[str]:
        return registry.check(self.data.registry, self.data.specs)

    def _assert_problem(self, text: str) -> None:
        self.assertTrue(any(text in problem for problem in self._problems()), self._problems())

    def test_accepts_a_registry_that_matches(self) -> None:
        self.assertEqual(self._problems(), [])
        self.assertEqual(
            registry.summary(self.data.registry),
            "5 operations covered (3 of the api + 2 of the pdp), 1 excluded",
        )

    def test_reports_a_missing_a_stale_and_a_double_row(self) -> None:
        self.api.append(dict(self.api[0]))
        self._assert_problem("Duplicate row: GET")
        self.api[:] = self.api[1:3]
        self._assert_problem("Missing row: GET /v2/internal")
        self.api[0]["route"] = "GET /v2/gone"
        self._assert_problem("Stale row: GET /v2/gone")

    def test_reports_what_the_spec_says_otherwise(self) -> None:
        for row, key, value in (
            (self.api[0], "id", "x"),
            (self.api[2], "stage", "ga"),
            (self.api[0], "reply", "list"),
            (self.api[0], "requires", "query x"),
            (self.pdp[0], "servedBy", "cloud"),
        ):
            with self.subTest(key), mock.patch.dict(row, {key: value}):
                self._assert_problem(f"{key} is {value}, but the spec says")

    def test_reports_a_wrong_number_of_covered_rows(self) -> None:
        self.api[0] = {**self.api[3], "route": self.api[0]["route"], "id": "list_pets"}
        self._assert_problem("2 rows of api are covered, and not 3.")

    def test_reports_an_incomplete_decision(self) -> None:
        for row, change, text in (
            (self.api[0], {"status": "later"}, "status must be covered or excluded"),
            (self.api[0], {"resend": "often"}, "resend must be one of"),
            (self.api[0], {"noMethod": "None."}, "or noMethod with why"),
            (self.api[0], {"change": "added"}, "a covered row has no change"),
            (self.api[1], {"resendWhen": [{"resend": "never"}]}, "resendWhen needs a field"),
            (self.api[3], {"reason": "unknown"}, "reason must be a key of reasons"),
            (self.api[3], {"service": "pets"}, "an excluded row has no service"),
            (self.pdp[0], {"waits": True}, "only a row of the API can have waits"),
            (self.pdp[1], {"resend": "never"}, "the row of the API has the rules"),
        ):
            with self.subTest(text), mock.patch.dict(row, change):
                self._assert_problem(text)

    def test_reports_two_routes_for_one_method(self) -> None:
        self.api[2]["method"] = "list"
        self._assert_problem("pets.list already serves GET")

    def test_reports_a_facts_route_with_another_method(self) -> None:
        self.pdp[1]["method"] = "list"
        self._assert_problem("must name the same method as POST /v2/facts/")

    def test_reports_an_unused_reason(self) -> None:
        self.data.registry["reasons"]["old"] = "Old."
        self._assert_problem("No row uses the reason old.")


class ContractTest(unittest.TestCase):
    def _reply(self, *replies: Json) -> str | None:
        page = small_kit.model({"data": {}, "total_count": {}, "page_count": {}})
        spec = {"components": {"schemas": {"Page": page, "One": small_kit.model({})}}}
        contract = Contract()
        for definition in replies:
            contract.add({"responses": definition}, spec)
        return contract.reply()

    def test_reads_the_form_of_a_reply(self) -> None:
        listed = {"type": "array", "items": {}}
        for schema, form in (
            (ref("One"), "one"),
            (ref("Page"), "page"),
            (listed, "list"),
            ({"anyOf": [listed, ref("Page")]}, "page"),
            ({"anyOf": [listed, ref("One")]}, "list or one"),
            ({}, None),
        ):
            with self.subTest(form):
                self.assertEqual(self._reply(reply(schema)), form)

    def test_counts_on_no_body_if_one_of_the_replies_has_none(self) -> None:
        self.assertEqual(self._reply(reply(ref("One")), {"204": {}}), "none")

    def test_ignores_errors(self) -> None:
        self.assertEqual(self._reply({**reply(ref("One")), "404": {}}), "one")

    def test_names_the_required_parameters_outside_the_path(self) -> None:
        contract = Contract()
        parameters = [
            {"in": "query", "name": "b", "required": True},
            {"in": "header", "name": "a", "required": True},
            {"in": "query", "name": "c"},
            {"in": "path", "name": "d", "required": True},
        ]
        contract.add({"parameters": parameters}, {})
        self.assertEqual(contract.requires(), "header a, query b")


class BehaviourTest(unittest.TestCase):
    def setUp(self) -> None:
        self.data = small_kit.data()
        source = {"how": "measured", "what": "The API.", "date": "2026-12-22"}
        self.document: Json = {
            "sources": {"api": source, "docs": {**source, "how": "unmeasured"}},
            "facts": [{"id": "one", "finding": "It answers.", "sources": ["api"]}],
            "nulls": self.data.behaviour["nulls"],
        }

    def _problems(self) -> list[str]:
        spec = self.data.specs["control-plane"]
        return behaviour.check(self.document, spec, self.data.registry, {"known"})

    def test_accepts_a_complete_record(self) -> None:
        self.assertEqual(self._problems(), [])
        self.assertEqual(behaviour.cleared_fields(self.document), {"PetCreate.email"})

    def test_needs_a_row_for_each_nullable_field_of_a_request(self) -> None:
        self.document["nulls"] = []
        self.assertIn("PetCreate.email is nullable in a request", self._problems()[0])

    def test_refuses_a_row_for_another_field(self) -> None:
        self.document["nulls"].append(
            {"field": "PetRead.email", "null": "vanishes", "source": "unknown"}
        )
        self.assertEqual(len(self._problems()), 3)

    def test_needs_a_measurement_or_what_to_check_live(self) -> None:
        self.document["facts"][0]["sources"] = ["docs"]
        self.assertIn("Say what to check live", self._problems()[0])
        self.document["facts"][0]["liveCheck"] = "Call it."
        self.assertEqual(self._problems(), [])

    def test_reports_unknown_sources_and_corrections(self) -> None:
        self.document["facts"][0] |= {"sources": ["api", "x"], "correction": "y"}
        self.assertEqual(len(self._problems()), 2)

    def test_reports_an_invalid_source(self) -> None:
        self.document["sources"]["docs"]["date"] = "yesterday"
        self.assertIn("date must be a day", self._problems()[0])


if __name__ == "__main__":
    unittest.main()
