"""Exercise the bundled Requests cURL transport on loopback, with synthetic data only."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from tempfile import TemporaryDirectory
from threading import Thread
from urllib.parse import parse_qs
import json
import ssl
import subprocess
import sys
import time


class Peer(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def do_POST(self):
        fields = parse_qs(self.rfile.read(int(self.headers['Content-Length'])).decode())
        if self.path != '/wp-admin/admin-ajax.php' or fields.get('action') != ['siteskiff_peer']:
            self.send_error(400)
            return
        part = int(fields['part'][0])
        status = int(fields.get('status', [200])[0])
        if part == 0:
            time.sleep(0.1)
        body = json.dumps(dict(success=True, data=dict(part=part))).encode()
        if part == 4:
            body += b' ' * 1450100
        self.send_response(status)
        if status == 302:
            self.send_header('Location', 'https://peer.test/no-follow')
        if part == 5:
            self.send_header('Content-Encoding', 'gzip')
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        try:
            self.wfile.write(body)
        except (ConnectionResetError, BrokenPipeError):
            pass  # The bounded reader can stop during the oversized fixture.


def main(wordpress):
    with TemporaryDirectory() as temp, ThreadingHTTPServer(('127.0.0.1', 0), Peer) as server:
        ca = Path(temp, 'fixture/certificates/ca-bundle.crt')
        ca.parent.mkdir(parents=True)
        key = Path(temp, 'peer.key')
        subprocess.run(['openssl', 'req', '-nodes', '-x509', '-newkey', 'rsa:2048', '-keyout', key,
                        '-out', ca, '-days', '1', '-subj', '/CN=peer.test', '-addext',
                        'subjectAltName=DNS:peer.test'], check=True, capture_output=True)
        context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        context.load_cert_chain(ca, key)
        server.socket = context.wrap_socket(server.socket, server_side=True)
        worker = Thread(target=server.serve_forever, daemon=True)
        worker.start()
        try:
            subprocess.run(['php', Path(__file__).with_suffix('.php'), wordpress, temp,
                            str(server.server_port)], check=True, timeout=45)
        finally:
            server.shutdown()
            worker.join()


if __name__ == '__main__':
    main(sys.argv[1])
