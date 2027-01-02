# Vulnerabilities Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [x]`) syntax for tracking.

**Goal:** Add package-inventory vulnerability scanning (OSV + CloudLinux OVAL + KEV/EPSS enrichment) with fleet and per-server UI.

**Architecture:** Agent sends daily OS package inventory to a new token-authenticated endpoint. Panel stores inventory snapshots, queues scan jobs, synchronizes CISA KEV, FIRST EPSS, and CloudLinux OVAL feeds, and presents prioritized findings.

**Tech Stack:** Laravel 13, SQLite, Blade/Livewire/Alpine/Tailwind, PHP 8.4, Bash agent, systemd timers, PHPUnit, Node test runner.

**Spec:** `docs/superpowers/specs/2027-01-02-vulnerabilities-design.md`

## Global Constraints

- v1 covers OS packages only: RPM and dpkg. No app packages, auto-patching, or alerting.
- Never show a clean state unless scan succeeded and coverage is `full`.
- Failed scans/feed syncs preserve previous findings and snapshots.
- Priority sort: `is_kev` desc, `epss_score` desc (null last), `cvss_score` desc (null last).
- No database changes outside new vulnerability tables/migrations.
- No token or inventory body in logs.
- Use existing UI patterns (`x-ui.page`, `x-ui.page-header`, `x-ui.table-surface`, mobile-record tables) and existing agent security helpers.

## Review Focus

- Oversized or malformed inventory must not replace a server's previous inventory.
- Failed OSV/OVAL/feed sync must not produce empty "clean" results.
- CloudLinux OVAL unsupported definitions must force `limited` coverage, not "clean".
- Debian/Ubuntu must query source package names and source versions.
- EPSS ordering must be numeric, with KEV always ahead regardless of EPSS.

---

### Task 1: Database schema and models

**Files:**
- Create migrations: `server_inventories`, `server_packages`, `vulnerability_advisories`, `vulnerability_advisory_cves`, `osv_query_cache`, `kev_entries`, `epss_scores`, `vulnerability_sync_states`, `vulnerability_findings`, `oval_feeds`, `oval_definitions`
- Create models under `app/Models/`

**Interfaces:**
- Models: `ServerInventory`, `ServerPackage`, `VulnerabilityAdvisory`, `VulnerabilityAdvisoryCve`, `OsvQueryCache`, `KevEntry`, `EpssScore`, `VulnerabilitySyncState`, `VulnerabilityFinding`, `OvalFeed`, `OvalDefinition`
- `Server` relations: `inventories()`, `latestInventory()`, `latestCompletedInventory()`, `vulnerabilityFindings()`

- [x] **Step 1: Write migration/model existence test**
- [x] **Step 2: Create migrations and models with casts/relations**
- [x] **Step 3: Run migration/model tests**
- [x] **Step 4: Commit**

### Task 2: Version comparison, CVSS, and OSV mapping services

**Files:**
- Create `app/Support/Vulnerabilities/VersionComparator.php`, `Cvss3Calculator.php`, `OsvEcosystemResolver.php`, `OsvAdvisoryParser.php`
- Create unit tests under `tests/Unit/Support/Vulnerabilities/`

**Interfaces:**
- `VersionComparator::compare(string $family, string $a, string $b): int` (`family`: `rpm|deb`)
- `Cvss3Calculator::score(string $vector): ?float`
- `OsvEcosystemResolver::resolve(array $system): array{ecosystem:?string,coverage:string,reason:?string}`
- `OsvAdvisoryParser::parse(array $raw): array{advisory_id,title,description,severity,cvss_score,cve_ids,references,raw}`

- [x] **Step 1: Write failing unit tests for version ordering, CVSS v3 score, distro mapping, alias/related CVE extraction, and fixed version extraction**
- [x] **Step 2: Implement services**
- [x] **Step 3: Run unit tests**
- [x] **Step 4: Commit**

### Task 3: Inventory API endpoint and ingestion

**Files:**
- Create `app/Http/Controllers/Api/InventoryController.php`, `app/Http/Middleware/EnsureInventoryBodySize.php`, `app/Http/Middleware/ThrottleInventory.php`, `app/Services/Vulnerabilities/InventoryIngestor.php`
- Create `config/vulnerabilities.php`
- Modify `routes/api.php`, `bootstrap/app.php`
- Create `app/Jobs/ScanServerInventory.php` (skeleton dispatchable in this task)
- Create feature tests `tests/Feature/Inventory/InventoryEndpointTest.php`, `tests/Feature/Inventory/InventoryIngestorTest.php`

**Interfaces:**
- `POST /api/v1/inventory` accepts schema-1 payload, returns 202 JSON.
- `InventoryIngestor::ingest(Server $server, array $payload): array{inventory:ServerInventory,unchanged:bool}`

- [x] **Step 1: Write failing endpoint tests: auth, JSON content type, size limit, validation, package max, unchanged hash no rescan, changed hash queues scan**
- [x] **Step 2: Implement middleware, controller, config, ingestor**
- [x] **Step 3: Run feature tests**
- [x] **Step 4: Commit**

### Task 4: KEV and EPSS feed sync + enrichment

**Files:**
- Create `app/Services/Vulnerabilities/FeedHttp.php`, `KevFeedSynchronizer.php`, `EpssFeedSynchronizer.php`, `FindingEnricher.php`
- Create jobs `SyncKevFeed`, `SyncEpssScores`
- Create tests `tests/Feature/Vulnerabilities/FeedSyncTest.php`

**Interfaces:**
- `KevFeedSynchronizer::sync(): int`
- `EpssFeedSynchronizer::sync(): int`
- `FindingEnricher::refreshAll(): void`
- Feed sync states updated with last success/attempt/error/meta.

- [x] **Step 1: Write failing tests using Http::fake for KEV JSON, EPSS gzip CSV, relevant-CVE filtering, malformed feed preserving old snapshot, enrichment refresh**
- [x] **Step 2: Implement services and jobs**
- [x] **Step 3: Run tests**
- [x] **Step 4: Commit**

### Task 5: OSV scanning pipeline

**Files:**
- Create `app/Services/Vulnerabilities/OsvScanner.php`, `ScanRunner.php`
- Modify `app/Jobs/ScanServerInventory.php`
- Create tests `tests/Feature/Vulnerabilities/OsvScanTest.php`

**Interfaces:**
- `OsvScanner::scan(ServerInventory $inventory): array{findings: list<array>, coverage:string, reason:?string}`
- `ScanRunner::run(ServerInventory $inventory): void`

- [x] **Step 1: Write failing tests: batch queries, pagination, source package mapping, withdrawn skipped, fixed version selected, findings replaced atomically, failure preserves previous findings/status**
- [x] **Step 2: Implement scanner and job**
- [x] **Step 3: Run tests**
- [x] **Step 4: Commit**

### Task 6: CloudLinux OVAL sync and evaluation

**Files:**
- Create `app/Services/Vulnerabilities/OvalParser.php`, `OvalSynchronizer.php`, `OvalEvaluator.php`
- Create `app/Jobs/SyncCloudLinuxOval.php`
- Create parser fixture and tests `tests/Feature/Vulnerabilities/OvalTest.php`, `tests/Unit/Services/Vulnerabilities/OvalParserTest.php`

**Interfaces:**
- `OvalSynchronizer::import(int $major, string $xmlPath): OvalFeed`
- `OvalEvaluator::evaluate(ServerInventory $inventory, OvalFeed $feed): array{findings: list<array>, coverage:string, reason:?string}`

- [x] **Step 1: Write failing tests: parse sample OVAL XML with EVR/arch/signature/release tests, evaluate matching and non-matching packages, unsupported tests force limited, failed import preserves old feed**
- [x] **Step 2: Implement parser, synchronizer, evaluator, and wire into scan job**
- [x] **Step 3: Run tests**
- [x] **Step 4: Commit**

### Task 7: Agent inventory command, config, and systemd units

**Files:**
- Create `agent/inventory.sh`, `agent/systemd/noc-agent-inventory.service`, `agent/systemd/noc-agent-inventory.timer`
- Modify `agent/lib/common.sh`, `agent/config/agent.conf.example`, `agent/install.sh`, `agent/update.sh`, `agent/uninstall.sh`, `agent/collector.sh` version, README
- Create `tools/tests/inventory_test.sh`
- Modify `tools/test-agent.sh`, `tools/tests/*` version expectations, `tools/mock-ingest.py` if needed

**Interfaces:**
- `agent/inventory.sh` reads config, collects `rpm`/`dpkg-query` packages, posts JSON to inventory URL, exits 0 on 2xx.
- Config defaults: `ENABLE_VULNERABILITY_INVENTORY=1`, `INVENTORY_URL=""`, `INVENTORY_MAX_PACKAGES=10000`, `INVENTORY_TIMEOUT=60`.

- [x] **Step 1: Write failing agent test with mock HTTP server, fake rpm/dpkg, deterministic JSON assertions, limit failure, URL derivation, auth/header checks, no token leak**
- [x] **Step 2: Implement script, config, units, installer/update/uninstall**
- [x] **Step 3: Bump agent version to 0.1.3 and update tests/docs**
- [x] **Step 4: Run `bash tools/test-agent.sh`**
- [x] **Step 5: Commit**

### Task 8: Scheduling and maintenance commands

**Files:**
- Create `app/Console/Commands/SyncVulnerabilityFeeds.php`, `RescanVulnerabilityInventories.php`
- Modify `routes/console.php`

**Interfaces:**
- `vulnerabilities:sync-feeds` dispatches KEV, EPSS, and OVAL 8/9/10 jobs.
- `vulnerabilities:rescan` dispatches scans for latest inventory per active server.

- [x] **Step 1: Write failing command tests**
- [x] **Step 2: Implement commands and scheduler entries**
- [x] **Step 3: Run tests**
- [x] **Step 4: Commit**

### Task 9: Fleet Vulnerabilities UI

**Files:**
- Create `app/Livewire/Vulnerabilities/Index.php`, `resources/views/livewire/vulnerabilities/index.blade.php`
- Modify `routes/web.php`, `resources/views/layouts/app.blade.php`
- Create `app/Support/VulnerabilityPresenter.php`
- Create tests `tests/Feature/Ui/VulnerabilitiesPageTest.php`

**Interfaces:**
- Route `vulnerabilities.index` at `/vulnerabilities`.
- Fleet rows use latest completed inventory findings; coverage/scan status explicit.

- [x] **Step 1: Write failing UI tests for viewer access, sidebar link, summary counts, server rows, coverage/empty/failed states**
- [x] **Step 2: Implement page, presenter, route, sidebar**
- [x] **Step 3: Run UI tests**
- [x] **Step 4: Commit**

### Task 10: Server Vulnerabilities tab

**Files:**
- Modify `app/Livewire/Servers/Show.php`, `resources/views/livewire/servers/show.blade.php`
- Create `resources/views/livewire/servers/tabs/vulnerabilities.blade.php`
- Create tests `tests/Feature/Ui/ServerVulnerabilitiesTabTest.php`

**Interfaces:**
- New tab key `vulnerabilities`; updates `TABS` and tab nav.
- Sorted findings, coverage warnings, pending/failed/unsupported states, fixed version, KEV, EPSS, CVSS, references.

- [x] **Step 1: Write failing tests for tab rendering and states**
- [x] **Step 2: Implement tab data loading and view**
- [x] **Step 3: Run tests**
- [x] **Step 4: Commit**

### Task 11: Docs, full verification, review

**Files:**
- Modify `agent/README.md`, `CHANGELOG.md`, optionally `README.md`

- [x] **Step 1: Document inventory endpoint, agent config/units, UI, coverage rules**
- [x] **Step 2: Run `bash tools/test-agent.sh`, `php artisan test`, `npm run test:js`**
- [x] **Step 3: Run fresh review of branch diff and fix findings**
- [x] **Step 4: Commit docs/fixes and report deployment notes (no push unless asked)**
