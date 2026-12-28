# NOC Visualizations Recalibration — Design

- **Date:** 2026-12-28
- **Status:** proposed for user approval
- **Scope:** NOC Center Blade/Livewire interface, all authenticated pages and guest auth pages
- **Contract:** `docs/design/DESIGN.md` remains authoritative except for the explicit amendments below

## Intent

Keep the product an **operations ledger, not a dashboard product**, and make that
idea feel precise rather than merely plain. The operator should see what needs
attention first, read every page with the same grammar, understand charts without
hovering, and notice changes without being distracted by motion.

This is a visual and interaction recalibration. It does not add monitoring data,
permissions, or workflows.

## Why this direction

Three approaches were considered:

1. **Recalibrated Operations Ledger (chosen).** Consolidate the interface grammar,
   strengthen operational signal, improve chart legibility, fix broken affordances
   and mobile behaviour, then add restrained, purposeful motion.
2. **Signal-first cockpit.** A more expressive dashboard with stronger visual
   composition. Rejected because it moves the product toward the dashboard style
   the current design deliberately avoids.
3. **Polish and motion only.** Fix bugs and add animation without restructuring
   repeated UI. Rejected because inconsistent tables, tabs, and page widths would
   remain the dominant impression.

## Goals

- Every page uses the same page header, content width, tabs, table surface, form
  section, and feedback patterns.
- Critical, warning, and unknown states are easier to spot without turning whole
  cards or rows into coloured surfaces.
- Dashboard and server detail make freshness and change visible without count-up
  numbers, shimmer, or perpetual decorative motion.
- Charts expose current values, configured thresholds, and an accessible data
  alternative.
- Long forms, especially Alert Settings, are easier to scan and save.
- Interactive-looking text is actually interactive, and non-functional links are
  removed.
- Touch, keyboard, screen-reader, and reduced-motion behaviour meets the existing
  design contract.
- Light motion gives feedback for state changes; it never runs as decoration.

## Non-goals

- No changes to ingest, storage, rollups, alert evaluation, notifications,
  authentication, or authorization.
- No new server data, export feature, command palette, or notification centre.
- No new fonts, colour tokens, icon library, or animation dependency.
- No new card grids, bento layouts, glass effects, gradients, gauges, rings,
  sparklines, or decorative illustrations.
- Command palette construction is deferred. Until it exists, search continues to
  submit to the fleet search and its label says “Search servers”, not “Search or
  jump to”.

## Constraints and contract amendments

`docs/design/DESIGN.md` keeps its colour, typography, spacing, radii, layout,
copy, and anti-pattern rules. These sections are amended with this work:

- **§6.2 Top bar:** search is described as fleet search while no command palette
  exists.
- **§6.5 Tabs:** the active underline may move between tabs; filter selects are
  never placed inside the tab strip.
- **§8 Accessibility:** transitions stay at or below 200ms. The only looping
  motion permitted is an explicit waiting indicator while first-sample data is
  absent; it stops when data arrives, when offscreen, and under reduced motion.
- **§9 Motion:** add the motion ladder in “Motion” below. Ambient loops,
  parallax, animated gradients, list stagger, digit count-up, and bounce remain
  forbidden.

All motion is implemented with CSS, existing Alpine/Livewire hooks, and Chart.js
built-in animation. No animation package is added.

## Decisions

### 1. Shared page grammar

Introduce reusable Blade primitives only where a pattern appears at least three
times:

- Page shell and page header: title, summary, right-aligned actions; actions wrap
  beneath the title at narrow widths.
- Tabs and content sub-navigation.
- Table surface, toolbar, header, row, and mobile card list.
- Settings section, form section, sticky action bar, notice, and copy control.
- Summary strip and its metric item.

One-off layouts may stay local. The existing `status`, `empty-state`,
`status-toast`, and `series-chart` components remain the shared state/chart
vocabulary.

Use two content widths only:

- **Wide, 1440px:** Dashboard, Servers, server detail and tabs, Alerts, Activity,
  Users, Tokens, Deleted Servers, server create/edit, token reveal, snapshot.
- **Document, 1120px:** Settings index, Profile, Security, Alert Settings, Agent
  guide, Waiting.

Auth keeps the guest card width. Pages are left-aligned within the content area.
Internal links use named routes; no new literal paths are introduced.

### 2. Tables, tabs, and filters

Every data table shares one surface: panel border and radius, hairline header,
row hover, tabular right-aligned numbers, and an em dash for missing values.
Tables that currently appear bare adopt this surface.

Below 768px, Alerts, Activity, Users, Tokens, and Deleted Servers become stacked
rows like the existing server cards, not horizontal scrolling tables. Each mobile
row preserves every value needed to identify and act on the item, including
actions; secondary metadata may move to a wrapped line but is not hidden.

Tabs use one component and one accessible state model. Route tabs expose
`aria-current="page"`; local filter tabs expose the selected state to assistive
technology. The active underline moves between tab positions in 160ms. On mobile
the tab strip scrolls horizontally and brings the active tab into view without
animation under reduced motion. Status tabs and filter selects occupy separate
rows/toolbars so selects never squeeze the tabs or wrap unpredictably.

### 3. Dashboard and operational signal

The server table remains the hero. Alerts and Collection remain in the right rail;
Activity moves to a full-width ledger below the table and rail so it no longer
competes with the fleet list.

The six-item summary strip stays, but each item gains meaningful secondary text
from existing data. Attention, Not reporting, and Open alerts use the approved
status dot plus label for their breakdown; values are not recoloured wholesale.
When a count is zero, the state reads neutrally.

Above or within the summary strip, add one **fleet status composition**:

- A single thin horizontal bar with four mutually exclusive segments that always
  sum to the fleet total. Liveness takes precedence over the last known health:
  - **Healthy:** reporting now, health `ok`.
  - **Warning:** reporting now, health `warning`.
  - **Critical:** reporting now, health `critical`.
  - **Unknown / no report:** everything else — stale, offline, never seen, or
    reporting with no recognised health state. A non-reporting server keeps its
    last health in the detail view but belongs here on the fleet bar.
- A legend of dot, label, and count for each non-zero segment; zero segments are
  omitted from the bar but remain available in the accessible text summary.
- A plain-text fallback names every count, the fleet total, and that “unknown /
  no report” includes servers not currently reporting, so the bar is never the
  only representation.
- No percentage gauge, ring, or animated fill loop. Segment widths change once in
  180ms when counts change.

The existing summary items keep their current definitions (Online, Attention,
Not reporting). The composition is an exclusive partition for at-a-glance
reading, not a replacement for those overlapping operational counts.

Freshness is stated once in the header: last sample time with WIB, or a clear
“no sample yet” phrase. Live/realtime data does not show an endlessly pulsing
“live” dot. A 2px progress bar appears only while a refresh is in flight. When a
realtime or poll refresh changes a numeric value, that cell receives a one-time
160ms background wash; unchanged values do not animate. No digits count up.

### 4. Server detail and charts

Server detail keeps its structure: header, summary strip, tabs, Overview and
Performance. Each tab shows the sample timestamp once. Tables adopt the shared
surface and mobile cards.

`series-chart` is upgraded as follows:

- **Legend:** each series shows its colour mark, name, and latest value in the
  correct unit. Legend values update with the chart.
- **Plot:** keep straight segments (`tension: 0`) and gaps in data. Multi-series
  charts stay line-only. A single-series chart may use a flat, low-opacity area
  fill beneath the line; no gradient fill.
- **Thresholds:** draw reference lines only on single-series charts where the
  rule's own metric and unit match the plotted series directly. Draw a dashed
  1px line at the warning and/or critical value, using the matching semantic
  colour; name the value in the chart text/legend area rather than relying on a
  tiny label over the plot. In the current charts this means the CPU percent
  chart; memory and disk plot bytes, load plots an absolute value, and network
  has no rule, so those charts do not convert or infer thresholds. Multi-series
  charts (resource summary, load and network, network) draw no threshold lines.
  Thresholds come from the same effective settings the alert engine uses (saved
  override, otherwise config default). A disabled rule, a server with alerts
  disabled, or a metric without a matching rule produces no line. No new
  threshold settings are introduced.
- **Hover:** retain the tooltip and add a subtle vertical crosshair aligned with
  the hovered time. The crosshair is enhancement only; no value is hover-only.
- **Data alternative:** provide a visually hidden text summary (latest, minimum,
  and maximum for each series) plus a collapsed “Data table” disclosure. The
  table has time plus one column per series and at most 24 evenly spaced rows,
  always including the first and latest sample. If downsampled, its caption says
  so and gives the original sample count.
- **States:** keep loading, empty, error, and retry. Loading reserves the chart
  height so the page does not shift. A refresh keeps the previous plot visible
  until new data replaces it.

Charts animate their first render in 200ms and updates in 180ms. A refresh that
does not change data does not replay the animation. Threshold legends, data
tables, and text summaries animate with the same values, never separately.

### 5. Forms, settings, and content pages

- **Create/Edit server:** share form section and action-bar primitives. The
  three-step indicator distinguishes completed, current, and upcoming steps and
  exposes the current step to assistive technology. Mobile forms use a sticky
  primary action bar that does not cover the last field.
- **Token reveal:** the three checklist items become locally checkable (not saved
  to the server) so operators can mark progress while installing. Copy feedback
  remains announced.
- **Agent guide:** command blocks use the same copy control as token reveal.
- **Settings index:** rows are full-row links with hover, a trailing direction
  affordance, and grouping by purpose (account, operations, data). Role metadata
  stays visible.
- **Alert Settings:** add a top section nav (Rules, Email, Telegram) and group the
  14 rules by purpose, preserving their existing order within each group:
  - **Availability:** Server offline, Server stale.
  - **Resource pressure:** CPU high, Memory high, Disk high, Inode high, Load
    high.
  - **Hardware and services:** SMART failed, SMART warning, Service down, MySQL
    unreachable, Quota over.
  - **Modules and security:** Module cache stale, Security disabled.

  Groups are collapsible; a group containing a validation error opens
  automatically and receives focus. Each enabled rule shows its thresholds
  compactly; disabled rules do not visually compete. Each group may show its
  enabled-rule count. A sticky action bar shows whether changes are unsaved and
  holds Save.
  Email and Telegram test actions remain beside their settings. All existing
  values submit as before.
- **Profile, Security, Users, Deleted Servers, Tokens, Activity:** adopt shared
  sections, table surfaces, mobile rows, and clearer inline destructive
  confirmation. No permission or action semantics change.
- **Auth and guest pages:** remove the fake “Read the access policy” link and
  non-functional footer items, or replace them with real destinations that
  already exist (Agent guide). Remove legacy auth CSS after confirming no view
  references it. No marketing content or illustration is added.

### 6. Navigation, overlays, and accessibility

- The account menu becomes a proper disclosure/menu: Escape and outside click
  close it, focus returns to the trigger, and arrow keys move between items.
- The mobile sidebar traps focus, makes the background inert while open, closes
  on Escape, and returns focus to the trigger. It uses the existing 200ms slide.
- Interactive icon controls keep their visual size but provide a 44×44px hit area
  on touch/coarse pointers. Table actions on mobile are full-size controls.
- Tabs, collapsible rule groups, switches, disclosure buttons, and toasts expose
  correct names, expanded/selected state, and live announcements.
- Focus rings are never removed. The sticky action bar respects safe-area insets.
- All dark and light pages are checked for the existing contrast thresholds.

### 7. Motion

Motion tokens: fast 120ms, medium 160ms, slow 200ms, all with an ease-out curve.
Motion is limited to the following:

| Event | Behaviour | Duration |
| --- | --- | --- |
| Hover, focus, pressed controls | colour/border/opacity | 120ms |
| Tab underline | slide to new tab position | 160ms |
| Account menu / popover | fade plus 4px rise/scale from 0.98 | 140ms |
| Toast / copy confirmation | fade plus 4px rise, or label swap | 160ms |
| Collapsible group | chevron rotation and content fade | 160ms |
| Sidebar collapse | width change; labels fade slightly faster | 180ms |
| Mobile drawer | slide plus backdrop fade | 200ms |
| Chart first render / update | data draw / line transition | 200ms / 180ms |
| Changed numeric value | one background wash | 160ms |
| Fleet composition segment | width update | 180ms |
| Waiting for first sample | slow opacity breath on the single status dot | 1.4s loop while waiting |

This work does not adopt `wire:navigate` or convert the application to
client-side page navigation; ordinary full-page navigations have no entrance
animation. The waiting breath runs only on the Waiting page and only while no
sample exists; it stops when connected/timed out, when the element is offscreen,
and under reduced motion.

Never animate: counting digits, layout during polling, row stagger, bouncing
springs, parallax, gradients, shimmer, or anything that repeats merely to look
alive.

Under `prefers-reduced-motion: reduce`, transitions and animations are disabled,
Chart.js animation is false, tab scrolling is instant, and the waiting indicator
is a static dot with text.

## Acceptance

- A visual review at 1440, 1024, 768, and 390px in both themes shows consistent
  headers, widths, tabs, tables/cards, form sections, and empty/error states.
- Alerts, Activity, Users, Tokens, and Deleted Servers are usable at 390px without
  horizontal page overflow and retain all identifying values and actions.
- The dashboard clearly distinguishes healthy, attention, and missing-reporting
  counts, reports freshness once, and moves Activity below the main fleet area.
- Every chart names its latest values, shows configured thresholds only where they
  exist, and provides a text summary and data-table disclosure.
- Alert Settings can be scanned by section, collapsible rule group, and unsaved
  state; validation errors open and focus the relevant group.
- Account menu and mobile sidebar pass keyboard open/close/focus-return checks.
- Every interactive-looking text is a real link/control or is removed; internal
  links use named routes.
- No fake, missing, or dead primary affordances remain on auth/guest pages.
- Motion follows the table above. Reduced-motion mode removes it, except that the
  waiting indicator remains visible as static dot plus text.
- Existing PHP and JavaScript tests pass. Responsive, keyboard, theme, chart-data,
  and reduced-motion checks are added or recorded in the repository's test
  workflow without introducing a browser dependency the project lacks.

## Out of scope for follow-up

Command palette, dashboard export, additional charts/data, email/Telegram
delivery changes, and backend performance work (NOC-201, NOC-203, NOC-204,
NOC-205, NOC-304) remain separate.
