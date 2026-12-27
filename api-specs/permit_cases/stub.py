"""A server that plays the wire cases, for a runner in any language.

It listens on three ports of 127.0.0.1: one stands for the API, one for the PDP, and one takes the
commands of the runner. README.md of conformance/ describes the commands.
"""

import json
import os
import socketserver
import sys
import threading
from collections.abc import Callable
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any

from permit_cases import compare, files, marks
from permit_specs.jsontext import Json

HOST = "127.0.0.1"
# A complete answer of every decision, so that a client that ignores the length takes it.
CUT = b'{"allow":true,"allowed_tenants":[],"decision":true,"results":[],"evaluations":[]}'
_CUT_LENGTH = 1000
_UNEXPECTED = {"status": 418, "body": {"error_code": "UNEXPECTED_REQUEST"}}


class Player:
    """Holds the loaded case, the replies that are left, and the requests that arrived."""

    def __init__(self, contents: dict[str, Json]) -> None:
        self._cases = {
            case["id"]: (content, case)
            for content in contents.values()
            for case in content["cases"]
        }
        self._lock = threading.Lock()
        self._content: Json = {}
        self._case: Json | None = None
        self._replies: list[Any] = []
        self._requests: list[compare.Request] = []

    def load(self, name: str) -> Json:
        """Starts a case again from its first reply, and returns it."""
        if name not in self._cases:
            raise KeyError(f"There is no case {name!r}.")
        with self._lock:
            self._content, self._case = self._cases[name]
            replies = files.one_or_many(self._case["reply"])
            self._replies = marks.resolve(replies, self._content["secrets"])
            self._requests = []
            return self._case

    def answer(self, request: compare.Request) -> Any:
        """Records a request, and returns the reply that it gets."""
        with self._lock:
            self._requests.append(request)
            return self._replies.pop(0) if self._replies else _UNEXPECTED

    def requests(self) -> list[compare.Request]:
        """Returns the requests since the case was loaded, in the order of their arrival."""
        with self._lock:
            return list(self._requests)

    def verdict(self, result: Json) -> list[str]:
        """Returns every problem of the requests and of the result. None means that it passed."""
        if self._case is None:
            raise KeyError("No case is loaded.")
        problems = compare.result_problems(self._content, self._case, result)
        if "unsupported" in result:
            return problems
        with self._lock:
            left = len(self._replies)
        if left:
            problems.append(f"{left} replies were not used.")
        return compare.request_problems(self._content, self._case, self.requests()) + problems


class Stub:
    """The three listeners. Use it with `with`, or call `close`."""

    def __init__(self, contents: dict[str, Json], port: int = 0) -> None:
        self.player = Player(contents)
        self.done = threading.Event()
        self._control = _Control((HOST, port), _commands(self.player, self.done))
        servers = {name: _Played((HOST, 0), self.player, name) for name in ("api", "pdp")}
        self.urls = {name: _url(server) for name, server in servers.items()}
        self.urls["control"] = _url(self._control)
        self._servers = [self._control, *servers.values()]
        for server in self._servers:
            threading.Thread(target=server.serve_forever, args=(0.05,), daemon=True).start()

    def __enter__(self) -> "Stub":
        return self

    def __exit__(self, *_: object) -> None:
        self.close()

    def close(self) -> None:
        """Stops listening. Connections that are still open end with the process."""
        for server in self._servers:
            server.shutdown()
            server.server_close()


def serve(directory: Path, port: int, *, until_eof: bool) -> None:
    """Plays the cases until a runner sends the command shutdown, or until standard input ends."""
    with Stub(files.read(directory), port) as stub:
        print(json.dumps(stub.urls), flush=True)
        if until_eof:
            threading.Thread(target=_wait_for_eof, args=(stub.done,), daemon=True).start()
        stub.done.wait()


class _Quiet(socketserver.BaseServer):
    def handle_error(self, request: Any, client_address: Any) -> None:
        """Says nothing about a client that goes away, and everything about another error."""
        if not isinstance(sys.exception(), ConnectionError):
            super().handle_error(request, client_address)


class _Control(_Quiet, ThreadingHTTPServer):
    pass


class _Played(_Quiet, socketserver.ThreadingTCPServer):
    allow_reuse_address = True
    daemon_threads = True
    request_queue_size = 128

    def __init__(self, address: tuple[str, int], player: Player, name: str) -> None:
        super().__init__(address, _Connection)
        self.player = player
        self.name = name


class _Connection(socketserver.StreamRequestHandler):
    server: _Played

    def handle(self) -> None:
        while request := self._read():
            if not self._write(self.server.player.answer(request)):
                return

    def _read(self) -> compare.Request | None:
        line = self.rfile.readline().decode("latin-1").rstrip("\r\n")
        if not line:
            return None
        method, target, _ = line.split(" ", 2)
        headers = []
        while header := self.rfile.readline().decode("latin-1").rstrip("\r\n"):
            name, _, value = header.partition(":")
            headers.append((name, value.strip()))
        request = compare.Request(self.server.name, method, target, headers, b"")
        return compare.Request(self.server.name, method, target, headers, self._body(request))

    def _body(self, request: compare.Request) -> bytes:
        if (request.header("Transfer-Encoding") or "").lower() != "chunked":
            return self.rfile.read(int(request.header("Content-Length") or 0))
        body = b""
        while size := int(self.rfile.readline().split(b";")[0], 16):
            body += self.rfile.read(size)
            self.rfile.readline()
        self.rfile.readline()
        return body

    def _write(self, reply: Any) -> bool:
        """Sends a reply. False ends the connection."""
        if reply == "drop":
            return False
        if reply == "cut" or "stall_ms" in reply:
            self.wfile.write(_head(200, {}, _CUT_LENGTH) + CUT)
            if reply != "cut":
                threading.Event().wait(reply["stall_ms"] / 1000)
            return False
        body = _body_of(reply)
        length = None if reply["status"] == 204 else len(body)
        self.wfile.write(_head(reply["status"], reply.get("headers", {}), length) + body)
        return True


def _body_of(reply: Json) -> bytes:
    if "body" in reply:
        return marks.wire(reply["body"]).encode()
    text = reply.get("text", "")
    return text if isinstance(text, bytes) else text.encode()


def _head(status: int, headers: dict[str, str], length: int | None) -> bytes:
    fields = {"Content-Type": "application/json", **headers}
    if length is not None:
        fields["Content-Length"] = str(length)
    lines = [f"HTTP/1.1 {status} Status", *(f"{name}: {fields[name]}" for name in fields)]
    return ("\r\n".join(lines) + "\r\n\r\n").encode("latin-1")


def _commands(player: Player, done: threading.Event) -> type[BaseHTTPRequestHandler]:
    class Commands(BaseHTTPRequestHandler):
        protocol_version = "HTTP/1.1"
        # The body follows the headers in a second write. Without this, Linux holds it back for 40 ms.
        disable_nagle_algorithm = True

        def do_GET(self) -> None:
            self._run({"/requests": lambda _: {"requests": list(map(_shown, player.requests()))}})

        def do_POST(self) -> None:
            self._run(
                {
                    "/case": lambda given: player.load(given["id"]),
                    "/verdict": lambda given: {"problems": player.verdict(given)},
                    "/shutdown": lambda _: done.set() or {},
                }
            )

        def _run(self, commands: dict[str, Callable[[Json], Json]]) -> None:
            text = self.rfile.read(int(self.headers["Content-Length"] or 0))
            try:
                status, answer = 200, commands[self.path](marks.parse(text or b"{}"))
            except KeyError as error:
                status, answer = 404, {"error": f"Not found: {error.args[0]}"}
            except ValueError as error:
                status, answer = 400, {"error": str(error)}
            body = marks.wire(answer).encode()
            self.send_response(status)
            self.send_header("Content-Type", "application/json")
            self.send_header("Content-Length", str(len(body)))
            self.end_headers()
            self.wfile.write(body)

        def log_message(self, format: str, *args: Any) -> None:
            """Writes no log, because standard error belongs to the tests of the SDK."""

    return Commands


def _shown(request: compare.Request) -> Json:
    try:
        body: Any = request.body.decode("utf-8") if request.body else None
    except UnicodeDecodeError:
        body = {"$bytes": marks.encoded(request.body)}
    return {
        "server": request.server,
        "method": request.method,
        "target": request.target,
        "headers": [list(pair) for pair in request.headers],
        "body": body,
    }


def _url(server: socketserver.TCPServer) -> str:
    return f"http://{HOST}:{server.server_address[1]}"


def _wait_for_eof(done: threading.Event) -> None:
    # Not through sys.stdin, whose lock would abort the interpreter if it ends during a read.
    while os.read(sys.stdin.fileno(), 4096):
        pass
    done.set()
