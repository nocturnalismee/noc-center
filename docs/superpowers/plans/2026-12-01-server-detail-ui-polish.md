# Server Detail UI Polish Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make server-detail storage and uptime values readable and remove repeated interval/WIB copy, while keeping the existing page structure and behaviour.

**Architecture:** Add display-only formatters in `MetricFormatter`, use them from `MetricPresenter` and `ServerDetailPresenter`, add a matching `storage` unit to the chart axis, then simplify the Overview/Performance copy and polish the Panel/Modules tables. No schema or agent changes.

**Tech Stack:** Laravel 13, Blade, Tailwind, vanilla JS chart helpers, PHPUnit, node:test.

**Spec:** `docs/superpowers/specs/2026-12-01-server-detail-ui-polish-design.md`

## Global Constraints

- UI copy is English.
- Timestamps stay UTC in storage and display in `Asia/Jakarta` with `WIB` once per tab.
- Disk, SMART, and quota storage use decimal units (`1000`); memory and network stay binary (`1024`).
- No Node runtime in production; run `npm run build` locally and commit `public/build`.
- Use `./tools/php.sh`, `./tools/test.sh`, and `npm run test:js`; no host PHP.
- Do not change permissions, routes, alert behaviour, or stored data.

## Review Focus

1. A disk total of exactly `1000 GB` must show `1 TB`, while `950 GB` stays `950 GB`; tests pin both.
2. A raw value of `0` must show `0 B` and must not become an empty string.
3. Overview and Performance must still show one `Data as of ... WIB` line even after removing chart-subtitle WIB; feature tests pin it.
4. The disk chart axis and tooltip must use storage decimals; a JS test pins `1000 GB` as `1 TB`.
5. Panel and Modules tables must keep numeric columns aligned and scroll instead of crushing on narrow screens.

---

### Task 1: Add storage and power-on formatters

**Files:**
- Modify: `app/Support/MetricFormatter.php`
- Test: `tests/Unit/Support/MetricFormatterTest.php`

**Interfaces:**
- Produces: `MetricFormatter::storageBytes(mixed $value): string`
- Produces: `MetricFormatter::storageGb(mixed $value): string`
- Produces: `MetricFormatter::storageGib(mixed $value): string`
- Produces: `MetricFormatter::powerOn(mixed $hours): string`

- [ ] **Step 1: Write failing formatter tests**

Add tests for `1000` GB -> `1 TB`, `950` GB -> `950 GB`, `117342.2` GB -> `117.3 TB`, `0` -> `0 B`, null -> `—`, `23` hours -> `23h`, and `22279` hours -> `928d`.

```php
public function test_storage_bytes_uses_decimal_units(): void
{
    $this->assertSame('1 TB', MetricFormatter::storageGb(1000));
    $this->assertSame('950 GB', MetricFormatter::storageGb(950));
    $this->assertSame('117.3 TB', MetricFormatter::storageGb(117342.2));
    $this->assertSame('0 B', MetricFormatter::storageGb(0));
    $this->assertSame('—', MetricFormatter::storageGb(null));
}

public function test_power_on_uses_hours_below_a_day_and_days_at_or_above(): void
{
    $this->assertSame('23h', MetricFormatter::powerOn(23));
    $this->assertSame('1d', MetricFormatter::powerOn(24));
    $this->assertSame('928d', MetricFormatter::powerOn(22279));
    $this->assertSame('—', MetricFormatter::powerOn(null));
}
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `./tools/php.sh php artisan test tests/Unit/Support/MetricFormatterTest.php --filter='storage|power_on'`
Expected: FAIL because the methods do not exist.

- [ ] **Step 3: Implement the formatters**

Add `storageBytes()` with decimal units `B`, `KB`, `MB`, `GB`, `TB`, `PB`, `storageGb()` delegating `$gb * 1000 ** 3`, `storageGib()` delegating `$gib * 1024 ** 3` for the quota source, and `powerOn()` splitting hours into `d` and `h`. Promote a rounded `1000` to the next unit. Return `—` for null and `0 B` for zero.

- [ ] **Step 4: Run the tests to verify they pass**

Run: `./tools/php.sh php artisan test tests/Unit/Support/MetricFormatterTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Support/MetricFormatter.php tests/Unit/Support/MetricFormatterTest.php
git commit -m "feat: add storage and power-on formatters"
```

### Task 2: Apply formatters to server detail and panel data

**Files:**
- Modify: `app/Servers/ServerDetailPresenter.php`
- Modify: `app/Support/MetricPresenter.php`
- Test: `tests/Unit/Servers/ServerDetailPresenterTest.php`
- Test: `tests/Unit/Support/MetricPresenterTest.php`

**Interfaces:**
- Consumes: `MetricFormatter::storageBytes()`, `storageGb()`, `powerOn()` from Task 1.
- Produces: server metrics memory stays binary, disk meta uses storage, chart subtitles without interval/WIB, disk chart unit `storage`.

- [ ] **Step 1: Write failing presenter tests**

Update `tests/Unit/Servers/ServerDetailPresenterTest.php`:
- Memory remains `4.00 GB / 8.00 GB`.
- Disk becomes `1 TB / 2 TB` for a `1000 GB / 2000 GB` fixture.
- Overview resources subtitle becomes `Last hour · disk, memory, and load`.
- Performance CPU subtitle becomes `Percent`.
- Disk chart unit becomes `storage`.

Update `tests/Unit/Support/MetricPresenterTest.php`:
- `power_on_hours` `22279` becomes `928d`.
- `written_gb` `117342.2` becomes `117.3 TB`.
- quota `12.5` becomes `12.5 GB`.

- [ ] **Step 2: Run the tests to verify they fail**

Run: `./tools/php.sh php artisan test tests/Unit/Servers/ServerDetailPresenterTest.php tests/Unit/Support/MetricPresenterTest.php`
Expected: FAIL on old formatting and subtitles.

- [ ] **Step 3: Implement presenter changes**

In `ServerDetailPresenter`:
- Add a storage-aware total helper for disk; keep `usedTotal()` binary for memory.
- Remove `(int) $server->interval_seconds.'s collector samples · '` and trailing `· WIB` from chart subtitles. Keep one `Data as of ... WIB` line in the view.
- Set the disk chart unit to `storage`.

In `MetricPresenter`:
- Use `MetricFormatter::storageGib()` for `used_gb` and
  `MetricFormatter::storageGb()` for `written_gb`.
- Use `MetricFormatter::powerOn()` for `power_on_hours`.
- Keep sorting quota rows by the numeric source value before formatting, so text fallbacks still sort predictably.

- [ ] **Step 4: Run the tests to verify they pass**

Run: `./tools/php.sh php artisan test tests/Unit/Servers/ServerDetailPresenterTest.php tests/Unit/Support/MetricPresenterTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Servers/ServerDetailPresenter.php app/Support/MetricPresenter.php tests/Unit/Servers/ServerDetailPresenterTest.php tests/Unit/Support/MetricPresenterTest.php
git commit -m "feat: format server detail storage and uptime"
```

### Task 3: Add the storage chart unit

**Files:**
- Modify: `resources/js/chart-format.js`
- Modify: `resources/js/chart-scale.js`
- Test: `tests/js/chart-format.test.js`
- Test: `tests/js/chart-scale.test.js`

**Interfaces:**
- Produces: `formatStorageBytes(value)` and `formatStorageGb(value)`.
- Consumes: chart unit name `storage` from Task 2.

- [ ] **Step 1: Write failing JS tests**

Add assertions that `formatStorageGb(1000)` is `1 TB`, `formatStorageGb(950)` is `950 GB`, and `chartAxis('storage')(1000)` returns a `TB` label without binary rounding.

- [ ] **Step 2: Run the tests to verify they fail**

Run: `npm run test:js`
Expected: FAIL because `formatStorageGb` and the `storage` axis are missing.

- [ ] **Step 3: Implement storage chart formatting**

Add decimal storage helpers to `chart-format.js`, export them, and map `storage` to them in `chart-scale.js`. Keep `bytes` binary for memory and network.

- [ ] **Step 4: Run the tests to verify they pass**

Run: `npm run test:js`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/js/chart-format.js resources/js/chart-scale.js tests/js/chart-format.test.js tests/js/chart-scale.test.js
git commit -m "feat: add storage chart formatting"
```

### Task 4: Simplify timing copy and polish Panel/Modules tables

**Files:**
- Modify: `resources/views/livewire/servers/show.blade.php`
- Modify: `resources/views/livewire/servers/tabs/panel.blade.php`
- Modify: `resources/views/livewire/servers/tabs/modules.blade.php`
- Modify: `app/Livewire/Servers/Show.php`
- Test: `tests/Feature/Ui/ServerDetailTest.php`
- Test: `tests/Feature/Ui/PanelMetricsTest.php`

**Interfaces:**
- Consumes: `MetricPresenter::groups()` output; no new data fields.
- Produces: one sample timestamp per tab, simplified subtitles, scrollable tables, right-aligned numerics.

- [ ] **Step 1: Write failing feature tests**

Update `tests/Feature/Ui/ServerDetailTest.php`:
- Assert the Overview subtitle no longer contains `collector samples · WIB`.
- Assert `Data as of` and `WIB` are still present.
- Assert the Performance subtitle no longer contains `downsampled for display`.
- Assert Panel and Modules render `Data as of`.

Update `tests/Feature/Ui/PanelMetricsTest.php`:
- Assert `928d` and `117.3 TB` render.
- Assert quota `12.5 GB` renders.
- Assert `Stopped (ignored)` still renders.

- [ ] **Step 2: Run the tests to verify they fail**

Run: `./tools/php.sh php artisan test tests/Feature/Ui/ServerDetailTest.php tests/Feature/Ui/PanelMetricsTest.php`
Expected: FAIL on old copy and raw values.

- [ ] **Step 3: Implement the views**

- Remove interval/WIB from Overview and Performance subtitles; keep one `Data as of ... WIB` per tab.
- Pass `$server` or the latest sample timestamp into the Panel and Modules partials so each tab shows one `Data as of ... WIB`.
- Add captions, `min-w` wrappers, right-aligned numeric columns, and `tabular-nums` in Panel/Modules tables.
- Move SMART cache age beside the status badge.

- [ ] **Step 4: Run the tests to verify they pass**

Run: `./tools/php.sh php artisan test tests/Feature/Ui/ServerDetailTest.php tests/Feature/Ui/PanelMetricsTest.php`
Expected: PASS.

- [ ] **Step 5: Build assets and commit**

```bash
npm run build
git add resources/views/livewire/servers/show.blade.php resources/views/livewire/servers/tabs/panel.blade.php resources/views/livewire/servers/tabs/modules.blade.php app/Livewire/Servers/Show.php tests/Feature/Ui/ServerDetailTest.php tests/Feature/Ui/PanelMetricsTest.php public/build
git commit -m "feat: polish panel and modules tables"
```

### Task 5: Changelog and full verification

**Files:**
- Modify: `CHANGELOG.md`

- [ ] **Step 1: Add the changelog entry**

Under `## [Unreleased]`, add `### Changed`:

```markdown
- Server detail now shows compact storage units, readable SMART power-on time, one sample timestamp per tab, and less repeated interval/UTC copy.
```

- [ ] **Step 2: Run the full gate**

Run: `npm run build && npm run test:js && ./tools/test.sh`
Expected: JS tests pass; Pint clean; PHPUnit all pass.

- [ ] **Step 3: Commit**

```bash
git add CHANGELOG.md public/build
git commit -m "docs: note server detail UI polish"
```

## Self-Review

- Spec coverage: storage units (Tasks 1–3), power-on (Tasks 1–2), timing copy (Task 4), panel/module polish (Task 4), acceptance and gate (Task 5).
- No placeholders; each task names exact files and tests.
- Type names match across tasks: `storageBytes`, `storageGb`, `powerOn`, chart unit `storage`.
- Review Focus items each have a test in Tasks 1, 3, or 4.
