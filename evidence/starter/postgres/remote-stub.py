"""Loopback fault injector. Record counts only, never request contents."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import time

counts = {}


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def do_POST(self):
        self.rfile.read(int(self.headers["Content-Length"]))
        n = counts[self.path] = counts.get(self.path, 0) + 1
        print(self.path, n, flush=True)
        if self.path == "/slow":
            time.sleep(1)
        status = {
            "/recover": [429, 503, 204][min(n-1, 2)],
            "/down": 503 if n <= 3 else 204,
            "/unsafe": 503,
            "/invalid": 422,
            "/later": 429,
        }.get(self.path, 204)
        self.send_response(status)
        if self.path == "/later":
            self.send_header("Retry-After", "2")
        self.end_headers()


with ThreadingHTTPServer(("127.0.0.1", 0), Handler) as server:
    print(server.server_port, flush=True)
    server.serve_forever()
