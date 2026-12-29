# Visual recalibration verification

**Date:** 28 December 2026  
**Scope:** NOC Visualizations recalibration — shared page grammar, tables, dashboard signal, chart alternatives, alert settings, forms, navigation overlays, and feedback motion.  
**Environment:** Linux workspace with PHP, Composer, Node, and Vite available. No browser or visual testing harness was available, so browser/visual items below are recorded as `not run — needs browser`.

## Automated suite

| Command | Result | Evidence |
| --- | --- | --- |
| `./tools/test.sh` | Pass | Pint passed; PHPUnit passed 1,210 tests with 6,595 assertions in 41,913ms; exit 0. |
| `npm run test:js` | Pass | Node test runner passed 31 tests, 0 failed; exit 0. |
| `npm run build` | Pass | Vite production build completed in 398ms with no errors; exit 0. |

The earlier full-suite run flagged one Pint `single_quote` issue in `tests/Feature/Ui/ResponsiveTablesTest.php`; it was fixed and the full suite was rerun successfully. Final review fixes were then covered by new JS and PHP tests and the complete suite was rerun successfully.

## Structural and automated checks

These checks are covered by the automated tests above:

- [x] Fleet summary partitions healthy, warning, critical, and unknown counts; zero-server and empty-sample states render consistently.
- [x] Dashboard keeps live summary values without the Fleet composition block or header freshness/Add server actions, and places Activity below the fleet grid/rail.
- [x] Mobile record tables reuse the desktop table DOM for alerts, activity, users, tokens, deleted servers, servers, and server-detail tab tables; each table has a caption.
- [x] Alert Settings groups rules in native `<details>` sections, keeps section anchors and a sticky unsaved bar, and marks the invalid group with `data-has-error` and a focus marker when validation fails.
- [x] Charts expose configured CPU thresholds only when the CPU rule and server alerts are enabled, use saved overrides, omit thresholds on non-matching charts, and render legend/summary/data-table markup.
- [x] Chart data helpers preserve gaps as `—`, keep short data intact, and downsample long series to 24 rows including first and last.
- [x] Chart refreshes clear stale plots and metadata on empty/no-sample states, refresh every visible summary copy and the canvas accessible name, and rerun from Livewire morphs/polling.
- [x] Account menu and mobile drawer expose menu/dialog semantics; the sidebar adds dialog attributes only while open; focus helpers wrap focus and exclude hidden controls.
- [x] Waiting indicator renders only in the waiting branch; connected/timed-out branches do not render it, and waiting copy controls use the shared copy-button markup.
- [x] Pages use the wide (1440px) or document (1120px) shared page shell and shared page header as specified; alert-settings anchor tabs expose an active `aria-current="location"` marker; the global 2px refresh progress bar is wired to Livewire commits.
- [x] Data tables share cell padding, edge insets, a header hairline, row dividers, and compact column widths; server-detail tables fill their sections, Services uses balanced centred status columns, Disk quota and Imunify are paired two-up on tablet and desktop, and mobile record overrides remain in place.
- [x] Destructive confirmations use inline critical notices with focus moved to the confirmation input or button and focus restored to the trigger on cancel.
- [x] Forms, settings, snapshot, guide, and auth views use shared shells/sections and do not link to dead destinations or legacy auth styles.

## Manual and visual checklist

Every item below requires a real browser and is **not** claimed as passed by this record.

| Check | Status | Notes |
| --- | --- | --- |
| Visual review at 1440, 1024, 768, and 390px in light and dark themes for every route in spec scope (`dashboard`, `servers.index`, `servers.show` tabs, `alerts.index`, `alerts.show`, `activity.index`, `servers.create`, `servers.edit`, `servers.tokens`, `servers.token-reveal`, `servers.waiting`, `settings.index`, `settings.profile`, `settings.security`, `settings.users`, `settings.alerts`, `settings.deleted-servers`, `agent.guide`, `servers.snapshot`, and auth pages) | not run — needs browser | Requires visual inspection at each breakpoint in both themes. |
| Keyboard account menu: open, arrow-key navigation, Escape close, and focus return to trigger | not run — needs browser | Structural semantics and helper logic are covered by tests. |
| Keyboard mobile drawer: open, Tab trap, Escape close, and focus return to opener | not run — needs browser | Dialog attributes and focus helper behavior are covered by tests. |
| Charts at zero data, sparse/gapped data, 24+ points, and with thresholds disabled or overridden | not run — needs browser | Data transforms, threshold configuration, and markup are covered by automated tests; rendered canvas behavior needs browser inspection. |
| Alert Settings invalid-group auto-open and focus on the invalid field | not run — needs browser | Server markup marks the invalid group and focus hook; browser focus behavior needs verification. |
| Reduced-motion mode: transitions/animations off, instant tab scroll, static waiting dot, functional menus/drawer | not run — needs browser | Motion rules and classes are present; browser media emulation needs verification. |
| No horizontal page overflow at 390px on long records, alert settings fields, and table/card pages | not run — needs browser | Responsive record markup and sticky actions are covered structurally; layout overflow needs visual measurement. |
