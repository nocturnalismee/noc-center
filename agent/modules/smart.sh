#!/bin/bash
# SMART health module for the NOC agent.
#
# Contract (see agent/modules/README.md):
#   smart.sh detect   -> exit 0 when smartctl/lsblk are usable, 1 otherwise
#   smart.sh mode     -> print "external"
#   smart.sh collect  -> emit typed metric lines on stdout (key<TAB>type<TAB>value)
#
# This is an external module: the core never runs it on the main collection
# run. A separate systemd timer (Task 11) runs `collector.sh --module smart`;
# the core validates the output and atomically writes the cache. This script
# only reads SMART state and prints metrics — it never writes the cache itself
# and never writes to system files.
#
# Read-only by construction: it only runs `lsblk -dno NAME,TYPE` and
# read-only `smartctl` probes, all wrapped in `timeout`. For a disk whose
# direct probe has no usable SMART data (for example a RAID virtual disk),
# it scans `smartctl -d megaraid,N -i -H -A /dev/<dev>` and reports each
# physical member. A nonzero smartctl exit is accepted when stdout contains
# supported SMART health/attributes because PERC firmware returns 4 with
# valid output.

set -u
export LC_ALL=C

# shellcheck source=../lib/metrics.sh
source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/../lib/metrics.sh" || exit 2

# _parse_smart OUTPUT -> print
# "HEALTH REALLOC PENDING POWER_ON_HOURS WRITTEN_GB HEALTH_PCT USABLE".
# Overall health comes from the self-assessment line; Reallocated_Sector_Ct,
# Current_Pending_Sector, Power_On_Hours and Total_LBAs_Written are read from
# the raw-value field of their ATA attribute rows. NVMe reports Power On Hours
# and Data Units Written as labelled lines instead. HEALTH_PCT is derived from
# the normalized ATA wear indicator or NVMe spare/percentage-used lines, with
# a PASSED/FAILED fallback of 100/0 when no endurance indicator is reported.
# USABLE is 1 only when at least one supported SMART line was present, so a
# bare SCSI status line does not masquerade as usable disk health.
_parse_smart() {
  local out=${1-}
  printf '%s\n' "$out" | awk '
    /SMART overall-health self-assessment test result:/ {
      h = $NF
      if (h == "PASSED" || h == "FAILED") found = 1
    }
    /Power On Hours:/ {
      poh = $4
      gsub(/,/, "", poh)
      found = 1
    }
    /Data Units Written:/ {
      duw = $4
      gsub(/,/, "", duw)
      found = 1
    }
    /Available Spare:/ {
      spare = $3
      gsub(/%/, "", spare)
      if (spare ~ /^[0-9]+$/) found = 1
    }
    /Percentage Used:/ {
      used = $3
      gsub(/%/, "", used)
      if (used ~ /^[0-9]+$/) found = 1
    }
    {
      for (i = 1; i <= 2; i++) {
        if ($i == "Reallocated_Sector_Ct")  { realloc = $(i + 8); found = 1 }
        if ($i == "Current_Pending_Sector") { pending = $(i + 8); found = 1 }
        if ($i == "Power_On_Hours")         { poh = $(i + 8); found = 1 }
        if ($i == "Total_LBAs_Written")     { lba = $(i + 8); found = 1 }
        if ($i == "Wear_Leveling_Count" || $i == "Media_Wearout_Indicator" ||
            $i == "SSD_Life_Left" || $i == "Remaining_Life" ||
            $i == "Life_Left") {
          v = $(i + 2)
          if (v ~ /^[0-9]+$/) {
            if (wear == "" || v + 0 < wear + 0) wear = v + 0
            found = 1
          }
        }
      }
    }
    END {
      if (h == "") h = "UNKNOWN"
      if (realloc == "" || realloc == "-") realloc = 0
      if (pending == "" || pending == "-") pending = 0
      if (poh == "" || poh == "-") poh = 0
      gsub(/,/, "", poh)

      if (lba != "" && lba != "-") {
        gsub(/,/, "", lba)
        written_bytes = lba * 512
      } else if (duw != "" && duw != "-") {
        written_bytes = duw * 1000 * 512
      } else {
        written_bytes = 0
      }
      written_gb = written_bytes / 1000000000
      if (found == "") found = 0

      pct = ""
      if (used ~ /^[0-9]+$/) {
        pct = 100 - used
        if (pct < 0) pct = 0
      }
      if (spare ~ /^[0-9]+$/) {
        if (pct == "" || spare + 0 < pct) pct = spare + 0
      }
      if (wear != "") {
        if (pct == "" || wear + 0 < pct) pct = wear + 0
      }
      if (pct == "") pct = (h == "FAILED") ? 0 : 100
      if (pct > 100) pct = 100
      if (pct < 0) pct = 0

      printf "%s %s %s %d %.1f %d %d\n", h, realloc, pending, poh, written_gb, pct, found
    }
  '
}

# _parse_info OUTPUT -> print "MODEL<TAB>SERIAL" from smartctl's information
# section. Accepts ATA, NVMe, and SCSI field labels.
_parse_info() {
  local out=${1-}
  printf '%s\n' "$out" | awk '
    /^Device Model:/ {
      model = $0
      sub(/^Device Model:[ \t]*/, "", model)
    }
    /^Model Number:/ {
      if (model == "") {
        model = $0
        sub(/^Model Number:[ \t]*/, "", model)
      }
    }
    /^Product:/ {
      if (model == "") {
        model = $0
        sub(/^Product:[ \t]*/, "", model)
      }
    }
    /^Serial [Nn]umber:/ {
      serial = $0
      sub(/^Serial [Nn]umber:[ \t]*/, "", serial)
    }
    END {
      gsub(/\r/, "", model)
      gsub(/\t/, " ", model)
      sub(/^[ \t]+/, "", model)
      sub(/[ \t]+$/, "", model)
      gsub(/\r/, "", serial)
      gsub(/\t/, " ", serial)
      sub(/^[ \t]+/, "", serial)
      sub(/[ \t]+$/, "", serial)
      printf "%s\t%s\n", model, serial
    }
  '
}

# _probe_smart ARGS... -> run smartctl within the shared collection budget;
# preserve stdout in SMART_OUT and the exit status in SMART_RC (do not use in
# a subshell). Each call is capped at 10s, and no fallback probe starts after
# the deadline so stacked timeouts cannot exceed the outer module timeout.
_probe_smart() {
  local remaining timeout_s
  remaining=$((_probe_deadline - $(date +%s)))
  if (( remaining <= 0 )); then
    SMART_OUT=''
    SMART_RC=124
    return 0
  fi
  timeout_s=10
  (( remaining < timeout_s )) && timeout_s=$remaining
  SMART_OUT=$(timeout "$timeout_s" smartctl "$@" 2>/dev/null)
  SMART_RC=$?
}

# _emit_smart_disk KEY LABEL OUTPUT -> parse and emit one disk row. Returns 1
# without emitting anything when OUTPUT has no supported SMART data.
_emit_smart_disk() {
  local key=$1 label=$2 out=$3
  local parsed info health realloc pending power_on_hours written_gb health_pct usable model serial

  parsed=$(_parse_smart "$out")
  read -r health realloc pending power_on_hours written_gb health_pct usable <<< "$parsed"
  [[ $usable == 1 ]] || return 1
  info=$(_parse_info "$out")
  model=${info%%$'\t'*}
  serial=${info#*$'\t'}
  [[ $realloc =~ ^[0-9]+$ ]] || realloc=0
  [[ $pending =~ ^[0-9]+$ ]] || pending=0
  [[ $power_on_hours =~ ^[0-9]+$ ]] || power_on_hours=0
  [[ $written_gb =~ ^[0-9]+(\.[0-9]+)?$ ]] || written_gb=0.0
  [[ $health_pct =~ ^[0-9]+$ ]] || health_pct=0
  (( health_pct <= 100 )) || health_pct=100

  case $health in
    PASSED) ;;
    FAILED) any_failed=1 ;;
    *) health=UNKNOWN ;;
  esac

  _emit "smart.disk.$key.health" s "$health"
  _emit "smart.disk.$key.health_pct" n "$health_pct"
  [[ -n $model ]] && _emit "smart.disk.$key.model" s "$model"
  [[ -n $serial ]] && _emit "smart.disk.$key.serial" s "$serial"
  _emit "smart.disk.$key.realloc" n "$realloc"
  _emit "smart.disk.$key.pending" n "$pending"
  _emit "smart.disk.$key.power_on_hours" n "$power_on_hours"
  _emit "smart.disk.$key.written_gb" n "$written_gb"

  if [[ $health == FAILED || $realloc -gt 0 || $pending -gt 0 ]]; then
    bad=$((bad + 1))
  fi
  if [[ $realloc -gt 0 || $pending -gt 0 ]]; then
    any_warn=1
  fi
  detail="${detail}${label}:${health,,} "
  total=$((total + 1))
  return 0
}

case ${1:-} in
  detect)
    command -v smartctl >/dev/null 2>&1 || exit 1
    command -v lsblk >/dev/null 2>&1 || exit 1
    exit 0
    ;;
  mode)
    printf 'external\n'
    ;;
  collect)
    updated_at=$(date +%s 2>/dev/null)
    [[ $updated_at =~ ^[0-9]+$ ]] || updated_at=0
    _emit smart.updated_at n "$updated_at"

    max=${SMART_MAX_DISKS:-32}
    [[ $max =~ ^[0-9]+$ ]] || max=32

    # Keep smartctl work below the collector's 240s module timeout. The
    # override is useful for tests and unusually slow controllers.
    probe_budget=${SMART_PROBE_BUDGET:-180}
    [[ $probe_budget =~ ^[0-9]+$ ]] || probe_budget=180
    (( probe_budget >= 1 )) || probe_budget=180
    (( probe_budget <= 220 )) || probe_budget=220
    _probe_deadline=$(( $(date +%s) + probe_budget ))

    # Enumerate whole disks: keep TYPE=disk, skip virtual/optical devices, and
    # cap the number of disks we probe at SMART_MAX_DISKS.
    lsblk_out=$(timeout 5 lsblk -dno NAME,TYPE 2>/dev/null)
    disks=()
    while read -r name type; do
      [[ -n $name ]] || continue
      [[ $type == disk ]] || continue
      case $name in
        zram*|dm-*|loop*|sr*) continue ;;
      esac
      disks+=("$name")
      (( ${#disks[@]} >= max )) && break
    done <<< "$lsblk_out"

    if (( ${#disks[@]} == 0 )); then
      _emit smart.disks n 0
      _emit smart.bad_count n 0
      _emit smart.status s unknown
      _emit smart.detail s "no SMART-capable disks"
      exit 0
    fi

    bad=0
    any_failed=0
    any_warn=0
    total=0
    detail=''
    saw_direct_ok=0

    for dev in "${disks[@]}"; do
      (( total >= max )) && break
      key=$(_safe_name "$dev")
      _probe_smart -i -H -A "/dev/$dev"
      if (( SMART_RC == 0 )); then
        saw_direct_ok=1
      fi
      if _emit_smart_disk "$key" "$dev" "$SMART_OUT"; then
        continue
      fi

      # The direct device may be a RAID virtual disk with no SMART of its
      # own. Probe physical members behind a MegaRAID/PERC controller, stop
      # after 3 consecutive misses, and reset on every usable member.
      misses=0
      idx=0
      while (( idx < max && total < max && misses < 3 )); do
        _probe_smart -d "megaraid,$idx" -i -H -A "/dev/$dev"
        member_key=$(_safe_name "${dev}_${idx}")
        if _emit_smart_disk "$member_key" "${dev}:${idx}" "$SMART_OUT"; then
          misses=0
        else
          misses=$((misses + 1))
        fi
        idx=$((idx + 1))
      done
    done

    if (( total == 0 )); then
      if (( saw_direct_ok == 0 )); then
        # Every probe failed: preserve the previous cache (collector exit 4).
        exit 1
      fi
      _emit smart.disks n 0
      _emit smart.bad_count n 0
      _emit smart.status s unavailable
      _emit smart.detail s "no SMART data available"
      exit 0
    fi

    _emit smart.disks n "$total"
    _emit smart.bad_count n "$bad"

    if (( any_failed )); then
      status=failed
    elif (( any_warn )); then
      status=warning
    else
      status=ok
    fi
    _emit smart.status s "$status"

    detail=$(_safe_str "$detail")
    _emit smart.detail s "${detail:0:512}"

    exit 0
    ;;
  *)
    exit 2
    ;;
esac
