# Circular Usage Progress for CPU / Memory / Disk — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Add compact circular usage indicators (`usage-ring`) for CPU, Memory, and Disk in the fleet server table and mobile server cards, coloured by the configured warning/critical thresholds, without breaking table density, responsiveness, or the design system's quiet editorial character.

**Architecture:** One Blade component (`resources/views/components/ui/usage-ring.blade.php`) renders a small inline SVG ring + numeric percentage and an sr-only threshold state. `ServerTable` passes `FleetState::usageThresholds()` for CPU/Memory/Disk; CSS supplies the threshold colours and a 160ms stroke transition. No JavaScript, no new API; thresholds update automatically from Alert settings.

**Tech Stack:** Blade + Tailwind 4 tokens + inline SVG; PHPUnit/Livewire feature tests; existing design contract `docs/design/DESIGN.md`.

**Spec:** `docs/design/DESIGN.md` §6.6, §8, §9, §12; `docs/analysis/2027-01-02-ui-ux-review.md`.

## Global Constraints

- Colour is semantic only: normal `< warning` = `--ok`, `>= warning` = `--warning`, `>= critical` = `--critical`; never colour-only — percentage text and sr-only threshold state remain.
- Missing values stay `—` with no ring.
- Table stays dense: max ring size 28px in rows; no horizontal scroll at 1440 dashboard, 1280, 1024, 768; 6-column layout at narrower container widths remains.
- `prefers-reduced-motion` keeps ring updates static (existing global reduced-motion rule).
- Update `DESIGN.md`: §1/§12 currently forbid “progress rings/gauges”. This feature is an approved, tightly scoped exception; document it in the same change so contract and UI do not contradict.
- Scope excludes server-detail summary strip, charts, alerts, and other tables unless explicitly requested later.

## Review Focus

- Threshold boundaries: exactly `>= warning` becomes warning, exactly `>= critical` becomes critical; null/never-seen stays em dash.
- Narrow table: ring + percentage may crowd the Server column; verify widths and container-query collapse at 1440/1280/1024/768.
- Long/100% values: `100%` fits inside the cell without wrapping or clipping; reduced decimals follow existing `MetricFormatter::percent`.
- Accessibility: screen reader gets numeric value + threshold state without duplicate announcements; ring SVG is decorative (`aria-hidden`).
- Dark mode: track and semantic strokes keep ≥3:1 non-text contrast against surface; verify with screenshots.

---

### Task 1: Reusable `x-ui.usage-ring` component + tokens

**Files:**
- Create: `resources/views/components/ui/usage-ring.blade.php`
- Modify: `resources/css/app.css`
- Test: `tests/Feature/Ui/UsageRingTest.php` (new)

**Interfaces:**
- Props: `label` (string, required for sr-only/mobile label), `value` (float|int|null), `thresholds` (array{warning:int|float,critical:int|float}), `size` (`sm` default 28px table, `md` 32px mobile), `showLabel` (bool false).
- Compute tone via `MetricFormatter::tone($value, $thresholds)` (`ok`/`warning`/`critical`).
- Render: inline-flex wrapper; decorative `<svg viewBox="0 0 40 40" aria-hidden="true">` with track circle and progress circle using `pathLength="100"`, `stroke-dasharray="100"`, `stroke-dashoffset="{{ 100 - clamp(value, 0, 100) }}"`; visible `MetricFormatter::percent($value)` text; sr-only threshold phrase only for warning/critical (`Warning threshold` / `Critical threshold`).
- Null value renders only `—` (no svg). `showLabel` adds visible label before ring for mobile cards.

- [ ] Test component in Blade for ok/warning/critical thresholds, boundary values, null, 100%, svg aria-hidden, sr-only state.
- [ ] RED → add `.usage-ring` CSS (track `var(--divider)`, tone strokes `var(--ok/warning/critical)`, 160ms stroke-dashoffset transition) and Blade component → GREEN.

### Task 2: Fleet table and mobile cards

**Files:**
- Modify: `app/Livewire/Servers/ServerTable.php`
- Modify: `resources/views/livewire/servers/server-table.blade.php`
- Modify: `docs/design/DESIGN.md` (§1/§6.6/§12 exception)
- Test: `tests/Feature/Ui/DashboardTest.php`, `tests/Feature/Ui/UsageRingTest.php`, `tests/Feature/Ui/TableLayoutTest.php` if width assertions

**Interfaces:**
- `ServerTable::render()` passes `thresholds` from `FleetState::usageThresholds(SettingsRepository)` for `cpu`, `memory`, `disk` (reuse existing helper; no duplicated config reads).
- Table cells CPU/Mem/Disk render `<x-ui.usage-ring :label="..." :value="..." :thresholds="$thresholds[...]" />`; adjust column widths: Status 88px; CPU/Mem/Disk ~72–76px each; Load ~60px; Last sample ~96px; Issues ~104px; Server flexible. Keep `server-table-region` / `server-col-secondary` container query.
- Mobile card resource line becomes 3 compact blocks using `<x-ui.usage-ring size="md" :show-label="true" ... />` so CPU/MEM/DISK labels + values remain explicit.
- Update existing test `test_memory_and_disk_render_numeric_values_without_gauge_bars` to expect rings (`data-usage-ring`) instead of bars; add tests for thresholds, null, no horizontal overflow expectations (classes/attrs).

- [ ] Write/update failing tests for ring markup and threshold attributes/classes.
- [ ] Implement thresholds + view + width changes + mobile cards + DESIGN.md exception.
- [ ] Run targeted tests, then full PHP/JS suites and build.

### Task 3: Browser verification & documentation

- [ ] Start app with seeded critical/warning/normal data; verify 1440 dashboard + servers, 1280, 1024, 768, 390 in light/dark.
- [ ] Check computed stroke colours for normal/warning/critical; check track contrast in both themes; no horizontal overflow; 100% and missing values.
- [ ] Screenshot review for density/visual balance; tune ring size/stroke/column widths if server names become too cramped.
- [ ] Update `docs/analysis/2027-01-02-ui-ux-review.md` implementation note.

## Confirmed Decisions

1. **Placement:** fleet table on Dashboard + Servers and mobile server cards only; excluded from the server-detail summary strip.
2. **Cell style:** percentage inside a 40px ring (`h-10 w-10`), 11px mono value, 4px stroke.
3. **Normal colour:** green `--ok` below warning, matching the previous usage bars; `--warning` and `--critical` at their configured thresholds.
4. **Accessibility:** ring SVG is decorative; percentage text stays visible; sr-only threshold state for warning/critical; missing values stay `—` without a ring.
5. **Contract:** `DESIGN.md` updated with a narrow exception for these 40px table/mobile usage rings.

## Revision 2 Jan 2027

Ring colour bands are visual only and fixed: `<50%` = `--ok`, `50–79.99%` = `--warning`, `>=80%` = `--critical`. Alert thresholds in Settings are unchanged; `ServerTable` no longer reads them for ring rendering.
