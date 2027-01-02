# NOC Center UI/UX Fixes Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Apply the verified UI/UX review fixes — trustworthy system status, visible freshness/failure feedback, responsive tables and charts, clearer alerts/token flows, and accessible touch/pressed states — without regressing the existing design contract.

**Architecture:** Keep Blade + Livewire + vanilla ES modules. Add small, testable services/helpers (`SystemHealth`, `connection-status.js`, `ui.js` scroll-spy) instead of piling logic into layouts. Reuse existing Livewire polling and CSS tokens. Master–detail alerts, a new audit-log route, and broader visual redesigns stay deferred because they are structural changes beyond this pass.

**Tech Stack:** Laravel 13, Livewire 4, Blade, Tailwind 4 + custom CSS tokens, Chart.js 4.6, Node test runner, PHPUnit.

**Spec:** `docs/design/DESIGN.md` and `docs/analysis/2027-01-02-ui-ux-review.md`.

## Global Constraints

- Preserve `DESIGN.md`: operations ledger, quiet editorial UI, hairline structure, semantic colour only, no new card grids/ornaments.
- Minimum touch target 44×44 on coarse pointers; motion ≤200ms except the existing waiting breath; honour `prefers-reduced-motion`.
- Status is never colour-only; live regions announce explicit results, not routine polls.
- English UI copy, sentence case, no exclamation marks; preserve existing API/token-security invariants.
- Do not modify `package-lock.json` except through intentional dependency changes (none expected).
- Use TDD: write the failing test first, watch it fail for the right reason, implement minimally, rerun.

## Review Focus

- Missing server/empty fleet data must render `—` and never `0` or NaN.
- A failed poll/realtime connection must remain visible until the next successful request, and clear on success.
- Long tokens, hostnames, and labels must not force horizontal page overflow at 390px or break the 56px token box.
- Existing alert actions (`Acknowledge`, `Resolve`) and token security/one-time reveal semantics must not change behavior.
- Screen-reader labels for toggles must not contradict `aria-pressed`.

---

### Task 1: Real system health, login footer, title, toggle semantics, copy feedback

**Files:**
- Create: `app/Services/SystemHealth.php`
- Modify: `resources/views/layouts/guest.blade.php`
- Modify: `resources/views/auth/login.blade.php`
- Modify: `resources/views/layouts/app.blade.php`
- Modify: `resources/js/app.js`
- Test: `tests/Feature/Auth/SystemHealthTest.php` (new), `tests/Feature/Ui/LayoutTest.php`

**Interfaces:**
- `App\Services\SystemHealth::check(): array{state: 'online'|'warning'|'critical', label: string, checked_at: \Carbon\CarbonImmutable}`
- Theme toggle buttons: fixed `aria-label="Dark theme"` + `aria-pressed` reflecting dark state; JS only updates `aria-pressed`.
- Copy feedback duration: 2000ms (export `COPY_FEEDBACK_MS = 2000` from `resources/js/ui.js` and use in `app.js`).

- [ ] **Step 1: Write failing tests** — SystemHealth success/failure via container mock on `/login`; login h1 uses 24px; guest footer contains `Last check` and timezone; theme toggle has fixed label; JS test asserts `COPY_FEEDBACK_MS === 2000`.
- [ ] **Step 2: Run tests, confirm RED.**
- [ ] **Step 3: Implement `SystemHealth`**, inject in guest layout (`@inject`), render real status + `Last check HH:MM:SS WIB` + version + timezone. In degraded/failure states never render “All systems operational”. Change login title to `text-[24px] leading-8`.
- [ ] **Step 4: Fix toggle semantics** in app/guest layouts and `applyTheme()`; change copy timeout to shared constant (reset pending timer per button).
- [ ] **Step 5: Run tests + JS tests, confirm GREEN.**

### Task 2: Freshness and connection feedback

**Files:**
- Create: `resources/js/connection-status.js`
- Modify: `resources/js/realtime.js`, `resources/js/app.js`, `resources/js/refresh-progress.js` (hook composition if needed)
- Modify: `resources/views/layouts/app.blade.php` (global connection banner)
- Modify: `resources/views/livewire/dashboard.blade.php` (freshness line)
- Modify: `resources/views/livewire/servers/server-table.blade.php` (footer freshness)
- Modify: `resources/views/livewire/servers/show.blade.php` (summary strip `live`)
- Test: `tests/js/connection-status.test.js` (new), `tests/Feature/Ui/DashboardTest.php`, `tests/Feature/Ui/ServerDetailTest.php`

**Interfaces:**
- `setConnectionStatus(el, state, message)` pure helper in `connection-status.js`; states `ok | degraded | offline`.
- Livewire `commit` hook failure shows banner `Connection lost — showing the last data received. Retrying automatically.`; next successful commit hides it.
- Realtime `unavailable` while enabled also shows `Realtime unavailable — falling back to polling.`; disabled realtime stays silent (polling normal).

- [ ] **Step 1: Write failing tests** for pure banner helper + Livewire fail/success transitions + dashboard `data-freshness` + table footer `data-fleet-freshness` + detail `data-live-value`.
- [ ] **Step 2: RED.**
- [ ] **Step 3: Implement module** and wire hooks; render hidden banner with `role="status" aria-live="polite"` in layout; dispatch realtime status custom event without console-only failures.
- [ ] **Step 4: Add dashboard freshness line** (`Data as of HH:MM:SS WIB · refreshes every 30s`), table footer `Updated HH:MM:SS WIB`, detail metric strip `:live="true"`.
- [ ] **Step 5: GREEN.**

### Task 3: Server table responsiveness, columns, search dedupe

**Files:**
- Modify: `resources/views/livewire/servers/server-table.blade.php`
- Modify: `app/Livewire/Servers/ServerTable.php`
- Modify: `resources/views/layouts/app.blade.php` (topbar search `md:block`; hidden below 768)
- Test: `tests/Feature/Ui/DashboardTest.php`, `tests/Feature/Ui/ServersIndexTest.php`, `tests/Feature/Ui/TabsAndToolbarsTest.php`

**Interfaces:**
- Desktop table columns: Status, Server, CPU, Mem, Disk, Load, Last sample, Issues. No Provider/Mail queue columns; no usage bars.
- ≥1024 (`lg`): all 8 columns; 768–1023 (`md`): Status, Server, CPU, Mem, Disk, Issues (6 columns: Load and Last sample `hidden lg:table-cell`); `<768`: mobile cards unchanged.
- Table `w-full table-fixed` with no `min-w-[1040px]`; column width utilities allow Server to flex.
- Search dedupe: topbar search `hidden md:block`; in-table search wrapper `md:hidden`; keep same `q` binding.

- [ ] **Step 1: Update failing expectations/tests** for removed columns/usage bars, responsive header classes, no fixed min-width, and mutually exclusive search visibility.
- [ ] **Step 2: RED.**
- [ ] **Step 3: Implement table markup + remove thresholds/usage helpers** from ServerTable view/controller where unused (keep `FleetState::usageThresholds` untouched for service tests).
- [ ] **Step 4: Topbar/toolbar search visibility** fix; update `DashboardTest` old assertions (Provider, bars, mail queue) to new contract assertions.
- [ ] **Step 5: GREEN.**

### Task 4: Single-axis charts and in-place theme update

**Files:**
- Modify: `app/Servers/ServerDetailPresenter.php`
- Modify: `resources/views/livewire/servers/show.blade.php`
- Modify: `resources/js/charts.js`
- Test: `tests/Unit/Servers/ServerDetailPresenterTest.php`, `tests/Feature/Ui/ServerDetailTest.php`, `tests/js/charts-theme.test.js`

**Interfaces:**
- Overview charts keys: `resources`, `load`, `network` (no `load-network`, no `mixed`). Each has one y-axis; Load uses `load` unit; Network uses `rate` unit.
- `applySeriesChartTheme(root)` updates existing Chart.js options/colors from CSS variables and calls `update('none')`; `theme-changed` never fetches/recreates charts. Remove `loaded` dependency and `y1` support.

- [ ] **Step 1: Write failing tests** for three overview charts, all single-axis/format units, no `mixed` in presenter/views, and theme change calls `update('none')` without requery/mount/fetch.
- [ ] **Step 2: RED.**
- [ ] **Step 3: Split presenter overview charts** and update view to render Load + Network separately.
- [ ] **Step 4: Implement in-place chart theme refresh** (grid/tick/tooltip/dataset/threshold colors from current tokens), replace listener; remove mixed/y1 code.
- [ ] **Step 5: GREEN.**

### Task 5: Alert detail labels, focus, confirmations, scroll-spy

**Files:**
- Modify: `resources/views/livewire/alerts/show.blade.php`
- Modify: `resources/views/livewire/settings/alert-settings.blade.php`, `app/Livewire/Settings/AlertSettings.php`
- Modify: `resources/views/livewire/servers/tokens.blade.php`, `app/Livewire/Servers/Tokens.php`
- Modify: `resources/js/ui.js`, `resources/js/app.js` (if scroll-spy hookup)
- Test: `tests/Feature/Ui/AlertCenterTest.php`, `tests/Feature/Ui/AlertSettingsLayoutTest.php`, `tests/Feature/Ui/TokenManagementTest.php`, `tests/js/ui.test.js`

**Interfaces:**
- Alert detail uses `AlertRule::label()`/enums everywhere (header lead, timeline detail, state table), no raw `server_offline` / `Server_offline`.
- Resolve validation error focuses `#resolution_note` after Livewire DOM update.
- Telegram clear token uses inline confirmation (confirm/cancel state) instead of `wire:confirm`.
- Rotate token requires inline confirmation stating old token remains valid for configured grace window; cancel restores focus.
- Alert-settings anchor tabs update `aria-current` on scroll (`sectionForScroll(entries, scrollY, offset)` helper; scroll listener passive + rAF).

- [ ] **Step 1: Failing tests** for friendly labels, focus markup, no `wire:confirm`, inline clear state, rotate confirm state, scroll-spy helper.
- [ ] **Step 2: RED.**
- [ ] **Step 3: Implement alert label/focus**, inline confirmations, scroll-spy.
- [ ] **Step 4: GREEN.**

### Task 6: Token reveal completion

**Files:**
- Modify: `resources/views/servers/token-reveal.blade.php`
- Create: `resources/js/install-checklist.js` (or extend `app.js` with pure exported helpers)
- Create: `app/Http/Controllers/ServerStatusController.php` (or closure route)
- Modify: `routes/web.php`
- Test: `tests/Feature/Ui/CreateServerTest.php`, `tests/js/install-checklist.test.js`

**Interfaces:**
- One primary CTA (bottom `Open server`); remove top `View server` primary; keep secondary `Waiting for first sample`.
- Token box class `min-h-14` with wrapped mono text (≥56px at desktop, grows on mobile); copy button no fixed `h-9` (CSS handles 40/44).
- Checklist: `data-install-checklist` receives `data-install-key="server-id"`; `install-checklist.js` persists checks in localStorage, auto-checks first step after copy, and polls `GET /servers/{server}/status` every 5s while visible until `has_sample`; updates step 3 + status text in `aria-live` region. Stop polling on sample/timeout/hidden.
- Endpoint: auth + can(`manageTokens`?) Actually view permission: `Gate::authorize('view', $server)`; returns `{has_sample: bool, last_sample_at: ?string}` only, no token material. Ensure no-store.
- Update existing test `test_the_reveal_checklist_uses_local_checkboxes_for_each_step` to assert data hooks and no `wire:model` still.

- [ ] **Step 1: Failing tests** for single primary CTA, `min-h-14`, checklist data key, status endpoint auth/response/no-store, JS helper persistence/poll decisions.
- [ ] **Step 2: RED.**
- [ ] **Step 3: Implement endpoint + view + JS**; remove duplicate top primary.
- [ ] **Step 4: GREEN.**

### Task 7: Sidebar, CSS touch/pressed states, form helper consistency

**Files:**
- Modify: `resources/views/layouts/app.blade.php`
- Modify: `resources/css/app.css`
- Modify: `resources/views/livewire/servers/edit.blade.php`
- Modify: `app/Providers/AppServiceProvider.php` (view composer counts for sidebar)
- Test: `tests/Feature/Ui/LayoutTest.php`, `tests/Feature/Ui/TableLayoutTest.php` or new `tests/Feature/Ui/InteractionStatesTest.php`

**Interfaces:**
- Sidebar counts: view composer provides `$sidebarCounts = ['servers' => int, 'openAlerts' => int, 'criticalAlerts' => int]` for `layouts.app` authenticated; counts rendered mono right; hidden on collapsed rail. Keep query count bounded (2 simple counts; no per-link queries).
- Footer: replace non-interactive `<div>`/chevron with `<a href="{{ route('settings.profile') }}">` identity row; remove `aria-hidden` avatar? Keep avatar/initial behavior tests compatible; link has aria-label/visible name. Remove misleading chevron or keep as navigation indicator inside link (tests assert `.sidebar-footer-chevron` exists and CSS hides collapsed—keep class on chevron inside link).
- CSS: `:active` states for buttons/nav/links using tokens; `@media (hover: hover)` guard custom hovers; `@media (pointer: coarse)` set min-height/min-width 44px for `.primary-button`, `.secondary-button`, `.nav-link`, `.icon-button`, `.account-menu-trigger`, `.tab`, inputs/selects/buttons in main, links in page content (with pseudo hit area for icon buttons where visual size stays 36px); keep mobile/desktop layout stable.
- Edit form Placement fields get helper ids/`aria-describedby` + error ids consistent with create; existing tests updated/added.
- Tooltip rail: add `data-tooltip` on nav links and CSS `::after` tooltip in collapsed/rail state shown on hover/focus-visible (using `content: attr(data-tooltip)`; avoid clipping by sidebar overflow-y? verify in browser; if clipped, use title fallback plus fixed JS tooltip—do not ship broken).
- Add `@media (prefers-contrast: more)` and `prefers-reduced-transparency: reduce` basics for borders/surfaces.

- [ ] **Step 1: Failing tests** for sidebar counts, footer link href, CSS media rules, active/hover guards, edit aria-describedby.
- [ ] **Step 2: RED.**
- [ ] **Step 3: Implement** composer/views/CSS/form helpers; update existing tests that assert old footer/chevron behavior only if needed while preserving class assertions.
- [ ] **Step 4: GREEN.**

### Task 8: Full verification, browser QA, report update

**Files:**
- Modify: `docs/analysis/2027-01-02-ui-ux-review.md` (status/implemented notes only, no fabricated claims)

- [ ] Run `php artisan test` and `npm run test:js`; run `npm run build`.
- [ ] Re-run Playwright checks (login, dashboard, servers, server detail, alerts detail, token reveal, settings alerts, 1440/1024/768/390, theme toggle) and verify: no dashboard table horizontal scroll; no duplicate visible searches; target sizes; theme chart request count unchanged; status login real; freshness text; connection failure banner; resolve focus; scroll-spy.
- [ ] Update report with implemented/deferred list and verification evidence.

### Deferred (not in this pass)

- Alerts desktop master–detail (492/420px pane) — requires shared detail partial + nested selection/query routing; defer to dedicated design pass.
- New Audit log navigation item/route, drawer gesture rework, skeleton system, broader Activity/Users redesigns.
