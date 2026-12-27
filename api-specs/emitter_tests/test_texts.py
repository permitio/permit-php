"""Tests of the comments."""

import unittest

from emitter_tests.small_ir import code, field, map_of, model, needed, sends


def _documented(doc: str) -> str:
    return code(model("PetRead", "reply", needed("a", doc=doc)))


class TextTest(unittest.TestCase):
    def test_links_lead_to_methods_classes_and_properties(self) -> None:
        for link, target in {
            "[[petOwners.listAll]]": "{@see \\Permit\\Service\\PetOwnersService::listAll()}",
            "[[permit.check]]": "{@see \\Permit\\Permit::check()}",
            "[[PetRead]]": "{@see PetRead}",
            "[[PetRead.a]]": "{@see PetRead::$a}",
        }.items():
            with self.subTest(link):
                self.assertIn(f"/** See {target}. */", _documented(f"See {link}."))

    def test_a_link_to_a_field_has_the_name_of_the_sdk(self) -> None:
        block = model(
            "Block", "reply", needed("when", sdk_name="the_settings"), doc="[[Block.when]]"
        )
        self.assertIn("/** {@see Block::$theSettings}. */", code(block))

    def test_stops_at_a_link_to_a_class_that_it_does_not_write(self) -> None:
        with self.assertRaisesRegex(ValueError, "Decision"):
            _documented("See [[Decision]].")

    def test_a_link_stays_on_one_line(self) -> None:
        for words in range(12, 20):
            text = _documented("word " * words + "[[petOwners.listAll]] and more.")
            self.assertIn("{@see \\Permit\\Service\\PetOwnersService::listAll()}", text)
            self.assertLessEqual(max(len(line) for line in text.split("\n")), 100)

    def test_paragraphs_become_sentences(self) -> None:
        text = _documented("the first\npart\n\nBearer sends a token,\n\n`x` is next\n\nLast one?")
        self.assertIn(
            "/** The first part. Bearer sends a token, `x` is next. Last one? */\n", text
        )

    def test_a_text_without_letters_says_nothing(self) -> None:
        self.assertNotIn("...", _documented("...").replace("(...)", ""))

    def test_stops_at_a_class_without_a_text(self) -> None:
        with self.assertRaisesRegex(ValueError, "PetRead has no text"):
            code(model("PetRead", "reply", needed("a"), doc=""))

    def test_a_text_cannot_end_the_comment_or_start_a_tag(self) -> None:
        text = _documented("Matches a/*/b. " + "@tag " * 60)
        self.assertIn("a/*\\/b", text)
        self.assertNotRegex(text, r"\n         \*\s+@tag")
        self.assertRegex(text, r"\n         \*\s+\\@tag")

    def test_no_line_is_longer_than_a_hundred_characters(self) -> None:
        for length in range(60, 89):
            text = _documented("x" * length)
            self.assertLessEqual(max(len(line) for line in text.split("\n")), 100, length)

    def test_early_access(self) -> None:
        text = code(model("PetRead", "reply", needed("a"), stage="early-access"))
        self.assertIn(
            "\n/**\n * A model.\n *\n * Early access: the API can change, and this class with it,"
            " also in a minor release.\n */\n",
            text,
        )

    def test_says_the_default_only_where_nothing_can_be_stored_yet(self) -> None:
        sentence = "The API uses `{}` if it is left out."
        pet = model("Pet", "request", field("a", map_of("any"), default={}))
        for method, says in {"POST": True, "DELETE": True, "PATCH": False, "PUT": False}.items():
            with self.subTest(method):
                self.assertEqual(sentence in code(pet, operations=(sends(method, "Pet"),)), says)

    def test_does_not_say_twice_that_null_clears(self) -> None:
        pet = model("Pet", "request", field("a", clears=True, doc="Send null to clear it."))
        self.assertIn("$a Send null to clear it. */", code(pet))


if __name__ == "__main__":
    unittest.main()
