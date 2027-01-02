#!/bin/bash
# NOC monitoring agent package inventory collector.
#
# Reads the agent config and token, collects installed OS packages (RPM or
# dpkg), and posts a schema-v1 inventory JSON document to the panel. The
# inventory payload is intentionally separate from the 64 KiB metric sample
# so a large package list cannot affect normal ingest.
#
# Usage: inventory.sh [--config PATH] [--help]
#
# The script is read-only on the host: it only queries the package database
# and reads the token file. It never writes the token or payload to logs.

set -u
export LC_ALL=C

SELF_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "$SELF_DIR/lib/common.sh" || exit 2
# shellcheck source=lib/json.sh
source "$SELF_DIR/lib/json.sh" || exit 2

OPT_CONFIG="/etc/noc-agent/agent.conf"
OPT_HELP=0
TMP_WORK=""
AGENT_VERSION="0.1.3"

usage() {
  cat <<'EOF'
Usage: inventory.sh [options]

Options:
  --config PATH   Config file (default /etc/noc-agent/agent.conf)
  --help          Show this help and exit
EOF
}

cleanup() {
  if [[ -n $TMP_WORK ]]; then
    rm -rf -- "$TMP_WORK"
  fi
  return 0
}
trap cleanup EXIT

parse_args() {
  while (($#)); do
    case ${1-} in
      --config)
        if [[ -z ${2-} ]]; then _err "inventory: --config requires a path"; return 1; fi
        OPT_CONFIG=$2; shift 2 ;;
      --help|-h) OPT_HELP=1; shift ;;
      *) _err "inventory: unknown option: ${1-}"; usage >&2; return 1 ;;
    esac
  done
  return 0
}

# _os_release_field KEY -> print the value of KEY= from the os-release file.
_os_release_field() {
  local key=${1-} file=${OS_RELEASE_FILE:-/etc/os-release}
  local line val
  line=$(grep -m1 "^$key=" "$file" 2>/dev/null) || return 0
  val=${line#*=}
  val=${val%$'\r'}
  val=${val#\"}; val=${val%\"}
  val=${val#\'}; val=${val%\'}
  printf '%s' "$val"
}

# _json_nullable VALUE -> JSON string for non-empty, else null.
_json_nullable() {
  if [[ -n ${1-} ]]; then
    json_string "$1"
  else
    printf 'null'
  fi
}

# _package_manager -> print rpm or dpkg based on the distribution and tools.
_package_manager() {
  local os_id=$1 os_like=$2 probe
  probe="$os_id $os_like"
  case $probe in
    *ubuntu*|*debian*) printf 'dpkg'; return 0 ;;
  esac
  if command -v rpm >/dev/null 2>&1; then
    printf 'rpm'
  elif command -v dpkg-query >/dev/null 2>&1; then
    printf 'dpkg'
  else
    return 1
  fi
}

# _collect_rpm FILE -> write name, version, arch, source_name, source_version
# tab-separated rows (source fields empty) from rpm.
_collect_rpm() {
  local out=$1 raw
  raw="$TMP_WORK/rpm.raw"
  if ! rpm -qa --qf '%{NAME}\t%{EPOCHNUM}\t%{VERSION}\t%{RELEASE}\t%{ARCH}\n' > "$raw" 2>/dev/null; then
    return 1
  fi
  awk -F '\t' 'BEGIN { OFS="\t" }
    NF >= 5 && $1 != "" && $3 != "" {
      epoch = $2
      version = $3 "-" $4
      if (epoch != "" && epoch != "(none)" && epoch != "0") {
        version = epoch ":" version
      }
      print $1, version, $5, "", ""
    }' "$raw" > "$out"
}

# _collect_dpkg FILE -> write name, version, arch, source_name, source_version
# from dpkg-query; source fields fall back to the binary name/version.
_collect_dpkg() {
  local out=$1 raw
  raw="$TMP_WORK/dpkg.raw"
  if ! dpkg-query -W -f='${db:Status-Abbrev}\t${Package}\t${Version}\t${Architecture}\t${source:Package}\t${source:Version}\n' > "$raw" 2>/dev/null; then
    return 1
  fi
  awk -F '\t' 'BEGIN { OFS="\t" }
    $1 ~ /^ii/ && NF >= 4 && $2 != "" && $3 != "" {
      source_name = (NF >= 5 && $5 != "") ? $5 : $2
      source_version = (NF >= 6 && $6 != "") ? $6 : $3
      print $2, $3, $4, source_name, source_version
    }' "$raw" > "$out"
}

# _curl_quote VALUE -> VALUE escaped for a quoted curl config value.
_curl_quote() {
  local value=${1-}
  value=${value//\\/\\\\}
  value=${value//\"/\\\"}
  printf '%s' "$value"
}

# _write_payload SYSTEM_OS_ID ... PACKAGES_FILE PAYLOAD -> build schema-v1 JSON.
_write_payload() {
  local payload=$1 packages=$2
  local os_id=$3 os_like=$4 os_version=$5 os_codename=$6 os_pretty=$7 arch=$8 manager=$9
  local collected_at name version pkg_arch source_name source_version sep=''

  collected_at=$(date -u +%Y-%m-%dT%H:%M:%SZ)
  {
    printf '{"schema":1,"collected_at":%s,"system":{' "$(json_string "$collected_at")"
    printf '"os_id":%s,"os_id_like":%s,"os_version":%s,"os_codename":%s,"os_pretty_name":%s,"arch":%s,"package_manager":%s}' \
      "$(json_string "$os_id")" \
      "$(_json_nullable "$os_like")" \
      "$(json_string "$os_version")" \
      "$(_json_nullable "$os_codename")" \
      "$(_json_nullable "$os_pretty")" \
      "$(json_string "$arch")" \
      "$(json_string "$manager")"
    printf ',"packages":['
    while IFS=$'\t' read -r name version pkg_arch source_name source_version; do
      [[ -n $name ]] || continue
      printf '%s{"name":%s,"version":%s,"arch":%s,"source_name":%s,"source_version":%s}' \
        "$sep" \
        "$(json_string "$name")" \
        "$(json_string "$version")" \
        "$(_json_nullable "$pkg_arch")" \
        "$(_json_nullable "$source_name")" \
        "$(_json_nullable "$source_version")"
      sep=','
    done < "$packages"
    printf ']}'
  } > "$payload"
}

# _post_inventory PAYLOAD -> 0 on HTTP 2xx; retries 5xx/429/network; returns
# non-zero on rejection or after retries. Never prints token or body.
_post_inventory() {
  local payload=$1 cfg body err code rc attempt delay
  local -a backoff=(1 3)
  local -a args

  cfg="$TMP_WORK/curl.conf"
  body="$TMP_WORK/response.body"
  err="$TMP_WORK/response.err"
  local old_umask
  old_umask=$(umask)
  umask 077
  {
    printf 'url = "%s"\n' "$(_curl_quote "$INVENTORY_URL")"
    printf 'request = "POST"\n'
    printf 'header = "Authorization: Bearer %s"\n' "$(_curl_quote "$SERVER_TOKEN")"
    printf 'header = "Content-Type: application/json"\n'
    printf 'header = "Accept: application/json"\n'
    printf 'header = "User-Agent: noc-agent/%s"\n' "$AGENT_VERSION"
    printf 'header = "X-Noc-Agent-Version: %s"\n' "$AGENT_VERSION"
    if [[ ${ALLOW_INSECURE_HTTP:-0} == 1 && $INVENTORY_URL == http://* ]]; then
      printf 'proto = "=http,https"\n'
    else
      printf 'proto = "=https"\n'
    fi
    printf 'tlsv1.2\n'
    printf 'data-binary = "@%s"\n' "$(_curl_quote "$payload")"
    printf 'write-out = "%%{http_code}"\n'
    printf 'silent\n'
    printf 'show-error\n'
  } > "$cfg" || { umask "$old_umask"; return 1; }
  umask "$old_umask"
  chmod 600 "$cfg" 2>/dev/null || return 1

  for ((attempt = 1; attempt <= 3; attempt++)); do
    args=(--config "$cfg" --max-time "$INVENTORY_TIMEOUT" --connect-timeout "$INVENTORY_TIMEOUT"
          --output "$body" --write-out '%{http_code}')
    if [[ ${TLS_VERIFY:-1} != 1 ]]; then
      args+=(--insecure)
    fi
    code=''
    rc=0
    code=$(timeout "$((INVENTORY_TIMEOUT + 5))" curl "${args[@]}" 2>"$err") || rc=$?
    if (( rc != 0 )); then
      code='000'
    fi
    code=${code//$'\r'/}
    code=${code//$'\n'/}
    [[ $code =~ ^[0-9]{3}$ ]] || code='000'
    rm -f "$body" "$err"

    case $code in
      2??)
        return 0
        ;;
      429)
        ;;
      4??)
        _err "inventory: rejected (HTTP $code); not retrying"
        return 3
        ;;
    esac

    if (( attempt < 3 )); then
      delay=${backoff[attempt-1]}
      _err "inventory: HTTP $code on attempt $attempt; retrying in ${delay}s"
      sleep "$delay"
    else
      _err "inventory: HTTP $code on attempt $attempt; giving up"
    fi
  done
  return 3
}

main() {
  parse_args "$@" || return 1
  if (( OPT_HELP )); then
    usage
    return 0
  fi

  config_defaults
  load_config "$OPT_CONFIG" || return 1
  validate_config

  if [[ ${ENABLE_VULNERABILITY_INVENTORY:-1} != 1 ]]; then
    return 0
  fi

  if [[ -z ${INVENTORY_URL:-} ]]; then
    case ${API_URL-} in
      */api/v1/ingest)
        INVENTORY_URL="${API_URL%/api/v1/ingest}/api/v1/inventory"
        ;;
      *)
        _err "inventory: cannot derive INVENTORY_URL from API_URL"
        return 1
        ;;
    esac
  fi
  validate_api_url "$INVENTORY_URL" "${ALLOW_INSECURE_HTTP:-0}" \
    || { _err "inventory: INVENTORY_URL must be https (or allowed loopback http)"; return 1; }

  validate_token_file "$SERVER_TOKEN_FILE" || return 1

  local os_id os_like os_version os_codename os_pretty arch manager
  os_id=$(_os_release_field ID)
  os_like=$(_os_release_field ID_LIKE)
  os_version=$(_os_release_field VERSION_ID)
  os_codename=$(_os_release_field VERSION_CODENAME)
  os_pretty=$(_os_release_field PRETTY_NAME)
  arch=$(uname -m 2>/dev/null || true)
  [[ -n $os_id ]] || os_id='unknown'
  [[ -n $arch ]] || arch='unknown'

  manager=$(_package_manager "$os_id" "$os_like") \
    || { _err "inventory: neither rpm nor dpkg-query is available"; return 1; }

  TMP_WORK=$(mktemp -d "${TMPDIR:-/tmp}/noc-agent.inventory.XXXXXX") \
    || { _err "inventory: cannot create a temporary directory"; return 1; }
  local raw_packages packages payload count
  raw_packages="$TMP_WORK/packages.raw"
  packages="$TMP_WORK/packages.tsv"
  payload="$TMP_WORK/payload.json"

  if [[ $manager == rpm ]]; then
    _collect_rpm "$raw_packages" \
      || { _err "inventory: rpm query failed"; return 1; }
  else
    _collect_dpkg "$raw_packages" \
      || { _err "inventory: dpkg-query failed"; return 1; }
  fi

  LC_ALL=C sort -t $'\t' -k1,1 -k2,2 -k3,3 -k4,4 -k5,5 "$raw_packages" > "$packages"
  count=$(wc -l < "$packages" 2>/dev/null) || count=0
  count=${count//[[:space:]]/}
  [[ $count =~ ^[0-9]+$ ]] || count=0
  if (( count > INVENTORY_MAX_PACKAGES )); then
    _err "inventory: $count packages exceeds INVENTORY_MAX_PACKAGES=$INVENTORY_MAX_PACKAGES; not sending"
    return 1
  fi

  _write_payload "$payload" "$packages" \
    "$os_id" "$os_like" "$os_version" "$os_codename" "$os_pretty" "$arch" "$manager"

  _post_inventory "$payload"
}

main "$@"
