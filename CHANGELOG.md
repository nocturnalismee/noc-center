# Changelog

All notable changes to NOC Center are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- SMART collection auto-detects physical disks behind MegaRAID/PERC controllers with a `smartctl -d megaraid,N` fallback and reports members as `sda:0`, `sda:1`, and so on.
- SMART disks report model, serial number, and a derived health percentage (`health_pct`) from ATA wear indicators or NVMe spare/percentage-used counters; the Modules tab shows the model, serial, and health score on each disk row.
- OS package vulnerability scanning: agents send a daily RPM/dpkg inventory to `POST /api/v1/inventory`; the panel scans it against OSV.dev, enriches findings with CISA KEV and FIRST EPSS, and evaluates CloudLinux OVAL 8/9/10 feeds.
- Fleet **Vulnerabilities** page with summary cards, feed freshness, per-server coverage and scan state, and a server **Vulnerabilities** tab with priority-sorted findings (KEV first, then EPSS and CVSS/severity), package versions, CVE/advisory details, and safe references.
- Scheduled `vulnerabilities:sync-feeds` and `vulnerabilities:rescan` commands/jobs, plus a daily `noc-agent-inventory.timer` upload unit.
- Vulnerability scanning keeps the last completed findings when a rescan or enrichment fails, retries HTTP 429 inventory uploads, filters removed dpkg packages, and safely upgrades installs that predate the inventory units.
- CloudLinux OVAL feed sync streams large feeds to disk and imports definitions one at a time within a 128 MB PHP limit, allowing up to 300 seconds per download with a 360-second queue retry window.
- CISA KEV feed sync falls back to CISA's official GitHub mirror when the main cisa.gov endpoint returns HTTP 403 or malformed JSON.

### Changed

- Agent version bumped to `0.1.3` with daily vulnerability package inventory collection.

### Fixed

- Server Vulnerabilities tab groups findings by advisory, showing aggregate risk and all affected packages in one row, preserving priority ordering, paginating groups 25 per page, and collapsing long CVE lists behind an expandable count.
- Vulnerability scanning UI paginates large finding lists, collapses long reference lists, lays out the server findings table without horizontal blowout, aligns the fleet summary strip to four columns, and makes fleet server rows clickable to the server Vulnerabilities tab.
- Vulnerability scan jobs allow up to 240 seconds within the queue retry window, and OVAL evaluation indexes packages by name so large inventories do not time out.
- SMART reports with no usable disk data now show `Unavailable` instead of `Healthy` with zeroed counters, and the Modules tab keeps rendering that state.
- SMART accepts a nonzero `smartctl` exit status when stdout still contains supported health attributes, as seen on PERC controllers.

## [1.2.2] - 2026-12-28

### Added

- Deleted-server retention with a configurable grace period, automatic daily purge, and a Settings **Deleted servers** tab for listing and manually purging retained servers.
- `noc:purge-server` for a manual hard purge with dry-run, force, and optional VACUUM.
- Per-server expected stopped services, so an installed but intentionally stopped service such as cPanel Mailman no longer opens a Critical service down issue. The Services tab marks it `Stopped (ignored)`.
- The fleet server table shows the cPanel mail queue after Load.
- Responsive record layouts for data tables on mobile, a fleet status composition bar, chart legends with latest values, CPU threshold lines, accessible chart data summaries and tables, grouped Alert Settings, accessible navigation overlays, and reduced-motion-aware feedback motion.

### Changed

- Server detail shows compact decimal storage units for disk, SMART, and quota, SMART power-on time in hours under a day and whole days after, one sample timestamp per tab, and less repeated interval and timezone copy.
- Panel and Modules tables use aligned numeric columns, visible overflow, and compact unit-aware values.
- Disk quota usage is converted from the agent's GiB values to decimal GB so it matches the disk totals.
- The Panel tab's Services table drops the redundant Running column, shows one semantic state per service, and fills the panel width without stretching the flag columns.
- Table headers share one sentence-case typography scale, and typed-name confirmation labels use sentence case.
- Authenticated pages use shared page shells, headers, tabs, table surfaces, form sections, and action bars; Alert Settings rules are grouped into collapsible sections with a sticky save bar.

### Fixed

- Chart axes and series refresh their colours immediately when the theme switches.
- Purging a retained server from Settings now targets the correct server record, and a zero-day grace period shows the correct disabled state.
- Retention policy changes record the previous and new values in the audit log.

### Documentation

- Added the visual recalibration design, implementation plan, and verification record.
- Documented deleted-server retention and the scheduled cleanup commands.

## [1.2.1] - 2026-11-27

### Changed

- Fleet status filters, tab counts, status sorting, and dashboard summary now share one `FleetState` module.
- The dashboard “Hot resources” count uses the configured warning thresholds; “Missing data” is now “Not reporting”.
- Alert delivery transitions, retries, and reminder windows now share one `DeliveryPolicy` while preserving existing behavior.
- Agent metric-line validation and escaping now come from `agent/lib/metrics.sh`; panels and modules share the same output contract.
- Metric labels, formatting, alert titles, and server detail presentation now use a shared catalog, formatter, and presenter.

### Fixed

- Saving alert settings now invalidates the fleet summary cache immediately.
- Non-numeric disk quota `used_gb` values keep their text fallback instead of being coerced to a float.
- Inconsistent liveness thresholds rank an Online server as Online in status sorting.

### Documentation

- The panel example now uses the shared metrics library and guarded source pattern.

## [1.2.0] - 2026-11-26

### Added

- `agent/update.sh`, a safe upgrade wrapper for installed agents.
- Built-in update bundle URL (`https://panel.developers.web.id/agent/download`) with `NOC_AGENT_UPDATE_URL` override.
- Automatic download and extraction of the latest agent bundle when no `--source` directory is supplied.
- Update backups under `/var/lib/noc-agent/updates/`, keeping the five newest snapshots.
- Automatic rollback when the new installer fails.
- `--check`, `--dry-run`, `--test`, `--source`, `--no-systemctl`, and `--no-prime` update options.
- The updater is installed as `/usr/local/libexec/noc-agent/update.sh`.

### Changed

- Agent updates preserve `/etc/noc-agent/agent.conf` and the server token.
- New agent installs support one-command updates from the installed updater.

### Documentation

- Added the manual update, bootstrap, backup, and rollback flow to `agent/README.md`.

## [1.1.0] - 2026-11-26

### Added

- Separate server Performance charts for CPU, memory, disk, load, and network in/out.
- Byte-based memory and disk charts with `KB`/`MB`/`GB`/`TB` formatting.
- Load and network charts on the server Overview tab.
- Exact byte sums in metric rollups, with a percentage-based fallback for older rollup rows.
- Unit-aware chart axes, tooltips, and colors.
- Reusable `series-chart` Blade component with loading, empty, error, retry, and no-JavaScript states.

### Fixed

- Desktop server table is now a named, keyboard-focusable scroll region with a caption.
- Chart series responses are no longer browser-cached.
- Charts refit correctly after Livewire morphs and realtime updates.
- Chart unit changes remount the chart instead of reusing stale axes.

## [1.0.5] - 2026-11-25

### Fixed

- Retention pruning runs at 03:30 WIB instead of 03:30 UTC.
- Percentage charts keep a visible scale and render a single collected sample.

## [1.0.4] - 2026-11-25

### Fixed

- Realtime refreshes update existing chart instances in place instead of destroying the canvas.

## [1.0.3] - 2026-11-25

### Fixed

- Reverb origin checks compare the request host correctly behind proxies and alternate ports.

## [1.0.2] - 2026-11-25

### Added

- Laravel Reverb realtime updates for the dashboard, server table, server detail, charts, alerts, and waiting page.
- Echo runtime configuration, private channels, WebSocket CSP support, and queued broadcast events.
- Operational-run broadcast status and deployment documentation for Reverb on a VPS.

### Fixed

- Realtime boot, origin, and summary refresh behavior.
- Dashboard polling assertions when realtime is disabled.
- Eloquent collection caching on the dashboard.

## [1.0.1] - 2026-11-25

### Added

- Operational health runs with scheduler heartbeat, rollup/prune status, and failed-job visibility.
- Structured ingest request logging with request IDs, durations, and redacted error context.
- Chart loading, empty, error, and retry states.
- Accessible sortable table headers with `aria-sort`.
- Cached dashboard alerts/activity and server table provider/count lookups.
- Dashboard alert, collection, and activity rails.
- Usage bars and provider column on the server table.

### Fixed

- Artisan boot failure from private `execute()` overrides.
- Rollup task-key uniqueness collision by tracking one row per task.
- Negative command durations and incorrect failure/success timestamps.
- Named-route URL expectations and ingest log test isolation.
- Trusted proxy client IPs persisting through config cache.
- Agent install path from `/root` and `APP_URL` scheme normalization.

## [1.0.0] - 2026-11-24

### Added

- Bash agent for Linux and cPanel hosts, installed with systemd timers.
- Core metrics: CPU, memory, disk, load, network, uptime, and process counts.
- Panel facts for cPanel, plus SMART, disk quota, Imunify360, and MySQL process-list modules.
- Laravel dashboard built with Blade, Livewire, Alpine, and Tailwind.
- SQLite storage with WAL, retention windows, rollups, and a PostgreSQL/TimescaleDB migration path.
- Administrator, operator, and viewer roles with optional TOTP two-factor authentication.
- Server registry, one-time token reveal, token rotation grace, revocation, and per-server alert settings.
- In-app alerts, SMTP email, and optional Telegram topics with acknowledgement, resolution, recovery, reminders, and delivery retries.
- Fleet overview, server detail and history, alert center, token management, settings, users, and append-only audit log.
- Deployment and recovery runbooks, backup/restore scripts, health checks, and acceptance tests.

[Unreleased]: https://github.com/nocturnalismee/noc-center/compare/v1.2.2...HEAD
[1.2.2]: https://github.com/nocturnalismee/noc-center/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/nocturnalismee/noc-center/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/nocturnalismee/noc-center/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/nocturnalismee/noc-center/compare/v1.0.5...v1.1.0
[1.0.5]: https://github.com/nocturnalismee/noc-center/compare/v1.0.4...v1.0.5
[1.0.4]: https://github.com/nocturnalismee/noc-center/compare/v1.0.3...v1.0.4
[1.0.3]: https://github.com/nocturnalismee/noc-center/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/nocturnalismee/noc-center/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/nocturnalismee/noc-center/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/nocturnalismee/noc-center/releases/tag/v1.0.0