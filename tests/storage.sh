#!/usr/bin/env bash
# Local disposable endpoints only. No host account settings or outside buckets are changed.
set -euo pipefail
umask 077
work=$(mktemp -d "$HOME/ssk-XXXXXXXX")
name="ssk-storage-$(openssl rand -hex 6)"
server=
cleanup() {
  if test -n "$server"; then kill "$server" || true; wait "$server" || true; fi
  if test "$1" = s3; then docker rm -f "$name" >/dev/null 2>&1 || true; fi
  if test -s "$work/log"; then
    grep -E 'refused|bad ownership|not allowed|Failed|fatal|Permission denied|not permitted|invalid user|error:' "$work/log" | cut -c1-125 || true
  fi
  rm -rf "$work"
}
case "$1" in
sftp)
  trap 'cleanup sftp' EXIT
  mkdir "$work/collection"
  ssh-keygen -q -t ed25519 -N '' -f "$work/host"
  ssh-keygen -q -t ed25519 -N '' -f "$work/reader"
  port=$(python3 -c 'import socket;s=socket.socket();s.bind(("127.0.0.1",0));print(s.getsockname()[1])')
  echo "[127.0.0.1]:$port $(cat "$work/host.pub")" >"$work/pinned"
  cat >"$work/sshd_config" <<CONF
ListenAddress 127.0.0.1
Port $port
HostKey $work/host
AuthorizedKeysFile $work/reader.pub
PasswordAuthentication no
KbdInteractiveAuthentication no
AuthenticationMethods publickey
LogLevel VERBOSE
AllowUsers $(id -un)
PermitRootLogin no
DisableForwarding yes
PidFile $work/server.pid
Subsystem sftp internal-sftp
ForceCommand internal-sftp
CONF
  /usr/sbin/sshd -D -e -f "$work/sshd_config" >"$work/log" 2>&1 &
  server=$!
  sleep 1
  kill -0 "$server" || { tail -5 "$work/log";exit 1; }
  printf '{"type":"sftp","user":"%s","host":"127.0.0.1","port":%s,"directory":"%s/collection","known_hosts":"%s/pinned","identity_file":"%s/reader"}' "$(id -un)" "$port" "$work" "$work" "$work" >"$work/config"
  ;;
s3)
  test "$GITHUB_ACTIONS" = true
  trap 'cleanup s3' EXIT
  mkdir "$work/certs"
  openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=localhost' -addext 'subjectAltName=IP:127.0.0.1' -keyout "$work/certs/private.key" -out "$work/certs/public.crt" 2>/dev/null
  export MINIO_ROOT_USER=fixture_operator
  MINIO_ROOT_PASSWORD=$(openssl rand -hex 32)
  export MINIO_ROOT_PASSWORD
  export AWS_ACCESS_KEY_ID="$MINIO_ROOT_USER" AWS_SECRET_ACCESS_KEY="$MINIO_ROOT_PASSWORD" AWS_DEFAULT_REGION=us-east-1
  # Public upstream distribution. Fall back to the matching pinned source tree.
  image=quay.io/minio/minio:RELEASE.2025-04-22T22-12-26Z
  if docker pull "$image" >"$work/pull.log" 2>&1; then
    docker run -d --name "$name" --user "$(id -u):$(id -g)" -p 127.0.0.1:19900:9000 \
      -e MINIO_ROOT_USER -e MINIO_ROOT_PASSWORD -v "$work/certs:/certs:ro" \
      "$image" server --certs-dir /certs /tmp/bucket >/dev/null
  else
    echo "Building pinned object server from source"
    ref=0d7408fc9969caf07de6a8c3a84f9fbb10a6739e
    git init -q "$work/source"
    git -C "$work/source" fetch -q --depth=1 https://github.com/minio/minio.git "$ref"
    git -C "$work/source" checkout -q --detach "$ref"
    test "$(git -C "$work/source" rev-parse HEAD)" = "$ref"
    (cd "$work/source" && go build -o "$work/minio" .)
    "$work/minio" server --address 127.0.0.1:19900 --console-address 127.0.0.1:19901 --certs-dir "$work/certs" "$work/bucket" >"$work/object.log" 2>&1 &
    server=$!
  fi
  export ENDPOINT=https://127.0.0.1:19900
  export CERT="$work/certs/public.crt"
  curl --retry 10 --retry-connrefused --retry-delay 1 --cacert "$CERT" -fsS "$ENDPOINT/minio/health/ready"
  python3 -c 'import os,boto3;boto3.client("s3",endpoint_url=os.environ["ENDPOINT"],verify=os.environ["CERT"]).create_bucket(Bucket="fixture")'
  printf '{"type":"s3","endpoint":"%s","ca_file":"%s","bucket":"fixture","region":"us-east-1","prefix":"private"}' "$ENDPOINT" "$CERT" >"$work/config"
  ;;
*) exit 2 ;;
esac
python3 -m zipfile -c "$work/in.zip" siteskiff
php tools/ssx.php keygen "$work/recovery" >"$work/public"
php tools/ssx.php seal "$work/public" "$work/in.zip" "$work/sealed"
remote() { python3 -B tools/remote.py "$@"; }
remote send "$work/config" "$work/sealed" "$work/receipt"
remote audit "$work/config" "$work/receipt"
remote fetch "$work/config" "$work/restored" "$work/receipt"
php tools/ssx.php open "$work/recovery" "$work/restored" "$work/out.zip"
cmp "$work/in.zip" "$work/out.zip"
if test "$1" = sftp; then
  echo '[127.0.0.1]:'"$port $(cat "$work/reader.pub")" >"$work/pinned"
  if remote audit "$work/config" "$work/receipt" 2>/dev/null;then exit 4;fi
  echo "[127.0.0.1]:$port $(cat "$work/host.pub")" >"$work/pinned"
  printf 'changed' >> "$work"/collection/*.ssx
  if remote fetch "$work/config" "$work/bad" "$work/receipt" 2>/dev/null;then exit 5;fi
  test ! -e "$work/bad"
else
  PYTHONPATH=tools python3 -B - "$work" <<'PY'
from pathlib import Path
from remote import S3
from botocore.exceptions import ClientError
import sys,json
d=Path(sys.argv[1])
store=S3(json.loads((d/'config').read_text()))
try:
    store.put(json.loads((d/'receipt').read_text())['name'], d/'sealed')
except ClientError as exc:
    assert exc.response['ResponseMetadata']['HTTPStatusCode']==412
else:
    raise AssertionError('overwrite accepted')
PY
fi
echo "$1 readback, recovery and refusal checks passed"
