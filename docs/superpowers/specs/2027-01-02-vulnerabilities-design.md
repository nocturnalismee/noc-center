# Vulnerabilities Feature Design

## Intent

Give operators a fleet-level and per-server view of known vulnerabilities in installed OS packages. Findings are ordered by real-world risk: vulnerabilities known to be exploited (CISA KEV) first, then those most likely to be exploited (EPSS), then severity. The view must be honest about coverage: missing feeds, failed scans, and unsupported distro data are never presented as "clean".

## Goals

- Collect installed OS packages (RPM and dpkg) from Linux servers through the existing agent.
- Match Debian/Ubuntu/AlmaLinux/Rocky packages through OSV.dev using versioned ecosystems.
- Match CloudLinux packages through the official CloudLinux OVAL feed for versions 8, 9, and 10.
- Enrich findings with CISA KEV and FIRST EPSS data.
- Show a fleet `Vulnerabilities` page and a per-server `Vulnerabilities` tab, viewable by all authenticated users.
- Keep previous findings and coverage when a scan or feed sync fails.

## Non-goals

- Application packages (PHP/Composer, npm, Python, cPanel/Plesk/DirectAdmin components).
- Automatic patching, alert generation, and ticketing.
- Red Hat OVAL integration in v1. RHEL is matched through OSV and marked as limited coverage.

## Architecture

The agent sends a package inventory to a new authenticated endpoint. The panel stores inventory snapshots and queues a scan job per changed inventory. OSV-based scans call `POST https://api.osv.dev/v1/querybatch` in batches of up to 1000 and fetch advisory details on demand. CloudLinux scans evaluate normalized OVAL definitions synchronized daily from `https://errata.cloudlinux.com/oval/org.cloudlinux.clsa-{8,9,10}.xml`.

KEV and EPSS are synchronized daily from official feeds. Findings are stored per inventory with CVE IDs, KEV flag, EPSS score, severity, CVSS score, and fixed version. The UI reads the latest completed inventory so a failed or pending scan never replaces the last good result.

## Agent

- New `agent/inventory.sh` command executed by `noc-agent-inventory.service` and a daily `noc-agent-inventory.timer`.
- Config keys: `ENABLE_VULNERABILITY_INVENTORY=1`, optional `INVENTORY_URL`, `INVENTORY_MAX_PACKAGES=10000`, `INVENTORY_TIMEOUT=60`.
- If `INVENTORY_URL` is empty, derive it from `API_URL` by replacing `/api/v1/ingest` with `/api/v1/inventory`.
- Payload schema 1:
  - `schema`, `collected_at` (UTC ISO-8601), `system` (`os_id`, `os_id_like`, `os_version`, `os_codename`, `os_pretty_name`, `arch`, `package_manager`), `packages` (`name`, `version`, `arch`, `source_name`, `source_version`).
- RPM packages use binary names and `version-release` or `epoch:version-release` when epoch is non-zero.
- Debian/Ubuntu packages include source package and source version from `dpkg-query`.
- Sort packages deterministically. Do not POST if the package count exceeds the limit. Never log token or body.
- Extract the same HTTP/TLS/retry security properties as the collector. Success is HTTP 2xx. Non-retryable 4xx fails immediately.

## Panel API and storage

- `POST /api/v1/inventory` uses the existing agent token authentication and failure limiter, a new body-size middleware using `config('vulnerabilities.inventory.max_bytes')` (default 4 MiB), and a token throttle using `config('vulnerabilities.inventory.per_token_per_minute')` (default 10).
- Validation: schema 1, timestamp, OS metadata, package manager `rpm|dpkg`, at most 10000 packages, bounded string fields.
- The panel computes a canonical hash. If it matches the latest inventory and that inventory is pending/running/completed, no rescan is queued. If it matches a failed inventory, it is retried.
- Tables:
  - `server_inventories`: server, hash, OS metadata, ecosystem, coverage status/reason, package count, collected/received timestamps, scan status/error/time.
  - `server_packages`: inventory package rows.
  - `vulnerability_advisories`: normalized advisory metadata and raw OSV data.
  - `vulnerability_advisory_cves`: advisory to CVE ids for KEV/EPSS lookup.
  - `osv_query_cache`: ecosystem/name/version query result cache with TTL.
  - `kev_entries`, `epss_scores`, and `vulnerability_sync_states`.
  - `vulnerability_findings`: inventory-scoped findings with package, installed/fixed version, CVE ids, severity/CVSS, KEV flag, EPSS score/percentile.
  - `oval_feeds` and `oval_definitions`: CloudLinux snapshots with normalized criteria and diagnostics.
- Coverage values: `pending`, `full`, `limited`, `unsupported`. RHEL is always `limited`. CloudLinux is `full` only when the major feed exists and no definitions were skipped; skipped definitions or missing feed produce `limited`/`unsupported`. Unknown distros are `unsupported`.

## Scanning and enrichment

- OSV mapping:
  - Ubuntu -> `Ubuntu:<version>`, Debian -> `Debian:<major>`, AlmaLinux -> `AlmaLinux:<major>`, Rocky Linux -> `Rocky Linux:<major>`.
  - RHEL -> `Red Hat:enterprise_linux:<version>` with limited coverage.
  - Debian/Ubuntu query source package names and source versions. RPM queries binary package names and versions.
- OSV query results are cached for 24 hours. Advisory details are cached and refreshed when older than 24 hours. Withdrawn advisories are skipped.
- CVE IDs are extracted from aliases and related fields, plus advisory IDs when they are CVEs.
- Fixed version is selected from `affected[].ranges[].events[].fixed` events for the matching package/ecosystem using the package-version comparator.
- CloudLinux OVAL definitions are evaluated against installed RPM packages. Supported tests are `rpminfo_test` (EVR, arch, signature prerequisites) and release checks. Any definition requiring unsupported tests is skipped and counted, forcing coverage to `limited`.
- KEV sync reads CISA's JSON catalog and replaces the snapshot only on success. EPSS sync reads the daily gzip CSV and stores scores for CVEs referenced by known advisories. Feed failures keep the previous snapshot and record the error.
- Findings are enriched with KEV and EPSS after scan and refreshed after each feed sync.
- Priority order: KEV first, then EPSS descending (null last), then CVSS/severity descending. EPSS is displayed numerically; no universal threshold is applied.

## Scheduling

- `vulnerabilities:sync-feeds` daily at 04:40 Asia/Jakarta: dispatches KEV, EPSS, and CloudLinux OVAL 8/9/10 sync jobs.
- `vulnerabilities:rescan` daily at 05:00 Asia/Jakarta: queues scans for latest inventories. New inventories queue a scan immediately on ingest.
- Jobs use the existing queue and are not overlapped by scheduler locks.

## UI

- Sidebar Fleet group gains `Vulnerabilities` between Servers and Alerts, visible to all authenticated users.
- Fleet page shows summary cards, feed sync freshness, and a responsive table of servers with OS, findings count, KEV count, highest EPSS, coverage, scan status, and last scan.
- Server detail adds a `Vulnerabilities` tab with coverage/scan notices and a responsive table sorted by priority. It shows package/installed/fixed version, CVE/advisory, title, KEV badge, EPSS percent, severity/CVSS, and reference links.
- Only a successful scan with `full` coverage can show a clean state. Pending, failed, unsupported, or limited coverage always shows an explicit state.

## Verification

- Agent tests for payload generation, package manager parsers, URL derivation, limits, retry behavior, and installer/update integration.
- Unit tests for Debian and RPM version comparison, CVSS v3 scoring, OSV mapping/fixed-version parsing, OVAL parsing/evaluation, feed parsers, and finding ordering.
- Feature tests for inventory endpoint validation/auth/limits/idempotency, scan/failure state handling, feed failure preservation, and UI states.
- Full `bash tools/test-agent.sh`, `php artisan test`, and `npm run test:js`.
