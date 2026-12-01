# Server Detail UI Polish Design

## Intent

Make the server detail page easier to scan without changing what data the
agent collects. The current Panel and Modules tabs show raw storage numbers,
and Overview/Performance repeat the collection interval and `WIB` beside every
chart. The page should show human units once and keep timing context in one
place per tab.

## Goals

- SMART `Power-on` shows a readable duration, not raw hours.
- SMART `Written`, disk quota `Used`, headline disk totals, and the disk chart
  show compact storage units.
- `1000 GB` displays as `1 TB`; `950 GB` stays `950 GB`.
- The collection interval appears once in the page header, and `WIB` appears
  once per tab beside the sample timestamp, not in every chart subtitle.
- Panel and Modules tables align numeric columns and stay readable on narrow
  screens.
- Existing permissions, routes, data shape, and alert behaviour stay unchanged.

## Non-goals

- No agent or database migration.
- No change to chart data, sampling, rollups, or alert thresholds.
- No redesign of the server detail navigation or overall page structure.
- No change to memory or network display, which stay binary.

## Approaches Considered

1. **Keep binary 1024 everywhere and only add units.** Smallest change, but a
   provider-labelled `1000 GB` disk would still show as `931 GB`, so it does
   not meet the request.
2. **Use decimal storage formatting for disk/SMART/quota, keep binary for
   memory and network.** Matches how hosting providers label disk capacity and
   keeps RAM values conventional. Chosen.
3. **Change stored values or agent output to decimal.** Unnecessary and
   invasive; display-only formatting solves the problem.

## Decisions

### Storage formatting

- Add `MetricFormatter::storageBytes()` with decimal units (`B`, `KB`, `MB`,
  `GB`, `TB`, `PB`, base 1000).
- Add `MetricFormatter::storageGb()` for values already expressed in decimal
  GB (`written_gb`).
- Add `MetricFormatter::storageGib()` for quota values the agent derives from
  binary GiB, so they are converted to true bytes before decimal formatting.
- Keep `MetricFormatter::bytes()` and `gigabytes()` binary for memory and
  network.
- Add a chart unit named `storage` so the disk chart axis and tooltips use the
  same decimal rules as the summary.
- Format `0` as `0 B`.

Examples:

| Input | Output |
| --- | --- |
| `1000 GB` | `1 TB` |
| `950 GB` | `950 GB` |
| `117342.2 GB` | `117.3 TB` |
| `72.1 GiB` (agent quota value) | `77.4 GB` |
| `0` | `0 B` |

Quota values arrive as GiB because the agent divides `repquota` 1 KiB
blocks by 1048576. Convert them to bytes before formatting so the Modules
table agrees with the decimal disk totals elsewhere on the page.

### Power-on duration

- Add `MetricFormatter::powerOn()`: hours below 24 (`23h`), days at or above
  24 (`928d`).
- Keep the exact hour count in the cell's `title` attribute for anyone who
  needs it.

### Timing labels

- The page header keeps one `60s interval` label.
- Overview and Performance section subtitles describe the section only.
- Chart subtitles describe what the chart plots, without repeating the
  collection interval or `WIB`.
- Each tab keeps one `Data as of ... WIB` line. Panel and Modules get the same
  line so all four data tabs are consistent.

### Panel and Modules layout

- Add a screen-reader `<caption>` to each table.
- Wrap the quota table in the same horizontal-scroll pattern as the others.
- Right-align numeric columns and use `tabular-nums`.
- Set a sensible minimum table width so columns do not crush on mobile.
- Move SMART cache age next to the status badge instead of leaving it on its
  own line.

## Risks

- Decimal storage makes existing byte totals look different from the old
  binary display. This is intentional for disk capacity and is documented by
  the examples above.
- Tests assert exact subtitle strings; they must be updated with the new copy.
- The disk chart must use the new `storage` unit in both PHP and JavaScript or
  the axis and summary will disagree.

## Acceptance

- Edit server detail on a host with a `1000 GB` disk: the summary shows `1 TB`.
- SMART `Power-on` `22279` shows `928d`; `Written` `117342.2` shows
  `117.3 TB`.
- Disk quota `72.1 GiB` shows `77.4 GB`.
- Overview and Performance each show the interval once and `WIB` once per
  sample timestamp, not in every chart subtitle.
- Panel and Modules each show a sample timestamp, and their numeric tables are
  right-aligned and horizontally scrollable.
- `./tools/test.sh` and `npm run test:js` pass.
