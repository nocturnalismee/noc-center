# NOC Visualizations Recalibration Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Recalibrate every NOC Center page to one operations-ledger grammar, make operational signal and charts easier to read, and add restrained, reduced-motion-safe feedback.

**Architecture:** Add only the shared Blade/CSS/JS primitives used three or more times, then migrate pages section by section. Strengthen data presentation at its source (FleetState and ServerDetailPresenter) before rendering it. Motion lives in CSS tokens, small vanilla-JS modules, and Chart.js animation—no new dependency and no client-side routing change.

**Tech Stack:** Laravel 13, Livewire 4, Blade, Tailwind CSS 4, Chart.js 4.6, Alpine, PHPUnit, Node test runner.

**Spec:** `docs/superpowers/specs/2026-12-28-noc-visualizations-recalibration-design.md`

## Global Constraints

- `docs/design/DESIGN.md` remains the contract, with only the spec's §6.2, §6.5, §8, and §9 amendments.
- Keep the existing tokens, typography, radii, neutral palette, semantic-only colour, and anti-pattern list. No card grids, gradients, gauges, rings, sparklines, list stagger, digit count-up, or bounce.
- No new PHP or npm dependency; no database, ingest, alert-evaluation, permission, or auth-flow changes.
- Interactive transitions are ≤200ms. The 1.4s opacity loop is allowed only for the Waiting page while no sample exists.
- Honour `prefers-reduced-motion: reduce`; no motion is required to understand or operate anything.
- Touch targets are at least 44×44px on coarse pointers; tables/cards preserve critical values and actions on mobile.
- Internal links use named routes. Copy is English sentence case. Missing values render `—`.
- Do not adopt `wire:navigate`, add a command palette, add export, or convert memory/disk/load thresholds.
- Tests: PHP with `./tools/php.sh php artisan test <path>`; JS with `npm run test:js`; build with `npm run build`.

## Review Focus

- **Zero servers or no samples:** composition, summaries, and charts must render an honest empty state without `NaN`, zero-width dividers, or misleading thresholds.
- **Sparse or partial chart data:** gaps stay gaps in the plot and `—` in the data table; no missing point becomes zero.
- **Narrow screen with long records:** 390px cards and Alert Settings fields never force page overflow or hide the save/actions.
- **Reduced motion and keyboard use:** menus/drawer still open, close, trap/return focus, and show state without animation.
- **Threshold configuration changes:** disabling a rule or server alerts, or overriding a threshold, changes or removes chart lines on the next render.

---

### Task 1: Shared UI primitives and motion foundation

**Files:**
- Create: `resources/views/components/ui/page.blade.php`
- Create: `resources/views/components/ui/page-header.blade.php`
- Create: `resources/views/components/ui/tabs.blade.php`
- Create: `resources/views/components/ui/table-surface.blade.php`
- Create: `resources/views/components/ui/summary-strip.blade.php`
- Create: `resources/views/components/ui/metric-item.blade.php`
- Create: `resources/views/components/ui/form-section.blade.php`
- Create: `resources/views/components/ui/sticky-actions.blade.php`
- Create: `resources/views/components/ui/notice.blade.php`
- Create: `resources/views/components/ui/copy-button.blade.php`
- Create: `resources/js/ui.js`
- Modify: `resources/css/app.css`
- Modify: `resources/js/app.js`
- Test: `tests/Feature/Ui/UiPrimitivesTest.php`
- Test: `tests/js/ui.test.js`

**Interfaces:**
- Consumes: existing tokens and `.primary-button`, `.secondary-button`, `.field`, `.icon-button`.
- Produces:
  - `<x-ui.page width="wide|document">`; CSS `.page-shell--wide` max 1440px, `.page-shell--document` max 1120px.
  - `<x-ui.page-header title="..." summary="...">` with actions slot, one `<h1>`.
  - `<x-ui.tabs label="...">` rendering a `<nav aria-label>` with `data-tabs`, `[data-tab-indicator]`, and slot items using class `.tab`.
  - `<x-ui.table-surface>` with `toolbar` slot and default slot; `<x-ui.summary-strip>` rendering a responsive 2/3/6-column `<dl>`; `<x-ui.metric-item label value meta>` rendering `<dt>/<dd>` metrics with optional semantic dot; `<x-ui.form-section title description>`; `<x-ui.sticky-actions>`; `<x-ui.notice tone="neutral|warning|critical|success">`; `<x-ui.copy-button target="element-id" label="Copy">` using existing `data-copy-target`.
  - `resources/js/ui.js`: `tabIndicatorGeometry(active, container) -> {x, width}`, `initTabs(root = document) -> void`, `flashElement(element) -> void`, `initLiveValues(root = document) -> void`.
  - CSS motion tokens `--motion-fast: 120ms`, `--motion-medium: 160ms`, `--motion-slow: 200ms`, `--ease-out: cubic-bezier(0.2, 0, 0, 1)`.

- [ ] **Step 1: Write failing primitive tests**

In `tests/Feature/Ui/UiPrimitivesTest.php`, use Blade rendering and assert: wide/document shells carry the right class; page header has exactly one `h1` and actions slot; tabs have `aria-label` plus `data-tabs` and indicator; copy button carries `data-copy-target`; notice tone maps to the semantic border/text class; table surface renders toolbar and body slots; summary strip renders metrics as `dt`/`dd` pairs.

- [ ] **Step 2: Run the test and confirm it fails**

Run: `./tools/php.sh php artisan test tests/Feature/Ui/UiPrimitivesTest.php`  
Expected: FAIL because the components do not exist.

- [ ] **Step 3: Build the CSS and Blade primitives**

Add page, tab, table, form-section, sticky-action, notice, copy, and value-flash styles to `app.css`. Replace the reduced-motion block with a global rule that disables transitions, animations, and smooth scrolling under `prefers-reduced-motion: reduce`. Make `.tab` a 44px-high target on coarse pointers and reserve an absolutely positioned 2px underline; its transform uses the medium token.

- [ ] **Step 4: Add the UI JavaScript module**

Implement `tabIndicatorGeometry` from `active.offsetLeft - container.clientLeft` and `active.offsetWidth`. `initTabs` binds each `[data-tabs]` once, positions the indicator against `[aria-current="page"], [aria-pressed="true"]`, observes attribute/child changes with `MutationObserver`, recalculates on resize/font load, and scrolls the active tab into view with `block: 'nearest'` (behavior `auto` under reduced motion). `flashElement` toggles `.is-value-flash` and clears it on `animationend` or after 400ms. `initLiveValues` observes text changes inside `[data-live-value]` and calls `flashElement` only when text actually changes. Wire `initTabs` and `initLiveValues` from `DOMContentLoaded` and `livewire:navigated` in `app.js`.

- [ ] **Step 5: Add and run JS geometry tests**

In `tests/js/ui.test.js`, assert geometry returns offset delta and width for a stub active/container, and that `flashElement` adds and later removes `.is-value-flash` using a stub event target. Run: `npm run test:js`. Expected: PASS.

- [ ] **Step 6: Run PHP tests and commit**

Run: `./tools/php.sh php artisan test tests/Feature/Ui/UiPrimitivesTest.php`  
Expected: PASS. Then:

```bash
git add resources/views/components/ui resources/css/app.css resources/js/ui.js resources/js/app.js tests/Feature/Ui/UiPrimitivesTest.php tests/js/ui.test.js
git commit -m "feat: add shared UI primitives and motion foundation"
```

---

### Task 2: Consistent tabs and separated toolbars

**Files:**
- Modify: `resources/views/livewire/servers/server-table.blade.php`
- Modify: `resources/views/livewire/servers/show.blade.php`
- Modify: `resources/views/livewire/alerts/index.blade.php`
- Modify: `resources/views/livewire/settings/nav.blade.php`
- Test: `tests/Feature/Ui/TabsAndToolbarsTest.php`
- Test: `tests/Feature/Ui/AlertCenterTest.php` (update if needed from Step 4)

**Interfaces:**
- Consumes: `<x-ui.tabs>`, `.tab`, `initTabs`.
- Produces: route tabs use `<a aria-current="page">`; local filter tabs use `<button aria-pressed="true">`; filter selects live in `[data-table-toolbar]`, outside `[data-tabs]`.

- [ ] **Step 1: Write failing tab/toolbar assertions**

Assert server status, server detail, alert status, alert detail? (no tabs), settings nav, and performance range strips render one `data-tabs` container each. Assert alerts severity/server selects are inside `data-table-toolbar` and not inside `data-tabs`. Assert settings nav still has `aria-label="Settings sections"` and active links use `aria-current="page"`.

- [ ] **Step 2: Run tests and confirm failure**

Run: `./tools/php.sh php artisan test tests/Feature/Ui/TabsAndToolbarsTest.php`  
Expected: FAIL on missing `data-tabs`/toolbar separation.

- [ ] **Step 3: Migrate each tab strip**

Replace the repeated tab markup with `<x-ui.tabs>`, preserve counts, active states, `wire:click`/`href` behavior, and horizontal overflow. Move alert selects to a separate wrapping toolbar under the tabs. Keep provider/search as a toolbar for the server table. For server detail ranges, active range uses `aria-pressed="true"` and keeps current Livewire actions.

- [ ] **Step 4: Run page tests and update assertions**

Run: `./tools/php.sh php artisan test tests/Feature/Ui/TabsAndToolbarsTest.php tests/Feature/Ui/SettingsTest.php tests/Feature/Ui/AlertCenterTest.php tests/Feature/Ui/ServersIndexTest.php tests/Feature/Ui/ServerDetailTest.php`  
Expected: PASS after updating only assertions that relied on the old static tab markup. All functional assertions must remain unchanged.

- [ ] **Step 5: Commit**

```bash
git add resources/views/livewire/servers/server-table.blade.php resources/views/livewire/servers/show.blade.php resources/views/livewire/alerts/index.blade.php resources/views/livewire/settings/nav.blade.php tests/Feature/Ui
git commit -m "feat: unify tabs and separate table toolbars"
```

---

### Task 3: Table surfaces and mobile record rows

**Files:**
- Modify: `resources/css/app.css`
- Modify: `resources/views/livewire/alerts/index.blade.php`
- Modify: `resources/views/livewire/activity/index.blade.php`
- Modify: `resources/views/livewire/settings/users.blade.php`
- Modify: `resources/views/livewire/servers/tokens.blade.php`
- Modify: `resources/views/livewire/settings/deleted-servers.blade.php`
- Modify: `resources/views/livewire/servers/server-table.blade.php`
- Modify: `resources/views/livewire/alerts/show.blade.php` (delivery table surface only)
- Test: `tests/Feature/Ui/ResponsiveTablesTest.php`
- Modify tests only if markup expectations change: `tests/Feature/Ui/AlertCenterTest.php`, `ActivityTest.php`, `UserManagementTest.php`, `TokenManagementTest.php`, `DeletedServersTest.php`, `ServersIndexTest.php`, `ServerDetailTest.php`

**Interfaces:**
- Consumes: `<x-ui.table-surface>`, `x-ui.notice`, existing `x-status` and server table mobile-card pattern.
- Produces: `.data-table`, `.table-desktop`, `.mobile-record-list`, `.mobile-record`, `.mobile-record__pair` CSS. Below 768px `.table-desktop` is hidden and `.mobile-record-list` is shown; above it, the reverse.

- [ ] **Step 1: Write failing responsive-table tests**

For Alerts, Activity, Users, Tokens, and Deleted Servers, render a record and assert the response contains `data-mobile-list` plus a record carrying identifying values and action controls. Assert every desktop table has a screen-reader `<caption>`. Assert server cards remain present.

- [ ] **Step 2: Run test and confirm failure**

Run: `./tools/php.sh php artisan test tests/Feature/Ui/ResponsiveTablesTest.php`  
Expected: FAIL because the five pages lack mobile record lists and captions.

- [ ] **Step 3: Apply the shared table surface and captions**

Wrap each table in `<x-ui.table-surface>`, add `<caption class="sr-only">`, use `.data-table` for header/hover/numeric alignment, and replace missing empty values with `—`. Do not change columns, filters, forms, or action semantics on desktop.

- [ ] **Step 4: Add mobile records**

For each listed page, add a `<div data-mobile-list class="mobile-record-list md:hidden">` rendering one `<article class="mobile-record">` per item. Preserve: alert severity/status/title/server/age/link; activity time/action/actor/target/IP/metadata; user name/email/role/status/last sign-in/actions; token prefix/status/label/dates/actions; deleted server name/deleted time/purge time/purge form. Inline confirm/reset forms remain inside the relevant mobile record and remain operable. Show inline destructive confirmations in an `x-ui.notice tone="critical"` with the confirm/cancel controls inside it, and move focus to the confirmation input/button when it opens. Hide the desktop wrapper with `.table-desktop`.

- [ ] **Step 5: Run related UI tests and commit**

Run: `./tools/php.sh php artisan test tests/Feature/Ui/ResponsiveTablesTest.php tests/Feature/Ui/AlertCenterTest.php tests/Feature/Ui/ActivityTest.php tests/Feature/Ui/UserManagementTest.php tests/Feature/Ui/TokenManagementTest.php tests/Feature/Ui/DeletedServersTest.php tests/Feature/Ui/ServersIndexTest.php tests/Feature/Ui/ServerDetailTest.php`  
Expected: PASS.

```bash
git add resources/css/app.css resources/views/livewire resources/views/components tests/Feature/Ui
git commit -m "feat: unify table surfaces and add mobile records"
```

---

### Task 4: Dashboard operational signal

**Files:**
- Modify: `app/Fleet/FleetState.php`
- Modify: `app/Services/FleetSummary.php`
- Modify: `app/Livewire/Dashboard.php`
- Create: `resources/views/components/fleet-composition.blade.php`
- Modify: `resources/views/livewire/dashboard.blade.php`
- Test: `tests/Feature/Fleet/FleetStateTest.php`
- Test: `tests/Feature/Ui/DashboardTest.php`

**Interfaces:**
- Consumes: `FleetState::summary()` online predicate; `<x-ui.page>`, `<x-ui.page-header>`, `[data-live-value]`, `flashElement`.
- Produces: `FleetState::summary()` and `FleetSummary::summary()` add `healthy:int, warning:int, critical:int, unknown:int`, always summing to `total`. `<x-fleet-composition :counts="$summary" />` accepts those keys and renders four segments, non-zero legend entries, and an `sr-only` sentence naming every count and total.

- [ ] **Step 1: Write failing composition tests**

In `FleetStateTest`, create reporting `ok`, reporting `warning`, reporting `critical`, stale-with-critical-health, offline, never-seen, and online-unknown-health servers. Assert `healthy + warning + critical + unknown === total`, exact partition counts (non-reporting and unrecognised health count as `unknown`), and all-zero composition for an empty fleet. In `DashboardTest`, assert the page renders a fleet composition with accessible total text, zero-fleet copy "No servers yet", and that Activity appears after the server table/rail (`data-dashboard-activity`).

- [ ] **Step 2: Run tests and confirm failure**

Run: `./tools/php.sh php artisan test tests/Feature/Fleet/FleetStateTest.php tests/Feature/Ui/DashboardTest.php`  
Expected: FAIL on missing keys, component, and activity placement.

- [ ] **Step 3: Extend the existing summary query**

Add the four counts to the same `FleetState::summary()` SQL query using the existing online predicate. Classify reporting rows by `health` (`ok`, `warning`, `critical`) and compute `unknown = total - healthy - warning - critical`. Update PHPDoc shapes in FleetState, FleetSummary, and Dashboard. Do not add a query or cache key.

- [ ] **Step 4: Build the composition component and dashboard layout**

Create `x-fleet-composition` with four segments width-percentage inline styles (omit zero/zero-total widths), semantic classes, legend, and an sr-only text fallback. Use `aria-hidden="true"` on the visual bar. In Dashboard, use `<x-ui.page>`, `<x-ui.page-header>`, and `<x-ui.tabs>`-free layout; state freshness once as `Last sample HH:MM:SS WIB` (include date when not today) or `No samples yet`. Add `data-live-value` to freshness and summary numbers. Put semantic dot+label text in the Attention, Not reporting, and Open alerts meta lines without recolouring whole blocks. Move Activity out of the rail to `<section data-dashboard-activity>` below the main grid, preserving audit data and permissions.

- [ ] **Step 5: Run dashboard tests and commit**

Run: `./tools/php.sh php artisan test tests/Feature/Fleet/FleetStateTest.php tests/Feature/Ui/DashboardTest.php`  
Expected: PASS.

```bash
git add app/Fleet/FleetState.php app/Services/FleetSummary.php app/Livewire/Dashboard.php resources/views/components/fleet-composition.blade.php resources/views/livewire/dashboard.blade.php tests/Feature/Fleet/FleetStateTest.php tests/Feature/Ui/DashboardTest.php
git commit -m "feat: add fleet status composition and dashboard signal"
```

---

### Task 5: Chart data model and accessible alternative

**Files:**
- Create: `resources/js/chart-data.js`
- Modify: `app/Servers/ServerDetailPresenter.php`
- Modify: `app/Livewire/Servers/Show.php`
- Modify: `resources/views/components/series-chart.blade.php`
- Test: `tests/js/chart-data.test.js`
- Test: `tests/Unit/Servers/ServerDetailPresenterTest.php`

**Interfaces:**
- Consumes: `SettingsRepository::get()`, existing chart definitions and `mergePoints` shape `{x, values[]}` from `charts.js`, `formatMetricValue` from `chart-format.js`.
- Produces:
  - `ServerDetailPresenter::__construct(Server $server, SettingsRepository $settings)`; each chart gains `thresholds: list<array{value:int|float, label:string, tone:'warning'|'critical'}>`.
  - `downsampleIndices(count: number, maxRows = 24): number[]` includes first/last, unique, sorted.
  - `buildChartTable(merged, series, formatValue, formatTime, maxRows = 24) -> {rows: Array<{time: string, cells: string[]}>, total: number, sampled: boolean}`; null cells become `—`.
  - `seriesStats(merged, series, formatValue) -> Array<{label: string, latest: string, min: string, max: string}>`; nulls ignored; empty series yield `—`.

- [ ] **Step 1: Write failing chart-data and presenter tests**

In `chart-data.test.js`, assert: 60 points downsample to 24 with first/last preserved and no duplicates; short data keeps all rows; null becomes `—`; stats ignore null and return `—` for empty input. In `ServerDetailPresenterTest`, assert CPU chart has effective warning/critical thresholds (override beats config), other charts have `[]` even when memory/disk thresholds exist, multi-series charts have `[]`, and disabling `cpu_high` or setting server `alerts_enabled=false` yields `[]`.

- [ ] **Step 2: Run tests and confirm failure**

Run: `npm run test:js` and `./tools/php.sh php artisan test tests/Unit/Servers/ServerDetailPresenterTest.php`  
Expected: FAIL because `chart-data.js`, thresholds, and new constructor do not exist.

- [ ] **Step 3: Implement chart data helpers and presenter thresholds**

Implement `chart-data.js` as pure exports. Inject `SettingsRepository` into `ServerDetailPresenter` and update `Livewire/Servers/Show.php` construction. Add a private CPU-threshold helper: return `[]` unless server alerts are enabled, `cpu_high` is enabled, and the chart is the single-series CPU percent chart; otherwise read the effective `warning`/`critical` values and return `Warning`/`Critical` entries. Keep all other chart thresholds empty.

- [ ] **Step 4: Extend the series-chart component markup**

Add `data-chart-legend` with a `[data-series-latest]` span per series; render threshold labels when present; add `data-chart-thresholds` JSON; add `data-chart-summary` visually hidden text; add a collapsed `<details data-chart-table>` with `<table>` caption/head/body placeholders and an initial caption such as "Chart data". Keep server-rendered `$chart['summary']` and existing loading/error/empty/noscript states. Do not add inline event handlers.

- [ ] **Step 5: Run tests and commit**

Run: `npm run test:js` and `./tools/php.sh php artisan test tests/Unit/Servers/ServerDetailPresenterTest.php tests/Feature/Ui/ServerDetailTest.php`  
Expected: PASS after updating presenter construction in existing tests.

```bash
git add resources/js/chart-data.js app/Servers/ServerDetailPresenter.php app/Livewire/Servers/Show.php resources/views/components/series-chart.blade.php tests/js/chart-data.test.js tests/Unit/Servers/ServerDetailPresenterTest.php tests/Feature/Ui/ServerDetailTest.php
git commit -m "feat: add chart thresholds and accessible data helpers"
```

---

### Task 6: Chart rendering, motion, and server-detail integration

**Files:**
- Modify: `resources/js/charts.js`
- Modify: `resources/js/chart-format.js` (only if a shared threshold formatter is needed)
- Modify: `resources/views/livewire/servers/show.blade.php` (all six tabs are rendered here; Overview, Performance, Alerts, and History are inline)
- Modify: `resources/views/livewire/servers/tabs/panel.blade.php`
- Modify: `resources/views/livewire/servers/tabs/modules.blade.php`
- Test: `tests/js/chart-data.test.js` (extend if rendering options are extracted)
- Test: `tests/Feature/Ui/ServerDetailTest.php`

**Interfaces:**
- Consumes: chart helpers and `thresholds` from Task 5; `x-ui.*` primitives; existing `updateSeriesChart`, `initSeriesCharts`, theme refresh.
- Produces: charts display latest legend values, threshold lines, crosshair, min/max summary, and data table; single-series charts receive a flat low-opacity fill; first animation 200ms/update 180ms, or zero under reduced motion.

- [ ] **Step 1: Write failing server-detail assertions**

Assert server detail pages use the shared shell/header, show `Data as of` once per tab, put chart data tables inside `<details>`, render chart threshold metadata for CPU, use table surfaces/captions in Panel/Modules/Alerts, and retain all existing tab/range/polling behavior.

- [ ] **Step 2: Run test and confirm failure**

Run: `./tools/php.sh php artisan test tests/Feature/Ui/ServerDetailTest.php`  
Expected: FAIL on missing shared structure/table surfaces.

- [ ] **Step 3: Upgrade Chart.js rendering**

In `charts.js`: parse `data-chart-thresholds`; add a `beforeDatasetsDraw`/`afterDatasetsDraw` plugin drawing 1px dashed semantic horizontal lines; add a hover crosshair plugin; update legend latest values from the last non-null point; call `seriesStats`/`buildChartTable` to fill the visually hidden summary and table (caption notes original sample count when sampled); update summary/table together after each fetch. Use solid low-opacity fill only when the chart has one dataset; keep `tension: 0` and gap behaviour. Set chart animation duration 200 on initial render and 180 on update, zero when `matchMedia('(prefers-reduced-motion: reduce)')` matches; no animation when a refresh has identical data.

- [ ] **Step 4: Migrate server detail to shared structure**

Wrap the show page and all six inline tabs in the shared page/header/summary-strip classes, keep the existing actions, and use table surfaces plus captions for Panel/Modules/Alerts. Give multi-field rows in those three tabs the same mobile record fallback as Task 3 (key/value facts may remain definition lists). Keep tab navigation and the existing single `Data as of` line per tab. Do not remove polling/realtime attributes. Ensure only single-series charts get area fill and no threshold UI appears without metadata.

- [ ] **Step 5: Run tests and commit**

Run: `npm run test:js` and `./tools/php.sh php artisan test tests/Feature/Ui/ServerDetailTest.php tests/Feature/Ui/PanelMetricsTest.php`  
Expected: PASS.

```bash
git add resources/js/charts.js resources/js/chart-format.js resources/views/livewire/servers tests/js tests/Feature/Ui
git commit -m "feat: enrich charts and align server detail surfaces"
```

---

### Task 7: Alert Settings information architecture

**Files:**
- Modify: `resources/views/livewire/settings/alert-settings.blade.php`
- Modify: `resources/views/livewire/settings/nav.blade.php` (active section/nav integration)
- Test: `tests/Feature/Ui/AlertSettingsLayoutTest.php`

**Interfaces:**
- Consumes: existing Livewire properties/actions `save`, `sendTestEmail`, `sendTestTelegram`; `<x-ui.form-section>`, `<x-ui.sticky-actions>`, `<x-ui.tabs>` where appropriate.
- Produces: four native `<details>` groups with exact headings `Availability`, `Resource pressure`, `Hardware and services`, `Modules and security`; top anchor nav `Rules`, `Email`, `Telegram`; sticky save bar showing `Unsaved changes` when dirty; error group carries `data-has-error="true"` and renders `open`.

- [ ] **Step 1: Write failing Alert Settings tests**

Render the admin page and assert each of the 14 rule labels appears exactly once under its specified heading and in order. Assert top anchors `#alert-rules`, `#alert-email`, `#alert-telegram`, group summaries, and `data-unsaved-bar` exist. Submit an invalid CPU warning value through Livewire and assert validation fails, the Resource pressure group has `data-has-error="true"` and `open`, the error remains visible, and the invalid field/group receives focus after morph. Confirm saving valid values still persists and clears status as before.

- [ ] **Step 2: Run test and confirm failure**

Run: `./tools/php.sh php artisan test tests/Feature/Ui/AlertSettingsLayoutTest.php`  
Expected: FAIL because groups/anchors/error markup do not exist.

- [ ] **Step 3: Rebuild the form layout**

Place section nav above the form. Group rule markup under the four `<details>` elements; compute group error state from `$errors` for each group's rule keys and add `open` plus the error data attribute. Give each group an enabled-rule count in its summary. Within groups, keep each rule's existing inputs and wire bindings; show threshold fields compactly only when that rule is enabled (submitted values remain intact). Add id anchors to Rules, Email, and Telegram blocks. Group chevrons rotate via CSS; no height animation.

- [ ] **Step 4: Add the sticky save bar with dirty state**

Move Save into `<x-ui.sticky-actions>` at the bottom of the form. Add a small Alpine state on the form that compares current form values to initial values and updates a text indicator to `Unsaved changes` or `No unsaved changes`; keep Save enabled except during an existing request state. On validation failure, open the affected group if closed and move focus to its first invalid field after the error response lands (using `$errors` keys and `$nextTick`). Ensure on mobile the bar respects safe-area padding and does not cover the last field (add bottom padding equal to bar height).

- [ ] **Step 5: Run tests and commit**

Run: `./tools/php.sh php artisan test tests/Feature/Ui/AlertSettingsLayoutTest.php tests/Feature/Ui/SettingsTest.php`  
Expected: PASS.

```bash
git add resources/views/livewire/settings/alert-settings.blade.php resources/views/livewire/settings/nav.blade.php tests/Feature/Ui/AlertSettingsLayoutTest.php
git commit -m "feat: reorganize alert settings with grouped rules"
```

---

### Task 8: Server forms, settings index, guide, and auth truthfulness

**Files:**
- Modify: `resources/views/livewire/servers/create.blade.php`
- Modify: `resources/views/livewire/servers/edit.blade.php`
- Modify: `resources/views/servers/token-reveal.blade.php`
- Modify: `resources/views/livewire/settings/index.blade.php`
- Modify: `resources/views/livewire/settings/profile.blade.php`
- Modify: `resources/views/livewire/settings/two-factor.blade.php`
- Modify: `resources/views/servers/snapshot.blade.php`
- Modify: `resources/views/agent/guide.blade.php`
- Modify: `resources/views/layouts/guest.blade.php`
- Modify: `resources/views/auth/login.blade.php`
- Modify: `resources/views/auth/forgot-password.blade.php`
- Modify: `resources/views/auth/reset-password.blade.php`
- Modify: `resources/views/auth/confirm-password.blade.php`
- Modify: `resources/views/auth/two-factor-challenge.blade.php` (only if they render the shared guest footer)
- Delete (after grep confirms no references): `resources/views/auth/_styles.blade.php`
- Modify tests: `tests/Feature/Ui/CreateServerTest.php`, `AgentGuideTest.php`, `AuthViewsTest.php`, `LayoutTest.php`, `SettingsTest.php`

**Interfaces:**
- Consumes: `<x-ui.page>`, `<x-ui.page-header>`, `<x-ui.form-section>`, `<x-ui.sticky-actions>`, `<x-ui.notice>`, `<x-ui.copy-button>`.
- Produces: consistent document/wide shells, truthful guest/auth links, copy controls in Agent guide, locally checkable install steps, labelled full-row Settings index entries, named-route security links.

- [ ] **Step 1: Write failing content/structure tests**

Assert: Settings index and nav use `route('settings.security')`; Agent guide has a `data-copy-target` button for every command block; token reveal has three local-only checkbox inputs with labels (not persisted); Create/Edit server use shared form sections and sticky actions on mobile; Profile, Security, and Snapshot use the shared page shell; login no longer contains `Read the access policy`; guest footer contains the real Agent guide route and no plain `Changelog` text; no view references `auth._styles`.

- [ ] **Step 2: Run tests and confirm failure**

Run: `./tools/php.sh php artisan test tests/Feature/Ui/CreateServerTest.php tests/Feature/Ui/AgentGuideTest.php tests/Feature/Ui/AuthViewsTest.php tests/Feature/Ui/LayoutTest.php tests/Feature/Ui/SettingsTest.php`  
Expected: FAIL on the old markup/content.

- [ ] **Step 3: Migrate forms and document pages**

Apply shared shells/headers/form sections to Create/Edit, Profile, Security, and Snapshot (document shell for profile/security, wide shell for snapshot). In Create/Edit, add an accessible 3-step indicator with completed/current/upcoming states and a sticky mobile action bar without changing validation or submission. Keep Security's existing sections and forms intact under the shared shell/section headings. In token reveal, replace the static squares with visually consistent local checkboxes whose checked state marks the step complete (no server call). In Agent guide, replace each `<pre>` copy affordance with `<x-ui.copy-button target="...">` and give each pre a unique id; keep commands/copy text unchanged.

- [ ] **Step 4: Fix settings, guest, and auth affordances**

On Settings index, group rows into Account / Operations / Data, make each row a full-row link with hover and trailing chevron, preserving role visibility. Use `route('settings.security')` everywhere. On guest/auth pages, link only real destinations (Agent guide); remove the fake policy sentence and non-functional Changelog text. Verify with grep that `_styles.blade.php` is unused, then delete it.

- [ ] **Step 5: Run tests and commit**

Run: `./tools/php.sh php artisan test tests/Feature/Ui/CreateServerTest.php tests/Feature/Ui/AgentGuideTest.php tests/Feature/Ui/AuthViewsTest.php tests/Feature/Ui/LayoutTest.php tests/Feature/Ui/SettingsTest.php`  
Expected: PASS.

```bash
git add resources/views resources/views/components tests/Feature/Ui
git rm resources/views/auth/_styles.blade.php
git commit -m "feat: align forms and content pages with operations ledger"
```

---

### Task 9: Navigation overlays, waiting state, and feedback motion

**Files:**
- Create: `resources/js/focus.js`
- Modify: `resources/js/app.js`
- Modify: `resources/css/app.css`
- Modify: `resources/views/layouts/app.blade.php`
- Modify: `resources/views/livewire/servers/waiting.blade.php`
- Modify: `resources/views/components/status-toast.blade.php`
- Test: `tests/js/focus.test.js`
- Test: `tests/Feature/Ui/LayoutTest.php`
- Test: `tests/Feature/Ui/WaitingPageTest.php`
- Test: `tests/Feature/Ui/UiPrimitivesTest.php` (copy label markup)

**Interfaces:**
- Consumes: existing sidebar/open-close functions, copy JS, toast markup.
- Produces:
  - `resources/js/focus.js`: `focusableElements(container) -> HTMLElement[]`, `nextFocusIndex(current, direction, length) -> number`.
  - Account menu button with `aria-expanded`, `aria-controls`, menu `role="menu"`; Escape, outside click, ArrowUp/ArrowDown/Home/End handling; focus returns to trigger.
  - Mobile sidebar as `role="dialog" aria-modal="true"` while open; background `inert`; focus trapped; focus returns to opener.
  - Waiting indicator `[data-waiting-indicator]`; breath class only while state is waiting; CSS animation 1.4s opacity loop, removed on timeout/connected/hidden/offscreen/reduced motion.
  - `.is-value-flash` / toast/copy transitions use only motion tokens; `.icon-button` gains a 44px hit area on coarse pointers.

- [ ] **Step 1: Write failing focus and markup tests**

In `focus.test.js`, assert `focusableElements` excludes disabled/hidden/negative-tabindex elements and `nextFocusIndex` wraps in both directions. In `LayoutTest`, assert account trigger/menu ARIA and mobile dialog attributes exist. In `WaitingPageTest`, assert waiting state renders `data-waiting-indicator` and timed-out/connected do not. In `UiPrimitivesTest`, assert copy label is in `[data-copy-label]` so icons survive label swaps.

- [ ] **Step 2: Run tests and confirm failure**

Run: `npm run test:js` and `./tools/php.sh php artisan test tests/Feature/Ui/LayoutTest.php tests/Feature/Ui/WaitingPageTest.php tests/Feature/Ui/UiPrimitivesTest.php`  
Expected: FAIL on missing helpers/attributes.

- [ ] **Step 3: Implement accessible overlays and focus handling**

Replace `<details>` account menu with a button + panel controlled by `aria-expanded`. Wire click, outside click, Escape, and arrow traversal; close returns focus. Update sidebar open/close to set `aria-modal`, toggle `inert` on the main shell, remember the opener, trap Tab with `focus.js`, and restore focus on close. Keep localStorage state and the 200ms drawer transition.

- [ ] **Step 4: Finish feedback motion and hit areas**

Add waiting-state markup/classes; use a CSS keyframe only on that dot, disabled under reduced motion. Use `IntersectionObserver` to pause when offscreen and remove when state leaves waiting. Add toast/copy/drawer/menu transitions from the motion table and hover/focus 120ms transitions. Preserve copy aria-live announcement and update only `[data-copy-label]`. Extend `.icon-button` and compact links/buttons with coarse-pointer 44px hit area without changing visual size. Respect reduced motion everywhere.

- [ ] **Step 5: Run tests and commit**

Run: `npm run test:js` and `./tools/php.sh php artisan test tests/Feature/Ui/LayoutTest.php tests/Feature/Ui/WaitingPageTest.php tests/Feature/Ui/UiPrimitivesTest.php`  
Expected: PASS.

```bash
git add resources/js/focus.js resources/js/app.js resources/css/app.css resources/views/layouts/app.blade.php resources/views/livewire/servers/waiting.blade.php resources/views/components/status-toast.blade.php tests/js/focus.test.js tests/Feature/Ui
git commit -m "feat: add accessible navigation overlays and feedback motion"
```

---

### Task 10: Contract updates and full verification

**Files:**
- Modify: `docs/design/DESIGN.md`
- Modify: `docs/analysis/2026-11-25-review-noc-center.md`
- Create: `docs/analysis/2026-12-28-visual-recalibration-verification.md`

**Interfaces:**
- Consumes: all prior tasks.
- Produces: design contract matching the shipped behavior; backlog reflects completed NOC-302/FE-04/remaining FE-06 items; verification record with commands and structured checks.

- [ ] **Step 1: Update the design contract**

Amend §6.2 to describe fleet search (no command palette yet), §6.5 to describe the moving tab underline and separate toolbars, §8 to state the single waiting-indicator exception to the 200ms rule, and §9 with the motion table and reduced-motion rule. Do not weaken the anti-pattern list or colour/type rules.

- [ ] **Step 2: Update the backlog**

Mark NOC-302 complete in `docs/analysis/2026-11-25-review-noc-center.md` and note FE-04 is covered by it; annotate remaining literal links resolved in this work. Leave NOC-201/203/204/205/304 open and unchanged.

- [ ] **Step 3: Run the full automated suite**

Run: `./tools/test.sh`  
Expected: Pint and all PHPUnit tests pass.  
Run: `npm run test:js`  
Expected: all Node tests pass.  
Run: `npm run build`  
Expected: Vite build completes with no errors.

- [ ] **Step 4: Record structural and manual checks**

Create `docs/analysis/2026-12-28-visual-recalibration-verification.md` recording test/build results and a checklist for: 1440/1024/768/390 light+dark review of every route in spec scope; keyboard account menu and mobile drawer focus return; charts at zero/sparse/24+ points and with disabled thresholds; Alert Settings invalid-group auto-open; reduced-motion mode; no horizontal page overflow at 390px. Mark any item that could not be executed in the environment as `not run — needs browser`, not passed. Do not claim visual checks that were not performed.

- [ ] **Step 5: Commit**

```bash
git add docs/design/DESIGN.md docs/analysis/2026-11-25-review-noc-center.md docs/analysis/2026-12-28-visual-recalibration-verification.md
git commit -m "docs: record visual recalibration contract and verification"
```
