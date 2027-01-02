#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")/../.."

tmp=$(mktemp -d)
SERVER_PID=""
PORT=18790
cleanup() {
  if [[ -n ${SERVER_PID:-} ]]; then
    kill "$SERVER_PID" 2>/dev/null || true
    wait "$SERVER_PID" 2>/dev/null || true
  fi
  rm -rf "$tmp"
}
trap cleanup EXIT

TOKEN='abcdefghijklmnopqrstuvwxyz123456'
mkdir -p "$tmp/bin" "$tmp/state" "$tmp/tmp"
printf '%s\n' "$TOKEN" > "$tmp/token"
chmod 600 "$tmp/token"

cat > "$tmp/server.py" <<'PY'
import pathlib
import sys
from http.server import BaseHTTPRequestHandler, HTTPServer

port = int(sys.argv[1])
out = pathlib.Path(sys.argv[2])
codes = [int(x) for x in sys.argv[3].split(',')]
out.mkdir(parents=True, exist_ok=True)

class Handler(BaseHTTPRequestHandler):
    def do_POST(self):
        length = int(self.headers.get('Content-Length', '0') or 0)
        body = self.rfile.read(length)
        count_file = out / 'count'
        count = int(count_file.read_text()) + 1 if count_file.exists() else 1
        count_file.write_text(str(count))
        (out / 'path.txt').write_text(self.path)
        (out / 'headers.txt').write_text(
            '\n'.join(f'{k}: {v}' for k, v in self.headers.items()) + '\n'
        )
        (out / 'body.json').write_bytes(body)
        code = codes[min(count - 1, len(codes) - 1)]
        self.send_response(code)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', '0')
        self.end_headers()

    def log_message(self, *args):
        pass

server = HTTPServer(('127.0.0.1', port), Handler)
(out / 'ready').write_text('ready')
server.serve_forever()
PY

start_server() {
  local code=${1:-202}
  PORT=$((PORT + 1))
  REQ_DIR="$tmp/req-$PORT"
  mkdir -p "$REQ_DIR"
  python3 "$tmp/server.py" "$PORT" "$REQ_DIR" "$code" &
  SERVER_PID=$!
  for _ in $(seq 1 50); do
    [[ -f "$REQ_DIR/ready" ]] && return 0
    sleep 0.1
  done
  echo "inventory_test: mock server did not start" >&2
  return 1
}

stop_server() {
  if [[ -n ${SERVER_PID:-} ]]; then
    kill "$SERVER_PID" 2>/dev/null || true
    wait "$SERVER_PID" 2>/dev/null || true
    SERVER_PID=""
  fi
}

make_config() {
  local file=${1-} api_url=${2-} inventory_url=${3:-} max=${4:-10} enabled=${5:-1}
  cat > "$file" <<EOF
PANEL="none"
STATE_DIR="$tmp/state"
API_URL="$api_url"
SERVER_TOKEN_FILE="$tmp/token"
ALLOW_INSECURE_HTTP=1
ENABLE_VULNERABILITY_INVENTORY=$enabled
INVENTORY_URL="$inventory_url"
INVENTORY_MAX_PACKAGES=$max
INVENTORY_TIMEOUT=10
EOF
  chmod 600 "$file"
}

cat > "$tmp/bin/rpm" <<'EOF'
#!/bin/bash
if [[ ${1-} == "-qa" ]]; then
  printf 'openssl\t1\t3.0.1\t40.el9\tx86_64\n'
  printf 'zlib\t0\t1.2.13\t2.el9\tx86_64\n'
  printf 'bash\t(none)\t5.1.8\t4.el9\tx86_64\n'
  exit 0
fi
exit 1
EOF
cat > "$tmp/bin/dpkg-query" <<'EOF'
#!/bin/bash
printf 'ii \tlibssl3\t3.0.2-0ubuntu1.15\tamd64\topenssl\t3.0.2-0ubuntu1.15\n'
printf 'ii \tbash\t5.2-2ubuntu1\tamd64\tbash\t5.2-2ubuntu1\n'
printf 'rc \told-removed\t1.0-1\tamd64\told-removed\t1.0-1\n'
exit 0
EOF
cat > "$tmp/bin/uname" <<'EOF'
#!/bin/bash
if [[ ${1-} == "-m" ]]; then
  printf 'x86_64\n'
  exit 0
fi
exit 0
EOF
chmod +x "$tmp/bin"/*

cat > "$tmp/os-rpm" <<'EOF'
ID="almalinux"
ID_LIKE="rhel centos fedora"
VERSION_ID="9.4"
VERSION_CODENAME=""
PRETTY_NAME="AlmaLinux 9.4 (Seafoam Ocelot)"
EOF
cat > "$tmp/os-deb" <<'EOF'
ID=ubuntu
ID_LIKE=debian
VERSION_ID="22.04"
VERSION_CODENAME=jammy
PRETTY_NAME="Ubuntu 22.04.5 LTS"
EOF

# RPM inventory: source keys are null, epoch 0/(none) is omitted, epoch 1 is
# kept, packages are sorted, and the inventory URL is derived from API_URL.
start_server 202
make_config "$tmp/rpm.conf" "http://127.0.0.1:$PORT/api/v1/ingest"
OS_RELEASE_FILE="$tmp/os-rpm" PATH="$tmp/bin:$PATH" TMPDIR="$tmp/tmp" \
  agent/inventory.sh --config "$tmp/rpm.conf" > "$tmp/out" 2> "$tmp/err"
[[ "$(cat "$REQ_DIR/path.txt")" == "/api/v1/inventory" ]] || exit 1
grep -qi "^Authorization: Bearer $TOKEN$" "$REQ_DIR/headers.txt" || exit 1
grep -qi '^Content-Type: application/json$' "$REQ_DIR/headers.txt" || exit 1
grep -qi '^User-Agent: noc-agent/0.1.3$' "$REQ_DIR/headers.txt" || exit 1
grep -qi '^X-Noc-Agent-Version: 0\.1\.3$' "$REQ_DIR/headers.txt" || exit 1
python3 - "$REQ_DIR/body.json" <<'PY'
import json
import re
import sys

data = json.load(open(sys.argv[1]))
assert data['schema'] == 1
assert re.fullmatch(r'\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z', data['collected_at'])
assert data['system']['os_id'] == 'almalinux'
assert data['system']['os_version'] == '9.4'
assert data['system']['arch'] == 'x86_64'
assert data['system']['package_manager'] == 'rpm'
packages = data['packages']
assert [p['name'] for p in packages] == ['bash', 'openssl', 'zlib']
assert packages[0]['version'] == '5.1.8-4.el9'
assert packages[1]['version'] == '1:3.0.1-40.el9'
assert packages[2]['version'] == '1.2.13-2.el9'
assert packages[0]['source_name'] is None
assert packages[0]['source_version'] is None
PY
! grep -Fq "$TOKEN" "$tmp/out" "$tmp/err" || exit 1
stop_server

# Debian/Ubuntu inventory: source package/version come from dpkg-query and an
# explicit INVENTORY_URL is used unchanged.
start_server 202
make_config "$tmp/deb.conf" "http://127.0.0.1:9999/api/v1/ingest" \
  "http://127.0.0.1:$PORT/path/custom"
OS_RELEASE_FILE="$tmp/os-deb" PATH="$tmp/bin:$PATH" TMPDIR="$tmp/tmp" \
  agent/inventory.sh --config "$tmp/deb.conf" > "$tmp/out" 2> "$tmp/err"
[[ "$(cat "$REQ_DIR/path.txt")" == "/path/custom" ]] || exit 1
python3 - "$REQ_DIR/body.json" <<'PY'
import json
import sys

data = json.load(open(sys.argv[1]))
assert data['system']['os_id'] == 'ubuntu'
assert data['system']['os_codename'] == 'jammy'
assert data['system']['package_manager'] == 'dpkg'
packages = data['packages']
assert [p['name'] for p in packages] == ['bash', 'libssl3']
assert packages[1]['version'] == '3.0.2-0ubuntu1.15'
assert packages[1]['source_name'] == 'openssl'
assert packages[1]['source_version'] == '3.0.2-0ubuntu1.15'
PY
stop_server

# Over-limit inventory must not be posted.
start_server 202
make_config "$tmp/limit.conf" "http://127.0.0.1:$PORT/api/v1/ingest" "" 2
rc=0
OS_RELEASE_FILE="$tmp/os-rpm" PATH="$tmp/bin:$PATH" TMPDIR="$tmp/tmp" \
  agent/inventory.sh --config "$tmp/limit.conf" > "$tmp/out" 2> "$tmp/err" || rc=$?
[[ "$rc" -ne 0 ]] || exit 1
[[ ! -f "$REQ_DIR/count" ]] || exit 1
! grep -Fq "$TOKEN" "$tmp/out" "$tmp/err" || exit 1
stop_server

# A 4xx response is a failure and is not retried.
start_server 400
make_config "$tmp/error.conf" "http://127.0.0.1:$PORT/api/v1/ingest"
rc=0
OS_RELEASE_FILE="$tmp/os-rpm" PATH="$tmp/bin:$PATH" TMPDIR="$tmp/tmp" \
  agent/inventory.sh --config "$tmp/error.conf" > "$tmp/out" 2> "$tmp/err" || rc=$?
[[ "$rc" -ne 0 ]] || exit 1
[[ "$(cat "$REQ_DIR/count")" == "1" ]] || exit 1
! grep -Fq "$TOKEN" "$tmp/out" "$tmp/err" || exit 1
stop_server

# A 429 response is retried, unlike other 4xx responses.
start_server 429,202
make_config "$tmp/retry.conf" "http://127.0.0.1:$PORT/api/v1/ingest"
rc=0
OS_RELEASE_FILE="$tmp/os-rpm" PATH="$tmp/bin:$PATH" TMPDIR="$tmp/tmp" \
  agent/inventory.sh --config "$tmp/retry.conf" > "$tmp/out" 2> "$tmp/err" || rc=$?
[[ "$rc" -eq 0 ]] || exit 1
[[ "$(cat "$REQ_DIR/count")" == "2" ]] || exit 1
! grep -Fq "$TOKEN" "$tmp/out" "$tmp/err" || exit 1
stop_server

echo "inventory_test: PASS"
