"""Tests of the server that plays the wire cases, and of the rules that it compares with."""

import json
import socket
import subprocess
import sys
import unittest
from http.client import HTTPConnection, IncompleteRead, RemoteDisconnected
from pathlib import Path
from typing import Any
from urllib.parse import urlsplit

from permit_cases import files, stub
from permit_specs.jsontext import Json

_HOME = Path(__file__).resolve().parent.parent
_KEY = files.SECRETS["api_key"]
_HEADERS = {
    "Authorization": f"Bearer {_KEY}",
    "Accept": "application/json",
    "User-Agent": "test",
    "X-Permit-SDK-Version": "test",
}
_GET = {"server": "api", "method": "GET", "target": "/a/x%20y?b=1&a=2"}
_POST = {
    "server": "pdp",
    "method": "POST",
    "target": "/b",
    "body": {"n": {"$int": "9007199254740993"}},
}
_GOOD = {"status": 200, "body": {"key": "é", "n": {"$int": "9007199254740993"}}}


def _case(name: str, request: Any, reply: Any, **result: Any) -> Json:
    return {"id": name, "do": "a.b", "args": {}, "request": request, "reply": reply, **result}


_CASES = [
    _case("one", _GET, _GOOD, ok={"key": "é", "n": {"$int": "9007199254740993"}}),
    _case("two", [_GET, _POST], [{"status": 204}, _GOOD], ok=None),
    _case("drop", _GET, "drop", fail={"kind": "connection"}),
    _case("cut", _GET, "cut", fail={"kind": "connection"}),
    _case("stall", _GET, {"stall_ms": 50}, fail={"kind": "timeout"}),
    _case(
        "text",
        _GET,
        {"status": 500, "headers": {"X-A": "1"}, "text": {"$bytes": "/w=="}},
        fail={"kind": "server", "status": 500, "says": ["get_a"]},
    ),
    _case("nothing", [], [], fail={"kind": "invalid_argument"}, may_skip=["typed"]),
    _case("tenant", {**_GET, "headers": {"X-Tenant-ID": "t"}}, _GOOD, ok={}),
    _case(
        "secret",
        {"server": "pdp", "method": "POST", "target": "/b", "body": {"n": {"$secret": "api_key"}}},
        _GOOD,
        ok={},
    ),
    _case("hides", _GET, _GOOD, ok={"key": "é"}, hides=["hidden-text", {"$secret": "api_key"}]),
]


class StubTest(unittest.TestCase):
    def setUp(self) -> None:
        self.stub = stub.Stub({"a.json": files.document("A test.", _CASES, {"n": [0]})})
        self.addCleanup(self.stub.close)
        self.connections: dict[str, HTTPConnection] = {}
        for name, url in self.stub.urls.items():
            connection = HTTPConnection(urlsplit(url).netloc, timeout=10)
            self.connections[name] = connection
            self.addCleanup(connection.close)

    def _command(self, path: str, given: Json | None = None) -> tuple[int, Json]:
        connection = self.connections["control"]
        method = "GET" if given is None else "POST"
        connection.request(method, path, None if given is None else json.dumps(given))
        with connection.getresponse() as response:
            return response.status, json.loads(response.read())

    def _load(self, name: str) -> Json:
        status, case = self._command("/case", {"id": name})
        self.assertEqual(status, 200)
        return case

    def _send(self, wanted: Json, **changes: str | None) -> tuple[int, bytes]:
        """Sends the request of a case as an SDK does, with other headers if they are given."""
        connection = self.connections[wanted["server"]]
        headers: dict[str, str | None] = dict(_HEADERS)
        body = None
        if "body" in wanted:
            body = '{"n": 9007199254740993}'
            headers["Content-Type"] = "application/json"
        headers |= {name.replace("_", "-"): value for name, value in changes.items()}
        sent = {name: value for name, value in headers.items() if value is not None}
        connection.request(wanted["method"], wanted["target"], body, sent)
        with connection.getresponse() as response:
            return response.status, response.read()

    def _verdict(self, **result: Any) -> list[str]:
        status, found = self._command("/verdict", result)
        self.assertEqual(status, 200)
        return found["problems"]

    def test_plays_a_case(self) -> None:
        self.assertEqual(self._load("one")["id"], "one")
        status, body = self._send(_GET)
        self.assertEqual((status, body.decode()), (200, '{"key":"é","n":9007199254740993}'))
        self.assertEqual(self._verdict(ok={"key": "é", "n": {"$int": "9007199254740993"}}), [])

    def test_a_large_number_is_compared_exactly(self) -> None:
        self._load("one")
        self._send(_GET)
        self.assertEqual(len(self._verdict(ok={"key": "é", "n": 9007199254740992})), 1)

    def test_records_the_requests_in_order(self) -> None:
        self._load("two")
        self._send(_GET)
        self._send(_POST)
        requests = self._command("/requests")[1]["requests"]
        self.assertEqual([one["target"] for one in requests], [_GET["target"], "/b"])
        self.assertEqual([one["server"] for one in requests], ["api", "pdp"])
        self.assertEqual([one["body"] for one in requests], [None, '{"n": 9007199254740993}'])
        self.assertIn(["Accept", "application/json"], requests[0]["headers"])
        self.assertEqual(self._verdict(ok=None), [])

    def test_loading_a_case_starts_again(self) -> None:
        self._load("one")
        self._send(_GET)
        self._load("one")
        self.assertEqual(self._command("/requests")[1], {"requests": []})
        self.assertEqual(self._send(_GET)[0], 200)

    def test_a_chunked_body_is_read(self) -> None:
        self._load("two")
        self._send(_GET)
        connection = self.connections["pdp"]
        headers = {**_HEADERS, "Content-Type": "application/json"}
        chunks = iter([b'{"n":', b"9007199254740993}"])
        connection.request("POST", "/b", chunks, headers, encode_chunked=True)
        connection.getresponse().read()
        self.assertEqual(self._verdict(ok=None), [])

    def test_an_unexpected_request_fails_the_case(self) -> None:
        self._load("nothing")
        status, body = self._send(_GET)
        self.assertEqual(status, 418)
        self.assertIn(b"UNEXPECTED_REQUEST", body)
        found = self._verdict(fail={"kind": "invalid_argument"})
        self.assertIn("1 requests arrived, and not 0.", found)

    def test_a_missing_request_fails_the_case(self) -> None:
        self._load("two")
        self._send(_GET)
        found = self._verdict(ok=None)
        self.assertEqual(found, ["1 requests arrived, and not 2.", "1 replies were not used."])

    def test_drops_a_connection(self) -> None:
        self._load("drop")
        with self.assertRaises(RemoteDisconnected):
            self._send(_GET)
        self.assertEqual(self._verdict(fail={"kind": "connection"}), [])

    def test_cuts_a_body_that_would_allow(self) -> None:
        for name in ("cut", "stall"):
            with self.subTest(name):
                self._load(name)
                with self.assertRaises(IncompleteRead) as raised:
                    self._send(_GET)
                self.assertTrue(json.loads(raised.exception.partial)["allow"])
                self.connections["api"].close()

    def test_sends_headers_and_bytes(self) -> None:
        self._load("text")
        self.assertEqual(self._send(_GET), (500, b"\xff"))
        failure = {"kind": "server", "status": 500, "message": "get_a: status 500"}
        self.assertEqual(self._verdict(fail=failure), [])

    def test_compares_the_failure(self) -> None:
        self._load("text")
        self._send(_GET)
        found = self._verdict(fail={"kind": "timeout", "status": 502, "message": "no"})
        self.assertEqual(len(found), 3)
        self.assertEqual(len(self._verdict(ok=None)), 1)

    def test_compares_the_request(self) -> None:
        wrong = {
            "the method": ({**_GET, "method": "PUT"}, {}),
            "the target": ({**_GET, "target": "/a/x+y?b=1&a=2"}, {}),
            "the server": ({**_GET, "server": "pdp"}, {}),
            "authorization": (_GET, {"Authorization": f"bearer {_KEY}"}),
            "accept": (_GET, {"Accept": "*/*"}),
            "content-type": (_GET, {"Content_Type": "application/json"}),
            "x-tenant-id": (_GET, {"X_Tenant_ID": "t"}),
            "x-wait-timeout": (_GET, {"X_Wait_Timeout": "1"}),
            "User-Agent": (_GET, {"User_Agent": ""}),
            "X-Permit-SDK-Version": (_GET, {"X_Permit_SDK_Version": None}),
        }
        for part, (request, headers) in wrong.items():
            with self.subTest(part):
                self._load("one")
                self._send(request, **headers)
                found = self._verdict(ok={"key": "é", "n": {"$int": "9007199254740993"}})
                self.assertEqual(len(found), 1, found)
                self.assertIn(part, found[0])

    def test_the_order_of_the_query_does_not_matter(self) -> None:
        self._load("one")
        self._send({**_GET, "target": "/a/x%20y?a=2&b=1"})
        self.assertEqual(self._verdict(ok={"key": "é", "n": {"$int": "9007199254740993"}}), [])

    def test_compares_the_body(self) -> None:
        for request, problem in (
            ({**_GET, "body": {}}, "should have none"),
            ({"server": "pdp", "method": "POST", "target": "/b"}, "it has no body"),
        ):
            with self.subTest(problem):
                self._load("two")
                self._send(_GET if request["method"] == "POST" else request)
                self._send(request if request["method"] == "POST" else _POST)
                self.assertIn(problem, str(self._verdict(ok=None)))

    def test_names_the_expected_body(self) -> None:
        self._load("secret")
        self._send(_POST)
        found = self._verdict(ok={"key": "é", "n": {"$int": "9007199254740993"}})
        self.assertIn(f'and not {{"n":"{_KEY}"}}', str(found))

    def test_compares_a_named_header(self) -> None:
        self._load("tenant")
        self._send(_GET, X_Tenant_ID="t")
        self.assertEqual(self._verdict(ok={"n": 0}), [])
        self._load("tenant")
        self._send(_GET)
        self.assertIn("x-tenant-id", str(self._verdict(ok={})))

    def test_finds_a_text_that_is_shown(self) -> None:
        self._load("hides")
        self._send(_GET)
        self.assertEqual(self._verdict(ok={"key": "é"}, texts=["nothing"]), [])
        found = self._verdict(ok={"key": "é"}, texts=["it is hidden-text", f"key={_KEY}"])
        self.assertEqual(len(found), 2)
        message = {"kind": "server", "message": "it is hidden-text"}
        self.assertIn("The SDK shows 'hidden-text'.", self._verdict(fail=message))

    def test_takes_only_a_listed_reason_to_skip(self) -> None:
        self._load("nothing")
        self.assertEqual(self._verdict(unsupported="typed"), [])
        self.assertEqual(len(self._verdict(unsupported="valid_text")), 1)
        self._load("one")
        self.assertEqual(len(self._verdict(unsupported="typed")), 1)

    def test_a_result_needs_one_form(self) -> None:
        self._load("one")
        self._send(_GET)
        self.assertIn("ok, fail or unsupported", str(self._verdict()))
        self.assertIn("ok, fail or unsupported", str(self._verdict(error="unknown argument")))

    def test_answers_a_wrong_command(self) -> None:
        self.assertEqual(self._command("/case", {"id": "none"})[0], 404)
        self.assertEqual(self._command("/other", {})[0], 404)
        self.assertEqual(self._command("/verdict", {"ok": 1})[0], 404)
        self._load("one")
        self.assertEqual(self._command("/verdict", {"ok": {"$no": 1}})[0], 400)


class CommandTest(unittest.TestCase):
    def _start(self) -> tuple[subprocess.Popen[bytes], Json]:
        process = subprocess.Popen(  # noqa: S603 - it runs the tool of this folder
            [sys.executable, str(_HOME / "kit.py"), "stub", "--until-eof"],
            stdin=subprocess.PIPE,
            stdout=subprocess.PIPE,
        )
        assert process.stdin is not None
        assert process.stdout is not None
        self.addCleanup(process.stdout.close)
        self.addCleanup(process.stdin.close)
        self.addCleanup(process.kill)
        return process, json.loads(process.stdout.readline())

    def test_ends_with_its_input(self) -> None:
        process, urls = self._start()
        self.assertEqual(urls.keys(), {"api", "pdp", "control"})
        for url in urls.values():
            socket.create_connection((stub.HOST, urlsplit(url).port or 0), timeout=5).close()
        assert process.stdin is not None
        process.stdin.close()
        self.assertEqual(process.wait(timeout=20), 0)

    def test_ends_after_the_command(self) -> None:
        process, urls = self._start()
        connection = HTTPConnection(urlsplit(urls["control"]).netloc, timeout=10)
        connection.request("POST", "/shutdown", "{}")
        self.assertEqual(connection.getresponse().status, 200)
        connection.close()
        self.assertEqual(process.wait(timeout=20), 0)


if __name__ == "__main__":
    unittest.main()
