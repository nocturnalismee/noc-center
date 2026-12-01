# Expected Stopped Services

**Date:** 2026-12-01
**Status:** Approved (option 1)

## Intent

Some agents report services that are installed and enabled but intentionally not running. cPanel's Mailman is the common case: the package is enabled, but cPanel does not start Mailman until the server hosts at least one mailing list. Treating that state as a Critical `service_down` issue makes the server look unhealthy when nothing is wrong.

A global ignore list would hide a real Mailman outage on a server that does have mailing lists, so the exception belongs to the server.

## Goals

- Add a per-server **Expected stopped services** list.
- Keep `service_down` Critical by default for every service not on that server's list.
- Keep the service visible in the server's Services tab, marked as intentionally stopped rather than Critical.
- Keep the existing one-alert-per-server aggregation so an exception cannot create per-service notification noise.

## Non-goals

- No global ignore list.
- No downgrade of every stopped service to Warning.
- No change to `server_stale` / `server_offline` liveness behaviour.
- No automatic discovery of "expected" services from cPanel's `monitored` flag.
- No change to the create-server wizard in this scope. The list is edited on **Edit server** after the server exists.

## Approaches considered

1. **Per-server exception list (chosen).** The operator names the services that may stay stopped on that host. Detection skips only those names.
2. Global ignore list. Rejected: it hides a real outage on another server.
3. Downgrade all stopped services to Warning. Rejected: it weakens the rule for services that really should be running.

## Design

### Storage

- Add a nullable JSON column `servers.expected_stopped_services`.
- The model casts it to an array.
- Values are trimmed, lowercased, de-duplicated, and sorted before saving.
- Empty input stores an empty list.
- Validation allows at most 50 names, each at most 64 characters matching `[a-z0-9_-]+`.

### Detection

`IssueDetector::serviceDown()` receives the server and skips a down service when its normalized name is in `$server->expected_stopped_services`.

- Other issue rules are unchanged.
- If every down service is expected, no `service_down` issue opens.
- If a non-expected service is also down, the issue still opens with only the unexpected names in its value.
- Matching is case-insensitive; stored values are lowercase.
- The change takes effect on the next sample ingest. An existing `service_down` alert resolves through the normal issue-clearing path when the next evaluation no longer contains it.

### Presentation

`MetricPresenter::groups()` accepts the server's expected list. A stopped service on that list gets severity `ignored`; the Services table renders it in muted text with the label **Stopped (ignored)**. A service on the list that is actually running remains **Ok**. A stopped service not on the list stays **Critical**.

### UI

On **Edit server → Collection**, add a text input labelled **Expected stopped services** with the hint:

> Comma-separated. These installed services may stay stopped without opening a service down issue. Example: mailman.

The wizard review screen and create form are unchanged.

## Edge cases

- Unknown names in the list are harmless.
- Removing a name restores normal Critical detection on the next sample.
- Expected services that are not installed, not enabled, or running are unaffected.
- The list is metadata only; it does not change metrics collection or the agent.

## Testing

- Persistence: the JSON column round-trips an array and defaults to null.
- Detection: an expected stopped service is excluded while an unexpected one still opens `service_down`; an all-expected set opens none.
- Presentation: expected stopped is `ignored`, non-expected stopped is `critical`, expected running is `ok`.
- Editing: comma/whitespace/case input normalizes to a sorted lowercase list; invalid names are rejected; the field survives updates to other fields.
