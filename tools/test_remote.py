import io
from pathlib import Path
import os
import subprocess
import tempfile
import threading
import unittest
from unittest.mock import patch
from http.server import BaseHTTPRequestHandler, HTTPServer
import ssl

from assistant_server import query
from remote import SFTP, S3, WebDAV, fetch, send


class Bucket:
    corrupt = False

    def put_object(self, **args):
        assert args["IfNoneMatch"] == "*"
        self.key = args["Key"]
        self.payload = args["Body"].read()

    def get_object(self, **args):
        assert args["Key"] == self.key
        payload = self.payload if not self.corrupt else self.payload[:-1] + b"!"
        return {"Body": io.BytesIO(payload), "ContentLength": len(payload)}


class Collection(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def do_PUT(self):
        if self.headers.get("If-None-Match") != "*" or not self.path.startswith("/private/"):
            self.send_error(403)
            return
        self.server.files[self.path] = self.rfile.read(int(self.headers["Content-Length"]))
        self.send_response(201)
        self.end_headers()

    def do_GET(self):
        payload = self.server.files[self.path]
        self.send_response(200)
        self.send_header("Content-Length", str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)


class RemoteTest(unittest.TestCase):
    def setUp(self):
        root = tempfile.TemporaryDirectory()
        self.addCleanup(root.cleanup)
        self.dir = Path(root.name)
        self.source = self.dir / "copy.ssx"
        self.source.write_bytes(b"SSX1\r\n" + b"x" * 2000)

    def test_s3(self):
        bucket = Bucket()
        store = S3({"bucket": "lab", "prefix": "test"}, bucket)
        verified = send(store, self.source)
        bucket.corrupt = True
        with self.assertRaises(ValueError):
            fetch(store, verified, self.dir / "rejected")
        self.assertFalse((self.dir / "rejected").exists())
        with self.assertRaises(ValueError):
            send(store, self.source)

    def test_sftp(self):
        pin = self.dir / "known_hosts"
        config = dict(host="example.test", user="test", directory="/private", known_hosts=str(pin))
        with self.assertRaises(ValueError):
            SFTP(config)
        pin.write_text("fixture")
        def fake(args, input, cwd, **options):
            self.assertIn("-oStrictHostKeyChecking=yes", args)
            self.assertIn("-oUserKnownHostsFile=" + str(pin), args)
            if input.startswith(b"put "):
                self.payload = (Path(cwd) / "upload").read_bytes()
            else:
                (Path(cwd) / "fetched").write_bytes(self.payload)
        self.assertEqual(send(SFTP(config, fake), self.source)["bytes"], 2006)

    def test_dav(self):
        cert, key = self.dir / "cert", self.dir / "key"
        subprocess.run(["openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-days", "1",
                        "-keyout", str(key), "-out", str(cert), "-subj", "/CN=localhost",
                        "-addext", "subjectAltName=IP:127.0.0.1"], check=True, capture_output=True)
        tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        tls.load_cert_chain(cert, key)
        with HTTPServer(("127.0.0.1", 0), Collection) as server:
            server.socket = tls.wrap_socket(server.socket, server_side=True)
            server.files = {}
            thread = threading.Thread(target=server.serve_forever, daemon=True)
            thread.start()
            try:
                with patch.dict(os.environ, SITESKIFF_DAV_USER="test", SITESKIFF_DAV_PASSWORD="test"):
                    dav = WebDAV(dict(endpoint=f"https://127.0.0.1:{server.server_port}/private", ca_file=str(cert)))
                    record = send(dav, self.source)
                    fetch(dav, record, self.dir / "download")
                    self.assertEqual(self.source.read_bytes(), (self.dir / "download").read_bytes())
            finally:
                server.shutdown()
                thread.join()

    def test_requirements_redaction(self):
        def fake(args, **kw):
            self.assertEqual(args[-1], "doctor")
            return subprocess.CompletedProcess(args, 0, b'{"checks":{"drive":{"passed":false,"key":"hidden"},"portable":{"passed":true},"arbitrary":{"passed":true}}}')
        self.assertEqual(query(self.dir, 1, "requirements", fake), {"drive":False, "portable":True})

    def test_read_only(self):
        def fake(args, **kw):
            self.assertEqual(args[-1], "status")
            return subprocess.CompletedProcess(args, 0, b'{"phase":"ready","secret":"hidden","id":7}')
        self.assertEqual(query(self.dir, 1, "progress", fake), {"phase": "ready"})


if __name__ == "__main__":
    unittest.main()
