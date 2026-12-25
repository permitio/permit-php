"""Tests of the refresh and the comparison, without the network and Docker."""

import tempfile
import unittest
from pathlib import Path
from unittest import mock

from permit_specs import compare, jsontext, pinned, published, refresh
from permit_specs.jsontext import Json
from permit_specs.normalize import normalize

_DIGEST = "sha256:" + "a" * 64
_NEWER = "sha256:" + "b" * 64
_IMAGE = f"permitio/pdp-v2:1.0.0@{_DIGEST}"


def _spec(**schemas: Json) -> Json:
    return {
        "openapi": "3.1.0",
        "paths": {"/a": {"get": {"operationId": "a", "example": 1}}},
        "components": {"schemas": schemas},
    }


class PublishedTest(unittest.TestCase):
    def setUp(self) -> None:
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.folder = Path(folder.name)
        text = normalize(_spec())
        self.sources: Json = {}
        for name in pinned.NAMES:
            (self.folder / f"{name}.json").write_text(text, encoding="utf-8")
            self.sources[name] = {
                "url": f"https://example.com/{name}",
                "fetched": "2026-12-01",
                "sha256": jsontext.sha256(text),
            }
        self.sources[pinned.PDP_CONTAINER]["image"] = _IMAGE
        self._sources_file().write_text(jsontext.write(self.sources), encoding="utf-8")

    def _sources_file(self) -> Path:
        return self.folder / pinned.SOURCES


class RefreshTest(PublishedTest):
    def test_writes_nothing_if_only_examples_changed(self) -> None:
        raw = jsontext.write(_spec()).replace('"example": 1', '"example": 2')
        with mock.patch.object(published, "download", return_value=raw) as download:
            self.assertEqual(refresh.refresh(self.folder, pinned.PDP_CLOUD, None), "unchanged")
        download.assert_called_once_with("https://example.com/pdp-cloud")
        self.assertEqual(jsontext.read(self._sources_file()), self.sources)

    def test_pins_a_changed_spec_and_its_source(self) -> None:
        raw = jsontext.write(_spec(New={"type": "object"}))
        source = self.sources[pinned.PDP_CLOUD]
        found = refresh.pin(self.folder, pinned.PDP_CLOUD, raw, source, "2026-12-24")
        self.assertIn("updated", found)
        recorded = jsontext.read(self._sources_file())[pinned.PDP_CLOUD]
        text = (self.folder / "pdp-cloud.json").read_text(encoding="utf-8")
        self.assertEqual(recorded["sha256"], jsontext.sha256(text))
        self.assertEqual(recorded["sourceSha256"], jsontext.sha256(raw))
        self.assertEqual((recorded["fetched"], recorded["operations"]), ("2026-12-24", 1))
        problems: list[str] = []
        pinned.load(self.folder, problems)
        self.assertEqual(problems, [])

    def test_records_another_image(self) -> None:
        image = f"permitio/pdp-v2:1.1.0@{_NEWER}"
        raw = jsontext.write(_spec())
        with mock.patch.object(published, "read_from_image", return_value=raw) as read:
            refresh.refresh(self.folder, pinned.PDP_CONTAINER, image)
        read.assert_called_once_with(image)
        self.assertEqual(jsontext.read(self._sources_file())[pinned.PDP_CONTAINER]["image"], image)

    def test_refuses_an_image_for_another_spec(self) -> None:
        with self.assertRaisesRegex(ValueError, "does not come from an image"):
            refresh.refresh(self.folder, pinned.PDP_CLOUD, _IMAGE)

    def test_refuses_what_is_no_spec(self) -> None:
        for raw in ("[]", "{}", '{"openapi": "3.1.0", "paths": {}}'):
            with self.subTest(raw), self.assertRaisesRegex(ValueError, "is no spec"):
                published.parse("x", raw)

    def test_refuses_an_image_without_a_digest_and_an_open_address(self) -> None:
        with self.assertRaisesRegex(ValueError, "Give the image as"):
            published.read_from_image("permitio/pdp-v2:latest")
        with self.assertRaisesRegex(ValueError, "no https address"):
            published.download("http://example.com")


class CompareTest(PublishedTest):
    def _compare(self, spec: Json, latest: str) -> list[compare.Result]:
        tags = {
            "results": [{"name": "latest", "digest": latest}, {"name": "2.0", "digest": latest}]
        }
        return compare.compare(
            self.folder, lambda url: jsontext.write(tags if "hub.docker" in url else spec)
        )

    def test_finds_no_difference(self) -> None:
        results = self._compare(_spec(), _DIGEST)
        self.assertEqual({result.state for result in results}, {"same"})
        self.assertIn("**pdp-cloud**: same as pinned", compare.report(results))

    def test_names_what_changed(self) -> None:
        api, container, _ = self._compare(_spec(New={"description": "a `b`"}), _NEWER)
        self.assertEqual((api.state, api.summary), ("changed", "1 schema added"))
        self.assertEqual(api.details, ["schema added: New"])
        self.assertEqual(container.summary, "pinned 1.0.0, and latest is 2.0")
        self.assertIn(f"`latest: permitio/pdp-v2@{_NEWER}`", compare.report([container]))

    def test_goes_on_after_a_failure(self) -> None:
        def fail(url: str) -> str:
            raise OSError(f"GET {url} answered 500.")

        results = compare.compare(self.folder, fail)
        self.assertEqual([result.state for result in results], ["unknown"] * 3)
        self.assertIn("answered 500", compare.report(results))


if __name__ == "__main__":
    unittest.main()
