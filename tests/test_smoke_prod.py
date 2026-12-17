import os
import subprocess
import threading
import unittest
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

SCRIPT = Path(__file__).parents[1] / "bin" / "smoke-prod"
ENTRYPOINTS = '{"entrypoints": {"app": {"js": ["/build/app.js"], "css": ["/build/app.css"]}}}'


def healthy_routes(base):
    return {
        "/health": (200, None, ""),
        "/login": (302, "https://accounts.example.test/application/o/authorize/?client_id=x", ""),
        "/": (302, base + "/login", ""),
        "/build/entrypoints.json": (200, None, ENTRYPOINTS),
        "/build/app.js": (200, None, "js"),
        "/build/app.css": (200, None, "css"),
    }


class StubServer:
    def __init__(self, override):
        self.override = override
        self.requests = []

    def __enter__(self):
        stub = self

        class Handler(BaseHTTPRequestHandler):
            def do_GET(self):
                stub.requests.append(("GET", self.path))
                status, location, body = stub.routes.get(self.path, (404, None, ""))
                self.send_response(status)
                if location:
                    self.send_header("Location", location)
                self.end_headers()
                self.wfile.write(body.encode())

            def log_message(self, *args):
                pass

        self.server = ThreadingHTTPServer(("127.0.0.1", 0), Handler)
        self.base = "http://127.0.0.1:%d" % self.server.server_port
        self.routes = {**healthy_routes(self.base), **self.override}
        threading.Thread(target=self.server.serve_forever, daemon=True).start()
        return self

    def __exit__(self, *exc):
        self.server.shutdown()
        self.server.server_close()


def smoke(base):
    env = {**os.environ, "SMOKE_TRIES": "2", "SMOKE_DELAY": "0"}
    return subprocess.run([str(SCRIPT), base], capture_output=True, text=True, env=env, timeout=60)


class SmokeProdTest(unittest.TestCase):
    def test_passes_when_every_check_passes(self):
        with StubServer({}) as stub:
            result = smoke(stub.base)
        self.assertEqual(0, result.returncode, result.stdout)
        self.assertIn("smoke-prod passed", result.stdout)
        self.assertTrue(all(method == "GET" for method, _ in stub.requests))

    def test_names_the_health_check_that_fails(self):
        with StubServer({"/health": (404, None, "")}) as stub:
            result = smoke(stub.base)
        self.assertNotEqual(0, result.returncode)
        self.assertIn("FAIL GET /health: answered 404", result.stdout)
        self.assertIn("make deploy TAG=", result.stdout)

    def test_fails_when_login_stays_on_the_app(self):
        with StubServer({}) as stub:
            stub.routes["/login"] = (302, stub.base + "/elsewhere", "")
            result = smoke(stub.base)
        self.assertNotEqual(0, result.returncode)
        self.assertIn("FAIL GET /login redirects to the accounts sign-in", result.stdout)

    def test_fails_on_a_server_error_at_the_root(self):
        with StubServer({"/": (500, None, "")}) as stub:
            result = smoke(stub.base)
        self.assertNotEqual(0, result.returncode)
        self.assertIn("FAIL GET / redirects to /login: answered 500", result.stdout)

    def test_fails_when_an_entry_asset_is_missing(self):
        with StubServer({"/build/app.css": (404, None, "")}) as stub:
            result = smoke(stub.base)
        self.assertNotEqual(0, result.returncode)
        self.assertIn("/build/app.css answered 404", result.stdout)

    def test_retries_until_the_container_is_up(self):
        with StubServer({"/health": (503, None, "")}) as stub:
            result = smoke(stub.base)
            self.assertEqual(2, sum(path == "/health" for _, path in stub.requests))
        self.assertNotEqual(0, result.returncode)


if __name__ == "__main__":
    unittest.main()
