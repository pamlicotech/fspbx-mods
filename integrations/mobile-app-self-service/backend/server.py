#!/usr/bin/python3

import json
import os
import re
import socketserver
import struct
import subprocess
import pwd

FSPBX_DIR = os.environ.get(
    "FSPBX_DIR", "/var/www/fspbx"
)

SOCKET = "/run/fspbx-mobile-app/backend.sock"
EXPECTED_UID = pwd.getpwnam("www-data").pw_uid

class Handler(socketserver.StreamRequestHandler):

    def handle(self):
        self.request.settimeout(100)

        try:
            credentials = self.request.getsockopt(
                1, 17, struct.calcsize("3i")
            )

            pid, uid, gid = struct.unpack("3i", credentials)

            if uid != EXPECTED_UID:
                return

            raw = self.rfile.readline(4097)

            if not raw or len(raw) > 4096:
                raise ValueError("Invalid request")

            data = json.loads(raw)

            action = data.get("action", "")
            domain = data.get("domain", "")
            caller = data.get("caller", "")
            target = data.get("target", "")
            payload = data.get("input", "")

            if action not in ("status", "reset", "request"):
                raise ValueError("Invalid action")

            if not re.fullmatch(
                r"[a-fA-F0-9]{8}-[a-fA-F0-9]{4}-"
                r"[a-fA-F0-9]{4}-[a-fA-F0-9]{4}-"
                r"[a-fA-F0-9]{12}", domain
            ):
                raise ValueError("Invalid domain")

            for extension in (caller, target):
                if not re.fullmatch(r"[0-9]{1,12}", extension):
                    raise ValueError("Invalid extension")

            if not isinstance(payload, str) or len(payload) > 128:
                raise ValueError("Invalid input")

            result = subprocess.run(
                [
                    "/usr/bin/php",
                    os.path.join(FSPBX_DIR, "artisan"),
                    "mobile-app:menu",
                    action,
                    domain,
                    caller,
                    target
                ],
                input=(payload + "\n").encode(),
                stdout=subprocess.PIPE,
                stderr=subprocess.DEVNULL,
                cwd=FSPBX_DIR,
                timeout=90
            )

            response = json.loads(result.stdout)

            if not isinstance(response, dict):
                raise ValueError("Invalid backend response")

        except Exception:
            response = {"status": "internal_error"}

        self.wfile.write(
            (json.dumps(response) + "\n").encode()
        )


class Server(socketserver.UnixStreamServer):
    request_queue_size = 16


if os.path.exists(SOCKET):
    os.unlink(SOCKET)

with Server(SOCKET, Handler) as server:
    os.chmod(SOCKET, 0o600)
    server.serve_forever()
