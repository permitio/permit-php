"""Tests of the files that an emitter makes."""

import tempfile
import unittest
from pathlib import Path

from permit_specs import generate


class GenerateTest(unittest.TestCase):
    def setUp(self) -> None:
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.root = Path(folder.name)
        self.files = {"lib/models/a.txt": "a\n", "lib/models/deep/b.txt": "ü\n"}

    def _outdated(self) -> list[str]:
        return generate.outdated(self.root, ("lib/models",), self.files)

    def test_writes_only_what_changed(self) -> None:
        self.assertEqual(self._outdated(), list(self.files))
        generate.write(self.root, self.files, self._outdated())
        self.assertEqual(self._outdated(), [])
        self.files["lib/models/a.txt"] = "b\n"
        self.assertEqual(self._outdated(), ["lib/models/a.txt"])

    def test_names_files_that_are_not_generated_any_more(self) -> None:
        generate.write(self.root, self.files, self._outdated())
        old = self.files.pop("lib/models/a.txt")
        self.assertEqual(old, "a\n")
        found = generate.left_over(self.root, ("lib/models",), self.files)
        self.assertEqual(found, ["lib/models/a.txt"])

    def test_refuses_a_file_outside_the_generated_folders(self) -> None:
        for name in ("lib/hand_written.txt", "lib/models/../x.txt", "/etc/x"):
            with self.subTest(name), self.assertRaisesRegex(ValueError, "in none of its"):
                generate.outdated(self.root, ("lib/models",), {name: ""})


if __name__ == "__main__":
    unittest.main()
