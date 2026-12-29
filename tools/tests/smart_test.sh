#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")/../.."
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/bin" "$tmp/state" "$tmp/run"
cat > "$tmp/bin/lsblk" <<'EOF'
#!/bin/bash
printf 'sda disk\nzram0 disk\n'
EOF
cat > "$tmp/bin/smartctl" <<'EOF'
#!/bin/bash
cat <<'OUT'
SMART overall-health self-assessment test result: PASSED
  5 Reallocated_Sector_Ct   0x0033   100   100   010    Pre-fail  Always       -       2
197 Current_Pending_Sector  0x0012   100   100   000    Old_age   Always       -       1
  9 Power_On_Hours          0x0032   099   099   000    Old_age   Always       -       12345
241 Total_LBAs_Written      0x0032   099   099   000    Old_age   Always       -       100000000
OUT
EOF
chmod +x "$tmp/bin"/*
cat > "$tmp/agent.conf" <<EOF
PANEL=none
STATE_DIR="$tmp/state"
API_URL="http://127.0.0.1:18787/api/v1/ingest"
ALLOW_INSECURE_HTTP=1
SERVER_TOKEN_FILE="$tmp/token"
ENABLE_SMART=1
SMART_MAX_DISKS=8
EOF
chmod 600 "$tmp/agent.conf"
printf 'abcdefghijklmnop\n' > "$tmp/token"; chmod 600 "$tmp/token"
out=$(PATH="$tmp/bin:$PATH" agent/collector.sh --module smart --dry-run --config "$tmp/agent.conf" --run-dir "$tmp/run")
printf '%s\n' "$out" | grep -q '^smart.status	s	' || exit 1
printf '%s\n' "$out" | grep -q '^smart.bad_count	n	1$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda.realloc	n	2$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda.pending	n	1$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda.power_on_hours	n	12345$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda.written_gb	n	51.2$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda.health_pct	n	100$' || exit 1
PATH="$tmp/bin:$PATH" agent/collector.sh --module smart --config "$tmp/agent.conf" --run-dir "$tmp/run"
[ "$(stat -c %a "$tmp/state/cache/smart.metrics")" = 600 ] || exit 1

# NVMe reports power-on hours and data units written in its own format.
cat > "$tmp/bin/lsblk" <<'EOF'
#!/bin/bash
printf 'nvme0n1 disk\n'
EOF
cat > "$tmp/bin/smartctl" <<'EOF'
#!/bin/bash
cat <<'OUT'
SMART overall-health self-assessment test result: PASSED
Available Spare:                    100%
Percentage Used:                    4%
Power On Hours:                     12,345
Data Units Written:                 1,000,000 [512 GB]
OUT
EOF
chmod +x "$tmp/bin"/*
out=$(PATH="$tmp/bin:$PATH" agent/collector.sh --module smart --dry-run --config "$tmp/agent.conf" --run-dir "$tmp/run")
printf '%s\n' "$out" | grep -q '^smart.disk.nvme0n1.power_on_hours	n	12345$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.nvme0n1.written_gb	n	512.0$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.nvme0n1.health_pct	n	96$' || exit 1

# A disk that does not report these values still emits stable zero fields.
cat > "$tmp/bin/smartctl" <<'EOF'
#!/bin/bash
cat <<'OUT'
SMART overall-health self-assessment test result: PASSED
OUT
EOF
chmod +x "$tmp/bin/smartctl"
out=$(PATH="$tmp/bin:$PATH" agent/collector.sh --module smart --dry-run --config "$tmp/agent.conf" --run-dir "$tmp/run")
printf '%s\n' "$out" | grep -q '^smart.disk.nvme0n1.power_on_hours	n	0$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.nvme0n1.written_gb	n	0.0$' || exit 1

# The information section supplies model and serial; these are collected as
# strings without spaces/TABs breaking the metric line.
cat > "$tmp/bin/lsblk" <<'EOF'
#!/bin/bash
printf 'sda disk\n'
EOF
cat > "$tmp/bin/smartctl" <<'EOF'
#!/bin/bash
case "$*" in
  *"-i"*)
    cat <<'OUT'
=== START OF INFORMATION SECTION ===
Device Model:     Samsung SSD 870 EVO 1TB
Serial Number:    S6P5NL0W105079L
SMART overall-health self-assessment test result: PASSED
  5 Reallocated_Sector_Ct   0x0033   100   100   010    Pre-fail  Always       -       0
177 Wear_Leveling_Count     0x0013   076   076   000    Pre-fail  Always       -       572
OUT
    ;;
  *)
    exit 1
    ;;
esac
EOF
chmod +x "$tmp/bin"/*
out=$(PATH="$tmp/bin:$PATH" agent/collector.sh --module smart --dry-run --config "$tmp/agent.conf" --run-dir "$tmp/run")
printf '%s\n' "$out" | grep -q '^smart.disk.sda.model	s	Samsung SSD 870 EVO 1TB$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda.serial	s	S6P5NL0W105079L$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda.health_pct	n	76$' || exit 1

# Failure path: smartctl exits 1 for every disk -> collect fails -> exit 4 and
# the previous cache is preserved unchanged.
cp "$tmp/state/cache/smart.metrics" "$tmp/cache.before"
cat > "$tmp/bin/smartctl" <<'EOF'
#!/bin/bash
exit 1
EOF
chmod +x "$tmp/bin/smartctl"
rc=0
PATH="$tmp/bin:$PATH" agent/collector.sh --module smart --config "$tmp/agent.conf" --run-dir "$tmp/run" || rc=$?
[ "$rc" -eq 4 ] || exit 1
cmp -s "$tmp/state/cache/smart.metrics" "$tmp/cache.before" || exit 1

# MegaRAID: the direct virtual disk returns rc 0 with SCSI health text but no
# usable attributes. Fall back to megaraid,N; rc 4 is valid when stdout has
# supported SMART data.
cat > "$tmp/bin/lsblk" <<'EOF'
#!/bin/bash
printf 'sda disk\n'
EOF
cat > "$tmp/bin/smartctl" <<'EOF'
#!/bin/bash
case "$*" in
  "-i -H -A /dev/sda")
    cat <<'OUT'
SMART Health Status: OK
Current Drive Temperature:     0 C
OUT
    exit 0
    ;;
  "-d megaraid,0 -i -H -A /dev/sda")
    cat <<'OUT'
=== START OF INFORMATION SECTION ===
Device Model:     Samsung SSD 870 EVO 1TB
Serial Number:    S6P5NL0W105079L
SMART Health Status: not supported: ATA return descriptor not supported by controller firmware
SMART overall-health self-assessment test result: PASSED
  5 Reallocated_Sector_Ct   0x0033   100   100   010    Pre-fail  Always       -       0
  9 Power_On_Hours          0x0032   094   094   000    Old_age   Always       -       30021
177 Wear_Leveling_Count     0x0013   076   076   000    Pre-fail  Always       -       572
241 Total_LBAs_Written      0x0032   099   099   000    Old_age   Always       -       100000000
OUT
    exit 4
    ;;
  "-d megaraid,1 -i -H -A /dev/sda")
    cat <<'OUT'
SMART overall-health self-assessment test result: PASSED
  5 Reallocated_Sector_Ct   0x0033   100   100   010    Pre-fail  Always       -       0
  9 Power_On_Hours          0x0032   094   094   000    Old_age   Always       -       30022
241 Total_LBAs_Written      0x0032   099   099   000    Old_age   Always       -       200000000
OUT
    exit 4
    ;;
  "-d megaraid,2 -i -H -A /dev/sda")
    cat <<'OUT'
SMART overall-health self-assessment test result: PASSED
  5 Reallocated_Sector_Ct   0x0033   100   100   010    Pre-fail  Always       -       0
  9 Power_On_Hours          0x0032   094   094   000    Old_age   Always       -       30023
241 Total_LBAs_Written      0x0032   099   099   000    Old_age   Always       -       300000000
OUT
    exit 4
    ;;
  *)
    exit 1
    ;;
esac
EOF
chmod +x "$tmp/bin/smartctl"
out=$(PATH="$tmp/bin:$PATH" agent/collector.sh --module smart --dry-run --config "$tmp/agent.conf" --run-dir "$tmp/run")
printf '%s\n' "$out" | grep -q '^smart.disks	n	3$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.status	s	ok$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda_0.health	s	PASSED$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda_0.model	s	Samsung SSD 870 EVO 1TB$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda_0.serial	s	S6P5NL0W105079L$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda_0.health_pct	n	76$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda_0.written_gb	n	51.2$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda_2.power_on_hours	n	30023$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.detail	s	.*sda:0:passed' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda.health' && exit 1
printf '%s\n' "$out" | grep -q '^smart.disks	n	6$' && exit 1
PATH="$tmp/bin:$PATH" agent/collector.sh --module smart --config "$tmp/agent.conf" --run-dir "$tmp/run"
grep -q '^smart.disks	n	3$' "$tmp/state/cache/smart.metrics" || exit 1

# A missing MegaRAID index is skipped; detection continues to later indices.
cat > "$tmp/bin/smartctl" <<'EOF'
#!/bin/bash
case "$*" in
  "-i -H -A /dev/sda")
    printf 'SMART Health Status: OK\n'
    exit 0
    ;;
  "-d megaraid,0 -i -H -A /dev/sda"|"-d megaraid,2 -i -H -A /dev/sda")
    cat <<'OUT'
SMART overall-health self-assessment test result: PASSED
  9 Power_On_Hours          0x0032   094   094   000    Old_age   Always       -       100
OUT
    exit 4
    ;;
  *)
    exit 1
    ;;
esac
EOF
chmod +x "$tmp/bin/smartctl"
out=$(PATH="$tmp/bin:$PATH" agent/collector.sh --module smart --dry-run --config "$tmp/agent.conf" --run-dir "$tmp/run")
printf '%s\n' "$out" | grep -q '^smart.disks	n	2$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda_0.health	s	PASSED$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda_2.health	s	PASSED$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk.sda_1' && exit 1

# Direct SCSI output with no usable data and no readable MegaRAID members is
# explicitly unavailable, not a healthy disk with zeroed counters.
cat > "$tmp/bin/smartctl" <<'EOF'
#!/bin/bash
case "$*" in
  "-i -H -A /dev/sda")
    printf 'SMART Health Status: OK\n'
    exit 0
    ;;
  *)
    exit 1
    ;;
esac
EOF
chmod +x "$tmp/bin/smartctl"
out=$(PATH="$tmp/bin:$PATH" agent/collector.sh --module smart --dry-run --config "$tmp/agent.conf" --run-dir "$tmp/run")
printf '%s\n' "$out" | grep -q '^smart.disks	n	0$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.status	s	unavailable$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.detail	s	no SMART data available$' || exit 1
printf '%s\n' "$out" | grep -q '^smart.disk\.' && exit 1
PATH="$tmp/bin:$PATH" agent/collector.sh --module smart --config "$tmp/agent.conf" --run-dir "$tmp/run"
grep -q '^smart.status	s	unavailable$' "$tmp/state/cache/smart.metrics" || exit 1

# UNKNOWN! health without supported attributes is not usable data. Do not emit
# a fake zero-valued disk or overwrite the previous cache.
cp "$tmp/state/cache/smart.metrics" "$tmp/cache.before"
cat > "$tmp/bin/smartctl" <<'EOF'
#!/bin/bash
case "$*" in
  "-i -H -A /dev/sda")
    printf 'SMART overall-health self-assessment test result: UNKNOWN!\n'
    exit 4
    ;;
  *)
    exit 1
    ;;
esac
EOF
chmod +x "$tmp/bin/smartctl"
rc=0
PATH="$tmp/bin:$PATH" agent/collector.sh --module smart --config "$tmp/agent.conf" --run-dir "$tmp/run" || rc=$?
[ "$rc" -eq 4 ] || exit 1
cmp -s "$tmp/state/cache/smart.metrics" "$tmp/cache.before" || exit 1

# A shared probe budget prevents fallback probes from stacking past the outer
# module timeout when smartctl hangs on the direct device.
cp "$tmp/state/cache/smart.metrics" "$tmp/cache.before"
rm -f "$tmp/smartctl.log"
cat > "$tmp/bin/smartctl" <<EOF
#!/bin/bash
printf '%s\n' "\$*" >> "$tmp/smartctl.log"
exec sleep 2
EOF
chmod +x "$tmp/bin/smartctl"
rc=0
SMART_PROBE_BUDGET=1 PATH="$tmp/bin:$PATH" agent/collector.sh --module smart --config "$tmp/agent.conf" --run-dir "$tmp/run" || rc=$?
[ "$rc" -eq 4 ] || exit 1
grep -q '^-i -H -A /dev/sda$' "$tmp/smartctl.log" || exit 1
grep -q -- 'megaraid' "$tmp/smartctl.log" && exit 1
cmp -s "$tmp/state/cache/smart.metrics" "$tmp/cache.before" || exit 1

echo "smart_test: PASS"
