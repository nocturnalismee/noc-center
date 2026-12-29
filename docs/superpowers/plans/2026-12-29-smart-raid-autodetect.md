# SMART RAID Auto-Detection Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make the NOC agent automatically detect physical SMART disks behind MegaRAID/PERC controllers and stop presenting unknown disk health as healthy.

**Architecture:** `agent/modules/smart.sh` will keep the direct `smartctl` path, then scan `megaraid,N` indices when direct data is not usable. A probe is usable when stdout contains a supported SMART health/attribute/NVMe line, even if `smartctl` exits nonzero (PERC firmware returns 4 while still emitting complete output). The dashboard presenter will map an all-unknown disk report to `unavailable` and show RAID members as `sda:0`, `sda:1`, etc.

**Tech Stack:** Bash agent module, systemd/collector contract, PHP Laravel presenter/Blade UI, bash and PHPUnit tests.

**Spec:** Existing design in `docs/superpowers/specs/2026-11-22-noc-agent-foundation-design.md` plus the PERC H710P outputs captured in the conversation (`smartctl -d megaraid,0..5 -H -A /dev/sda`, all PASSED with `rc=4`).

## Global Constraints

- Agent contract: module emits typed metric lines; core writes the cache; module performs no HTTP and no file writes.
- Metric keys must match `^[A-Za-z][A-Za-z0-9_.-]{0,63}$`; physical member labels are displayed as `sda:N` while keys use `sda_N`.
- Keep `SMART_MAX_DISKS` as the maximum number of reported disks.
- Preserve existing failure semantics: if every `smartctl` probe exits nonzero without usable data, `collect` exits 1 so the core preserves its previous cache.
- Do not bundle or auto-install HDSentinel.

## Review Focus

- A controller index gap such as disk 0 and 2 present with index 1 missing must not truncate detection prematurely.
- A direct `/dev/sda` that returns SCSI `SMART Health Status: OK` but no ATA/NVMe data must not suppress the MegaRAID scan.
- A `smartctl` exit code of 4 with valid PASSED/attribute output must be treated as usable, not discarded.
- An all-unknown report must never render as Healthy; the Unavailable state must still render the Modules section instead of its empty-module fallback.
- Existing direct ATA/NVMe disks, zero-field behavior, and all-probes-failed cache preservation must remain intact.

---

### Task 1: Agent auto-detects MegaRAID disks

**Files:**
- Modify: `agent/modules/smart.sh`
- Test: `tools/tests/smart_test.sh`

**Interfaces:**
- Consumes: existing `_emit`, `_safe_name`, `_safe_str`, module `detect/mode/collect` contract.
- Produces: metric keys `smart.disks`, `smart.status`, `smart.detail`, `smart.bad_count`, and `smart.disk.<dev>[_<index>].{health,realloc,pending,power_on_hours,written_gb}`; physical member keys use `<dev>_<index>`.

- [ ] **Step 1: Write failing agent tests**

Add cases to `tools/tests/smart_test.sh`:
1. A fake `smartctl` that returns rc 4 and valid PASSED/attribute output for `-d megaraid,0`, `megaraid,1`, `megaraid,2`; returns rc 1 for other indices; and for plain `/dev/sda` returns rc 0 with SCSI `SMART Health Status: OK` (no ATA/NVMe data). Assert:
   - `smart.disks` is `3`
   - `smart.disk.sda_0.health` is `PASSED`, counters and written GB parse
   - no `smart.disk.sda.health` key
   - `smart.status` is `ok`
   - detail contains `sda:0`, `sda:1`, `sda:2`
2. Gap detection: valid `megaraid,0` and `megaraid,2`, missing `1`, no later disks. Assert 2 disks found (`sda_0`, `sda_2`).
3. All-unknown/unavailable: plain `/dev/sda` returns rc 0 SCSI output, every megaraid probe fails. Assert `smart.disks 0`, `smart.status unavailable`, no disk rows, and module cache updates.
4. Keep the existing all-probes-exit-1 test asserting exit 4 and preserved cache.

- [ ] **Step 2: Run agent test and verify the new cases fail**

Run: `bash tools/tests/smart_test.sh`
Expected: FAIL on the new MegaRAID cases because the current module only probes plain disks.

- [ ] **Step 3: Implement probe parsing and fallback**

In `agent/modules/smart.sh`:
- Extend `_parse_smart` to output a usability flag when it sees a supported health line, ATA attribute, or NVMe counter.
- Add a helper that runs a timed `smartctl` probe and preserves stdout plus exit code.
- Keep direct `smartctl -H -A /dev/<dev>` when its output is usable.
- Otherwise scan `megaraid,0` upward, stopping after 3 consecutive unusable probes, resetting the miss counter on a valid disk, and respecting `SMART_MAX_DISKS`.
- Treat valid output with rc 4 as usable.
- Emit physical member keys with `_safe_name "${dev}_${i}"` and detail labels `${dev}:${i}`.
- If no usable disk is found and any direct probe returned rc 0, emit `smart.disks 0`, `smart.status unavailable`, detail `no SMART data available`, and exit 0. If every probe exited nonzero, exit 1 to preserve the old cache.
- Emit summary metrics after the disk loop so `smart.disks` is the detected count.

- [ ] **Step 4: Run the agent test and verify all cases pass**

Run: `bash tools/tests/smart_test.sh`
Expected: `smart_test: PASS`.

- [ ] **Step 5: Commit**

```bash
git add agent/modules/smart.sh tools/tests/smart_test.sh docs/superpowers/plans/2026-12-29-smart-raid-autodetect.md
git commit -m "feat(agent): auto-detect SMART disks behind MegaRAID"
```

---

### Task 2: Dashboard shows unavailable and RAID member labels

**Files:**
- Modify: `app/Support/MetricPresenter.php`
- Modify: `resources/views/livewire/servers/tabs/modules.blade.php`
- Test: `tests/Unit/Support/MetricPresenterTest.php`
- Test: `tests/Feature/Ui/PanelMetricsTest.php`

**Interfaces:**
- Consumes: flat SMART metrics from agent: `smart.status`, `smart.disk.<key>.health`, etc.
- Produces: presenter `smart.status` normalized to `unavailable` when raw status is `ok` but all reported disk health is unknown; `smart.status_label` `Unavailable`; member display labels `sda_0` → `sda:0`; Modules tab still renders when status is `unavailable`.

- [ ] **Step 1: Write failing presenter/UI tests**

In `tests/Unit/Support/MetricPresenterTest.php` add:
- `smart.status => ok` plus `smart.disk.sda.health => UNKNOWN` yields status `unavailable` and label `Unavailable`.
- `smart.disk.sda_0.health => PASSED` presents device `sda:0` while healthy status remains `Healthy`.

In `tests/Feature/Ui/PanelMetricsTest.php` add a Modules tab test with `smart.status => unavailable`, `smart.detail => no SMART data available`, and no disk rows; assert `Unavailable`, `no SMART data available`, and that the Modules tab still renders its SMART section rather than the empty-module fallback.

- [ ] **Step 2: Run targeted tests and verify they fail**

Run: `php artisan test --filter='MetricPresenterTest|PanelMetricsTest'`
Expected: FAIL on missing `Unavailable` normalization and `sda:0` display.

- [ ] **Step 3: Implement presentation changes**

- In `MetricPresenter.php`, normalize an `ok` SMART status to `unavailable` when there is at least one disk row and every disk health is `unknown`; map `unavailable` to `Unavailable`; display `<name>_<digits>` device keys as `<name>:<digits>`.
- In `modules.blade.php`, include `unavailable` in the status list that counts as SMART data so the section renders.

- [ ] **Step 4: Run targeted tests and verify they pass**

Run: `php artisan test --filter='MetricPresenterTest|PanelMetricsTest'`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Support/MetricPresenter.php resources/views/livewire/servers/tabs/modules.blade.php tests/Unit/Support/MetricPresenterTest.php tests/Feature/Ui/PanelMetricsTest.php
git commit -m "fix(ui): show unavailable SMART state and RAID member labels"
```

---

### Task 3: Documentation and full verification

**Files:**
- Modify: `README.md` or `agent/README.md` (SMART behavior note)
- Modify: `CHANGELOG.md`

- [ ] **Step 1: Document the behavior**

Document that SMART collection automatically falls back to MegaRAID device indices, reports physical members as `sda:N`, treats valid output with nonzero smartctl status as readable, and reports unavailable instead of healthy when no usable SMART data exists.

- [ ] **Step 2: Run full verification**

Run:
- `bash tools/test-agent.sh`
- `php artisan test`
- `npm test` (if configured)

Expected: all suites pass.

- [ ] **Step 3: Commit**

```bash
git add README.md agent/README.md CHANGELOG.md
git commit -m "docs: describe SMART RAID auto-detection"
```
