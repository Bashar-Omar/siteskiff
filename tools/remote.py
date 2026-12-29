"""Operator-run delivery of sealed SiteSkiff copies to independent storage providers."""
import argparse
import base64
import hashlib
import http.client
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import ssl
import subprocess
import tempfile
from urllib.parse import urlsplit


def check(condition):
    if not condition:
        raise ValueError("Destination configuration or receipt rejected")


def remote_name(name):
    check(isinstance(name, str) and re.fullmatch(r"siteskiff-[a-f0-9]{32}\.ssx", name))
    return name


def prefix(value):
    check(isinstance(value, str) and re.fullmatch(r"[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*", value))
    return value


def receipt(path):
    check(not path.is_symlink() and path.is_file())
    with path.open("rb") as source:
        check(source.read(6) == b"SSX1\r\n" and path.stat().st_size >= 132)
        source.seek(0)
        h = hashlib.sha256()
        for block in iter(lambda: source.read(1048576), b""):
            h.update(block)
        return {"bytes": source.tell(), "sha256": h.hexdigest()}


def https(url):
    parsed = urlsplit(url)
    check(parsed.scheme == "https" and parsed.hostname and not parsed.username
          and not parsed.password and not parsed.query and not parsed.fragment)
    return parsed


class WebDAV:
    def __init__(self, config):
        self.url = https(config["endpoint"])
        self.collection = "/" + prefix(self.url.path.strip("/")) + "/"
        self.tls = ssl.create_default_context(cafile=config.get("ca_file"))
        # Secrets stay outside the inventory and process arguments.
        user = os.environ["SITESKIFF_DAV_USER"]
        password = os.environ["SITESKIFF_DAV_PASSWORD"]
        check(user and ":" not in user and password)
        self.auth = "Basic " + base64.b64encode((user + ":" + password).encode()).decode()

    def put(self, name, path):
        self._request("PUT", name, path, path.stat().st_size)

    def get(self, name, path, size):
        self._request("GET", name, path, size)

    def _request(self, method, name, path, size):
        conn = http.client.HTTPSConnection(self.url.hostname, self.url.port, context=self.tls, timeout=45)
        headers = {"Authorization": self.auth, "Accept-Encoding": "identity"}
        try:
            resource = self.collection + remote_name(name)
            if method == "PUT":
                headers.update({"If-None-Match": "*", "Content-Type": "application/octet-stream",
                                "Content-Length": str(size)})
                with path.open("rb") as source:
                    conn.request(method, resource, source, headers)
                check(conn.getresponse().status in (200, 201, 204))
            else:
                conn.request("GET", resource, headers=headers)
                result = conn.getresponse()
                check(result.status == 200)
                bounded_copy(result, path, size)
        finally:
            conn.close()


def bounded_copy(stream, path, size):
    with path.open("xb") as target:
        remaining = size
        while remaining:
            piece = stream.read(min(1048576, remaining))
            check(piece and len(piece) <= remaining)
            target.write(piece)
            remaining -= len(piece)
        check(not stream.read(1))
        target.flush()
        os.fsync(target.fileno())


class S3:
    """Boto3 credential chain, HTTPS only, conditional single-object PUT."""
    def __init__(self, config, client=None):
        endpoint = config.get("endpoint")
        if endpoint:
            check(https(endpoint).path in ("", "/"))
        self.bucket = config["bucket"]
        check(re.fullmatch(r"[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]", self.bucket))
        self.folder = prefix(config["prefix"]) + "/"
        if client is None:
            import boto3
            verify = True
            if "ca_file" in config:
                ca = Path(config["ca_file"])
                check(ca.is_absolute() and ca.is_file() and not ca.is_symlink())
                verify = str(ca)
            client = boto3.client("s3", endpoint_url=endpoint, region_name=config.get("region"),
                                  use_ssl=True, verify=verify)
            https(client.meta.endpoint_url)
        self.client = client

    def put(self, name, path):
        check(path.stat().st_size <= 5_000_000_000)
        with path.open("rb") as fp:
            self.client.put_object(Bucket=self.bucket, Key=self.folder + remote_name(name),
                                   Body=fp, ContentLength=path.stat().st_size, IfNoneMatch="*")

    def get(self, name, path, size):
        reply = self.client.get_object(Bucket=self.bucket, Key=self.folder + remote_name(name))
        try:
            check(reply["ContentLength"] == size)
            bounded_copy(reply["Body"], path, size)
        finally:
            reply["Body"].close()


class SFTP:
    """OpenSSH batch mode. Only operator-pinned known_hosts entries are accepted."""
    def __init__(self, config, run=subprocess.run):
        self.run = run
        host, user = config["host"], config["user"]
        check(re.fullmatch(r"[a-zA-Z0-9][a-zA-Z0-9.-]*", host))
        check(re.fullmatch(r"[a-zA-Z0-9_][a-zA-Z0-9_-]*", user))
        self.folder = "/" + prefix(config["directory"].strip("/")) + "/"
        known = Path(config["known_hosts"])
        check(known.is_absolute() and known.is_file() and not known.is_symlink()
              and known.stat().st_size > 0 and re.fullmatch(r"/[a-zA-Z0-9._/-]+", str(known)))
        port = int(config.get("port", 22))
        check(1 <= port <= 65535)
        self.args = ["sftp", "-F", "/dev/null", "-b", "-", "-oBatchMode=yes",
                     "-oStrictHostKeyChecking=yes", "-oUserKnownHostsFile=" + str(known),
                     "-oGlobalKnownHostsFile=/dev/null", "-oUpdateHostKeys=no",
                     "-oVerifyHostKeyDNS=no", "-oConnectTimeout=15", "-P", str(port), user + "@" + host]

        if "identity_file" in config:
            key = Path(config["identity_file"])
            check(key.is_absolute() and key.is_file() and not key.is_symlink()
                  and key.stat().st_mode & 0o077 == 0 and key.stat().st_uid == os.geteuid())
            self.args[-1:-1] = ["-oIdentitiesOnly=yes", "-i", str(key)]

    def _batch(self, command, work):
        self.run(self.args, input=command.encode("ascii"), cwd=work, check=True, timeout=1800,
                 stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

    def put(self, name, path):
        with tempfile.TemporaryDirectory() as work:
            shutil.copyfile(path, Path(work) / "upload")
            self._batch("put upload " + self.folder + remote_name(name) + "\n", work)

    def get(self, name, path, size):
        check(not path.exists())
        with tempfile.TemporaryDirectory(dir=path.parent) as work:
            self._batch("get " + self.folder + remote_name(name) + " fetched\n", work)
            file = Path(work) / "fetched"
            check(file.is_file() and not file.is_symlink() and file.stat().st_size == size)
            os.link(file, path)


def send(destination, path):
    expected = receipt(path)
    name = "siteskiff-" + secrets.token_hex(16) + ".ssx"
    destination.put(name, path)
    with tempfile.TemporaryDirectory() as work:
        copy = Path(work) / "readback"
        destination.get(name, copy, expected["bytes"])
        check(receipt(copy) == expected)
    return dict(expected, name=name)


def audit(destination, record):
    # Exercise the full authenticated download and digest check without retaining the bytes.
    with tempfile.TemporaryDirectory() as work:
        fetch(destination, record, Path(work) / "check.ssx")


def fetch(destination, record, output):
    check(type(record["bytes"]) is int and 132 <= record["bytes"] <= 68719476736)
    check(not output.exists() and not output.is_symlink())
    with tempfile.TemporaryDirectory(dir=output.parent) as work:
        temp = Path(work) / "verified"
        destination.get(remote_name(record["name"]), temp, record["bytes"])
        check(receipt(temp) == {k: record[k] for k in ("bytes", "sha256")})
        os.link(temp, output)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation", choices=("send", "fetch", "audit"))
    parser.add_argument("config", type=Path)
    parser.add_argument("archive", type=Path, nargs="?")
    parser.add_argument("receipt", type=Path)
    args = parser.parse_args()
    os.umask(0o077)
    try:
        cfg = json.loads(args.config.read_text())
        provider = {"sftp": SFTP, "s3": S3, "webdav": WebDAV}[cfg["type"]](cfg)
        check((args.operation == "audit") == (args.archive is None))
        if args.operation == "audit":
            audit(provider, json.loads(args.receipt.read_text()))
        elif args.operation == "send":
            check(not args.receipt.exists() and not args.receipt.is_symlink())
            delivered = send(provider, args.archive)
            with args.receipt.open("x") as out:
                json.dump(delivered, out)
        else:
            fetch(provider, json.loads(args.receipt.read_text()), args.archive)
        print(json.dumps({"status": "verified", "provider": cfg["type"]}))
    except Exception:
        parser.exit(1, "Delivery unconfirmed. Check credentials, host identity, storage and receipt.\n")


if __name__ == "__main__":
    main()
