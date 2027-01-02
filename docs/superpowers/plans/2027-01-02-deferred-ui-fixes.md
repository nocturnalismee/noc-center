# NOC Center Deferred UI/UX Fixes — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Finish the deferred UI/UX work: desktop alert master–detail, separate Activity/Audit log navigation, gesture-driven mobile drawer, 300ms skeleton/error states, and remaining polish on Activity, Users, and login.

**Architecture:** Split alert detail sections into Blade partials reused by the full detail route and an embedded Livewire `Show` pane inside `Alerts\Index` at ≥1024px. Split the audit feed into `Activity` (recent 50 events) and `AuditLog` (filterable full ledger) under Admin. Keep JS helpers small/testable (`sidebar-drag.js`, chart error/skeleton helpers).

**Tech Stack:** Laravel 13, Livewire 4, Blade, Tailwind 4, Chart.js, Node test runner, PHPUnit.

**Spec:** `docs/design/DESIGN.md` and `docs/analysis/2027-01-02-ui-ux-review.md`.

## Global Constraints

- ≥1024px: alert master list + detail pane 420px at 1024–1279 and 492px at ≥1280. Below 1024: full detail route. Keep `/alerts/{alert}` working.
- Keep existing alert actions/security: authorization via AlertPolicy, redacted delivery errors, no raw context secrets.
- Audit log stays append-only/read-only; operators/admins can read, viewers forbidden.
- Motion ≤200ms; drawer drag respects reduced motion; no interruptibility lockout.
- Skeletons appear only after 300ms; chart polling keeps previous plot.
- Copy/UI English sentence case; no placeholder copy; existing 1235 tests must stay green (update tests only for intentional behavior changes).

## Review Focus

- Switching alert filters must never leave a stale detail pane from another filter; empty lists show the empty state without a pane.
- Alert actions inside the embedded pane must update the master list without losing the selected alert when it remains in the filtered list.
- Audit metadata must redact token/secret/password and cap long values; values must be visible in Audit log and readable in Activity.
- Swipe-to-close must not fire while vertically scrolling the sidebar, must ignore non-open/desktop states, and must restore focus.
- Chart skeleton/error must clear on success/retry and not keep stale timers after navigation/destroy.

---

### Task 1: Alert master–detail

**Files:**
- Create: `resources/views/livewire/alerts/partials/context.blade.php`, `delivery.blade.php`, `timeline.blade.php`, `state.blade.php`, `actions.blade.php`
- Create: `resources/views/livewire/alerts/embedded.blade.php`
- Modify: `resources/views/livewire/alerts/show.blade.php`, `resources/views/livewire/alerts/index.blade.php`, `app/Livewire/Alerts/Index.php`, `app/Livewire/Alerts/Show.php`
- Test: `tests/Feature/Ui/AlertCenterTest.php`

**Interfaces:**
- `Index` adds `#[Url(except: '')] public string $selected = '';`, `selectAlert(string $id): void`, `#[On('alert-updated')] public function refreshAlerts(): void`.
- `Show` adds `public bool $embedded = false;`; `mount(Alert $alert, bool $embedded = false)`; returns `livewire.alerts.embedded` when embedded; dispatches `alert-updated` after acknowledge/resolve.
- Index render resolves `$selectedAlert` from current filtered page collection (fallback first item) and passes to nested `<livewire:alerts.show :alert="$selectedAlert" :embedded="true" wire:key="...">`.
- Desktop grid: `hidden lg:grid lg:gap-4 lg:grid-cols-[minmax(0,1fr)_420px] xl:grid-cols-[minmax(0,1fr)_492px]`; compact list buttons `wire:click="selectAlert(...)"`; existing table hidden `lg:hidden`.
- Embedded pane single column order: header → Context → Delivery → Timeline → State → Actions; no Back button.

- [x] Tests: desktop index has master–detail grid/list buttons, embedded pane; selected query selects alert; filters reset selection; nested detail actions still authorize; `/alerts/{alert}` full route unchanged.
- [x] RED → implement partials/index/show → GREEN.

### Task 2: Activity feed vs Audit log

**Files:**
- Create: `app/Services/Audit/AuditEventPresenter.php`, `app/Livewire/AuditLog/Index.php`, `resources/views/livewire/audit-log/index.blade.php`, `resources/views/livewire/audit/event-table.blade.php`
- Modify: `app/Livewire/Activity/Index.php`, `resources/views/livewire/activity/index.blade.php`, `resources/views/layouts/app.blade.php`, `resources/views/livewire/dashboard.blade.php`, `resources/views/livewire/settings/nav.blade.php`, `resources/views/livewire/settings/index.blade.php`, `routes/web.php`
- Test: `tests/Feature/Ui/ActivityTest.php`, new `tests/Feature/Ui/AuditLogTest.php`, `tests/Feature/Ui/LayoutTest.php`, `tests/Feature/Ui/DashboardTest.php`

**Interfaces:**
- Presenter: `targetLabel(AuditEvent $event, array $names = []): string`, `targetNames(Collection $events): array`, `metadataSummary(AuditEvent $event): string` (key=value, redacts keys containing token/secret/password, formats bool/null/arrays, truncates ~60 chars).
- `Activity\Index`: recent 50 events, no filters, title Activity, summary one short sentence, link to Audit log; methods `targetLabel`, `metadataSummary` delegate to presenter.
- `AuditLog\Index`: existing filterable ledger moved, route `/audit-log` name `audit-log.index`, title "Audit log"; same filters/filter actions/date boundaries.
- Sidebar: Activity remains under FLEET (`activity.index`) for canOperate; Audit log added under ADMIN (`audit-log.index`) for canOperate; viewer sees neither. Dashboard "Open audit log" links `audit-log.index`; settings nav/index Activity links audit log as "Audit log" maybe keep label? Decide: Admin settings section link label "Audit log" -> audit-log.index.

- [x] Tests: permissions for both routes; Activity shows recent metadata values and no filters; Audit log filters/date/read-only; metadata redaction and values; sidebar links.
- [x] RED → implement → GREEN.

### Task 3: Mobile drawer swipe-to-close

**Files:**
- Create: `resources/js/sidebar-drag.js`
- Modify: `resources/js/app.js`, `resources/css/app.css`
- Test: new `tests/js/sidebar-drag.test.js`

**Interfaces:**
- Exports: `clampDragOffset(dx, width)` (≤0 ≥ -width), `shouldCloseSidebar(offset, velocity)` (offset < -width*0.25 or (offset < -24 && velocity < -0.4)), `initSidebarDrag({ sidebar, onClose, isOpen, isMobile, prefersReducedMotion })`.
- Pointer events on open mobile sidebar: horizontal drag tracks 1:1 via transform + backdrop opacity; vertical movement cancels drag; pointercancel snaps; release closes or snaps; cleanup on close; CSS `.sidebar.is-dragging { transition: none; }`.

- [x] JS tests for threshold/clamp → RED → implement → GREEN + browser emulation.

### Task 4: Chart skeleton, error causes, login error focus, Users actions

**Files:**
- Modify: `resources/js/charts.js`, `resources/js/ui.js`/`app.js` as needed, `resources/views/components/series-chart.blade.php`, `resources/views/auth/login.blade.php`, `resources/views/livewire/settings/users.blade.php`, `resources/css/app.css`
- Test: new `tests/js/charts-states.test.js`, `tests/Feature/Ui/LayoutTest.php`, `tests/Feature/Ui/UserManagementTest.php`, `tests/js/ui.test.js`

**Interfaces:**
- `SKELETON_DELAY_MS = 300`; chart shows `[data-chart-skeleton]` only if still loading after 300ms; cleared on ready/empty/error/reset.
- `chartErrorMessage(error)` maps network/status to specific sentence; error overlay uses `[data-chart-error-message]`.
- Login: error summary `data-error-summary tabindex="-1"` with Alpine focus on error; email input `autofocus` omitted when errors exist.
- Users row actions: compact `secondary-button h-9 px-3 text-[12px]` buttons for Edit, Reset password, Delete (critical border/text) instead of 12px text buttons; confirm form buttons h-9.

- [x] RED tests → implement → GREEN.

### Task 5: Verification & docs

**Files:** `docs/analysis/2027-01-02-ui-ux-review.md`, plan checkboxes.

- [x] Full PHP + JS suites, Pint, build.
- [x] Browser checks: 1440/1280/1024 alert master–detail selection + filters + ack/resolve; <1024 route detail; Activity/Audit log links; mobile swipe drawer; chart skeleton with delayed fetch; login error focus; no overflow/console errors. Update report status.
