# Expected Stopped Services Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let each server declare services that may stay installed and enabled but stopped without opening a Critical `service_down` issue.

**Architecture:** Store a nullable JSON list on `servers`. `IssueDetector` filters those names out of the single aggregated `service_down` issue. `MetricPresenter` marks the same rows as intentionally stopped in the Services tab, and the Edit server form owns normalization and validation through `ServerService`.

**Tech Stack:** Laravel 13, Livewire, Blade, SQLite, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-01-expected-stopped-services-design.md`

## Global Constraints

- Do not change `server_stale` or `server_offline` behaviour.
- Keep `service_down` Critical for every service not listed on that server.
- The list is per server, never global.
- Normalize names to trimmed lowercase, de-duplicated, sorted.
- Allow at most 50 names, each at most 64 characters matching `[a-z0-9_-]+`.
- Do not change the create-server wizard in this scope.
- UI copy is English.

## Review Focus

- Mixed case and surrounding whitespace (` Mailman `) must normalize, not create a second entry or fail detection.
- A listed service that is actually running must remain **Ok**, not appear ignored.
- A server whose only stopped services are all expected must open no `service_down` issue.
- Invalid names must be rejected inline without saving any part of the list.
- A stopped service not on the list must remain **Critical** in both detection and the Services tab.

---

### Task 1: Persist the per-server list

**Files:**
- Create: `database/migrations/2026_12_01_000100_add_expected_stopped_services_to_servers_table.php`
- Modify: `app/Models/Server.php`
- Test: `tests/Feature/Servers/ExpectedStoppedServicesTest.php`

**Interfaces:**
- Consumes: existing `servers` table.
- Produces: `Server::$expected_stopped_services` cast to `array|null`; column `servers.expected_stopped_services`.

- [ ] **Step 1: Write the failing persistence test**

Create `tests/Feature/Servers/ExpectedStoppedServicesTest.php`:

```php
<?php

namespace Tests\Feature\Servers;

use App\Models\Server;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpectedStoppedServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_expected_stopped_services_are_stored_as_an_array(): void
    {
        $server = Server::query()->create([
            'name' => 'mail-01',
            'hostname' => 'mail-01.example.test',
            'expected_stopped_services' => ['mailman', 'exim'],
        ]);

        $this->assertSame(['mailman', 'exim'], $server->fresh()->expected_stopped_services);
    }

    public function test_expected_stopped_services_default_to_null(): void
    {
        $server = Server::query()->create([
            'name' => 'web-01',
            'hostname' => 'web-01.example.test',
        ]);

        $this->assertNull($server->fresh()->expected_stopped_services);
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `./tools/php.sh php artisan test tests/Feature/Servers/ExpectedStoppedServicesTest.php`

Expected: FAIL because the column or fillable attribute does not exist.

- [ ] **Step 3: Add the migration**

Create `database/migrations/2026_12_01_000100_add_expected_stopped_services_to_servers_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->json('expected_stopped_services')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn('expected_stopped_services');
        });
    }
};
```

- [ ] **Step 4: Add the model attribute and cast**

In `app/Models/Server.php`, add `'expected_stopped_services'` to `$fillable` beside `alerts_enabled`, and add `'expected_stopped_services' => 'array'` to `casts()` beside `issue_codes`.

- [ ] **Step 5: Run the test to verify it passes**

Run: `./tools/php.sh php artisan test tests/Feature/Servers/ExpectedStoppedServicesTest.php`

Expected: PASS (2 tests).

- [ ] **Step 6: Commit**

```bash
git add database/migrations/2026_12_01_000100_add_expected_stopped_services_to_servers_table.php app/Models/Server.php tests/Feature/Servers/ExpectedStoppedServicesTest.php
git commit -m "feat: store expected stopped services per server"
```

---

### Task 2: Suppress expected stopped services from `service_down`

**Files:**
- Modify: `app/Issues/IssueDetector.php:65-81` and `:291-326`
- Test: `tests/Unit/Issues/IssueDetectorTest.php`

**Interfaces:**
- Consumes: `Server::$expected_stopped_services` from Task 1.
- Produces: `IssueDetector::serviceDown(Server $server, array $panelMetrics, array $extensions): ?array`; the `service_down` issue value contains only unexpected down services.

- [ ] **Step 1: Write the failing detection tests**

Add these methods after `test_service_down_triggers_for_installed_enabled_and_stopped_services()` in `tests/Unit/Issues/IssueDetectorTest.php`:

```php
    public function test_expected_stopped_services_are_excluded_from_service_down(): void
    {
        $server = $this->server();
        $server->update(['expected_stopped_services' => ['mailman']]);

        $issues = $this->detect($this->sample(server: $server), [
            'service.mailman.installed' => 1,
            'service.mailman.enabled' => 1,
            'service.mailman.running' => 0,
            'service.httpd.installed' => 1,
            'service.httpd.enabled' => 1,
            'service.httpd.running' => 0,
        ], []);

        $this->assertSame(
            ['httpd'],
            $issues->details[AlertRule::ServiceDown->value]['value'],
        );
    }

    public function test_a_server_with_only_expected_stopped_services_has_no_service_down(): void
    {
        $server = $this->server();
        $server->update(['expected_stopped_services' => ['mailman']]);

        $issues = $this->detect($this->sample(server: $server), [
            'service.mailman.installed' => 1,
            'service.mailman.enabled' => 1,
            'service.mailman.running' => 0,
        ], []);

        $this->assertSame([], $issues->codes);
    }

    public function test_expected_stopped_service_matching_is_case_insensitive(): void
    {
        $server = $this->server();
        $server->update(['expected_stopped_services' => ['mailman']]);

        $issues = $this->detect($this->sample(server: $server), [
            'service.Mailman.installed' => 1,
            'service.Mailman.enabled' => 1,
            'service.Mailman.running' => 0,
        ], []);

        $this->assertSame([], $issues->codes);
    }
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `./tools/php.sh php artisan test tests/Unit/Issues/IssueDetectorTest.php --filter=expected`

Expected: FAIL because `service_down` still includes `mailman` or because the expected list is ignored.

- [ ] **Step 3: Pass the server into `serviceDown()`**

In `IssueDetector::detect()`, change the call to:

```php
$this->serviceDown($server, $panelMetrics, $extensions),
```

Change the method signature to:

```php
private function serviceDown(Server $server, array $panelMetrics, array $extensions): ?array
```

- [ ] **Step 4: Filter expected names while building `$down`**

Before the `foreach ($services as $name => $states)` loop, build:

```php
$expected = array_map(
    static fn (mixed $name): string => Str::lower(trim((string) $name)),
    (array) ($server->expected_stopped_services ?? []),
);
```

Inside the loop, immediately before `$down[] = (string) $name;`, add:

```php
if (in_array(Str::lower((string) $name), $expected, true)) {
    continue;
}
```

- [ ] **Step 5: Run the tests to verify they pass**

Run: `./tools/php.sh php artisan test tests/Unit/Issues/IssueDetectorTest.php --filter=expected`

Expected: PASS (3 tests).

- [ ] **Step 6: Commit**

```bash
git add app/Issues/IssueDetector.php tests/Unit/Issues/IssueDetectorTest.php
git commit -m "feat: skip expected stopped services in issue detection"
```

---

### Task 3: Mark expected stopped services in the Services tab

**Files:**
- Modify: `app/Support/MetricPresenter.php:40-52`, `:145-152`, `:290-309`
- Modify: `app/Livewire/Servers/Show.php:56-59`
- Modify: `resources/views/livewire/servers/tabs/panel.blade.php:65-83`
- Test: `tests/Unit/Support/MetricPresenterTest.php`

**Interfaces:**
- Consumes: `Server::$expected_stopped_services` from Task 1.
- Produces: `MetricPresenter::groups(array $flat, array $expectedStoppedServices = []): array`; a stopped listed service has `severity === 'ignored'`.

- [ ] **Step 1: Write the failing presenter test**

Add to `tests/Unit/Support/MetricPresenterTest.php`:

```php
    public function test_expected_stopped_services_are_marked_ignored_and_others_stay_critical(): void
    {
        $group = MetricPresenter::groups([
            'service.mailman.installed' => 1,
            'service.mailman.enabled' => 1,
            'service.mailman.running' => 0,
            'service.httpd.installed' => 1,
            'service.httpd.enabled' => 1,
            'service.httpd.running' => 0,
        ], ['mailman']);

        $services = collect($group['services'])->keyBy('name');

        $this->assertSame('ignored', $services['mailman']['severity']);
        $this->assertSame('critical', $services['httpd']['severity']);
    }

    public function test_an_expected_service_that_is_running_stays_ok(): void
    {
        $group = MetricPresenter::groups([
            'service.mailman.installed' => 1,
            'service.mailman.enabled' => 1,
            'service.mailman.running' => 1,
        ], ['mailman']);

        $this->assertSame('ok', $group['services'][0]['severity']);
    }
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `./tools/php.sh php artisan test tests/Unit/Support/MetricPresenterTest.php --filter=expected`

Expected: FAIL because `groups()` has no second parameter and returns `critical` for Mailman.

- [ ] **Step 3: Accept the expected list in the presenter**

Change the signature to:

```php
public static function groups(array $flat, array $expectedStoppedServices = []): array
```

At the start of the method, normalize it:

```php
$expectedStopped = array_map(
    static fn (mixed $name): string => Str::lower(trim((string) $name)),
    $expectedStoppedServices,
);
```

Change the per-service call to:

```php
'severity' => self::serviceSeverity($service, $expectedStopped),
```

Change `serviceSeverity()` to:

```php
private static function serviceSeverity(array $service, array $expectedStopped): string
{
    if ($service['installed'] === false) {
        return 'unknown';
    }

    if (
        $service['installed'] === true
        && $service['running'] === false
        && in_array(Str::lower($service['name']), $expectedStopped, true)
    ) {
        return 'ignored';
    }

    if ($service['installed'] === true && $service['running'] === false) {
        return 'critical';
    }

    if ($service['enabled'] === false) {
        return 'warning';
    }

    if ($service['running'] === true) {
        return 'ok';
    }

    return 'unknown';
}
```

- [ ] **Step 4: Pass the server list from `Show`**

In `app/Livewire/Servers/Show.php`, change the call to:

```php
$panel = MetricPresenter::groups(
    array_merge(
        $detail?->panel_metrics ?? [],
        $detail?->extensions ?? [],
    ),
    $this->server->expected_stopped_services ?? [],
);
```

- [ ] **Step 5: Render the neutral label**

In `resources/views/livewire/servers/tabs/panel.blade.php`, inside the service loop, compute:

```blade
@php
    $tone = match ($service['severity']) {
        'ok' => 'text-ok',
        'warning' => 'text-warning',
        'critical' => 'text-critical',
        default => 'text-text-muted',
    };
    $stateLabel = $service['severity'] === 'ignored'
        ? 'Stopped (ignored)'
        : ucfirst($service['severity']);
@endphp
```

Replace `{{ ucfirst($service['severity']) }}` with `{{ $stateLabel }}`.

- [ ] **Step 6: Run the tests to verify they pass**

Run: `./tools/php.sh php artisan test tests/Unit/Support/MetricPresenterTest.php`

Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Support/MetricPresenter.php app/Livewire/Servers/Show.php resources/views/livewire/servers/tabs/panel.blade.php tests/Unit/Support/MetricPresenterTest.php
git commit -m "feat: mark expected stopped services as ignored"
```

---

### Task 4: Edit, normalize, and validate the list

**Files:**
- Modify: `app/Livewire/Servers/Edit.php:20-105`
- Modify: `app/Services/Servers/ServerService.php:120-190`
- Modify: `resources/views/livewire/servers/edit.blade.php:190-235`
- Modify: `tests/Feature/Servers/ExpectedStoppedServicesTest.php`
- Modify: `CHANGELOG.md`

**Interfaces:**
- Consumes: `Server::$expected_stopped_services` from Task 1.
- Produces: `Edit::$expected_stopped_services` string form field; `ServerService::update()` accepts `expected_stopped_services` as a comma-separated string or an array and stores a normalized array.

- [ ] **Step 1: Write the failing edit tests**

Append these methods to `tests/Feature/Servers/ExpectedStoppedServicesTest.php` and add the required imports:

```php
use App\Livewire\Servers\Edit;
use App\Models\User;
use Livewire\Livewire;
```

```php
    public function test_edit_normalizes_and_saves_expected_stopped_services(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = Server::query()->create([
            'name' => 'mail-01',
            'hostname' => 'mail-01.example.test',
        ]);

        $this->actingAs($operator);

        Livewire::test(Edit::class, ['server' => $server])
            ->assertSet('expected_stopped_services', '')
            ->set('expected_stopped_services', ' Mailman, php-fpm, mailman ')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('expected_stopped_services', 'mailman, php-fpm');

        $this->assertSame(
            ['mailman', 'php-fpm'],
            $server->fresh()->expected_stopped_services,
        );
    }

    public function test_edit_rejects_an_invalid_service_name(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = Server::query()->create([
            'name' => 'mail-01',
            'hostname' => 'mail-01.example.test',
        ]);

        $this->actingAs($operator);

        Livewire::test(Edit::class, ['server' => $server])
            ->set('expected_stopped_services', 'mailman, bad service')
            ->call('save')
            ->assertHasErrors('expected_stopped_services.1');

        $this->assertNull($server->fresh()->expected_stopped_services);
    }

    public function test_edit_shows_the_stored_list(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = Server::query()->create([
            'name' => 'mail-01',
            'hostname' => 'mail-01.example.test',
            'expected_stopped_services' => ['exim', 'mailman'],
        ]);

        $this->actingAs($operator);

        Livewire::test(Edit::class, ['server' => $server])
            ->assertSee('Expected stopped services')
            ->assertSet('expected_stopped_services', 'exim, mailman');
    }
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `./tools/php.sh php artisan test tests/Feature/Servers/ExpectedStoppedServicesTest.php --filter=edit`

Expected: FAIL because the component property and form field do not exist.

- [ ] **Step 3: Add the component property and form state**

In `app/Livewire/Servers/Edit.php`:

- Add `public string $expected_stopped_services = '';` after `$alerts_enabled`.
- In `mount()`, add `$this->expected_stopped_services = implode(', ', $server->expected_stopped_services ?? []);`.
- In the `update()` payload, add `'expected_stopped_services' => $this->expected_stopped_services,`.
- After a successful save, add `$this->expected_stopped_services = implode(', ', $this->server->expected_stopped_services ?? []);`.

- [ ] **Step 4: Normalize and validate in `ServerService::update()`**

Add `use Illuminate\Support\Str;` to the imports.

Before the `Validator::make()` call, add:

```php
if (array_key_exists('expected_stopped_services', $attributes)) {
    $attributes['expected_stopped_services'] = $this->normalizeExpectedStoppedServices(
        $attributes['expected_stopped_services'],
    );
}
```

Add these rules to the validator:

```php
'expected_stopped_services' => ['sometimes', 'array', 'max:50'],
'expected_stopped_services.*' => ['string', 'max:64', 'regex:/^[a-z0-9_-]+$/'],
```

Pass these messages as the third argument:

```php
[
    'expected_stopped_services.max' => 'List at most 50 expected stopped services.',
    'expected_stopped_services.*.max' => 'Each service name must be 64 characters or fewer.',
    'expected_stopped_services.*.regex' => 'Use only lowercase letters, numbers, hyphens, and underscores in service names.',
]
```

Inside the transaction payload loop, add:

```php
if (array_key_exists('expected_stopped_services', $validated)) {
    $payload['expected_stopped_services'] = $validated['expected_stopped_services'];
}
```

Add the normalized list to the `server.updated` audit metadata:

```php
'expected_stopped_services' => $server->expected_stopped_services ?? [],
```

Add this private method at the end of the class:

```php
/**
 * @return list<string>
 */
private function normalizeExpectedStoppedServices(mixed $value): array
{
    if (is_string($value)) {
        $value = explode(',', $value);
    }

    if (! is_array($value)) {
        return [];
    }

    $names = [];

    foreach ($value as $name) {
        if (! is_scalar($name)) {
            continue;
        }

        $name = Str::lower(trim((string) $name));

        if ($name !== '') {
            $names[] = $name;
        }
    }

    $names = array_values(array_unique($names));
    sort($names);

    return $names;
}
```

- [ ] **Step 5: Add the form field**

In `resources/views/livewire/servers/edit.blade.php`, inside the Collection grid after the Alerts block, add:

```blade
<div class="sm:col-span-2">
    <label for="expected_stopped_services" class="field-label">Expected stopped services</label>
    <input
        id="expected_stopped_services"
        type="text"
        wire:model="expected_stopped_services"
        class="field"
        autocomplete="off"
        spellcheck="false"
        aria-describedby="expected-stopped-services-help expected-stopped-services-error"
        @error('expected_stopped_services') aria-invalid="true" @enderror
    >
    <p id="expected-stopped-services-help" class="mt-1.5 text-[11px] text-text-muted">
        Comma-separated. These installed services may stay stopped without opening a service down issue. Example: mailman.
    </p>
    @error('expected_stopped_services')
        <p id="expected-stopped-services-error" class="mt-1.5 text-[12px] text-critical">{{ $message }}</p>
    @enderror
</div>
```

- [ ] **Step 6: Document the change**

Under `## [Unreleased]` in `CHANGELOG.md`, add:

```markdown
### Added

- Per-server expected stopped services, so an installed but intentionally stopped service such as cPanel Mailman no longer opens a Critical service down issue.
```

- [ ] **Step 7: Run the focused tests**

Run:

```bash
./tools/php.sh php artisan test tests/Feature/Servers/ExpectedStoppedServicesTest.php
```

Expected: PASS (5 tests).

- [ ] **Step 8: Commit**

```bash
git add app/Livewire/Servers/Edit.php app/Services/Servers/ServerService.php resources/views/livewire/servers/edit.blade.php tests/Feature/Servers/ExpectedStoppedServicesTest.php CHANGELOG.md
git commit -m "feat: edit expected stopped services"
```

---

### Task 5: Full gate and review

**Files:**
- No new files.

**Interfaces:**
- Consumes: all previous tasks.
- Produces: a clean branch ready to merge.

- [ ] **Step 1: Run the full test gate**

Run:

```bash
./tools/test.sh
```

Expected: Pint clean and all PHPUnit tests pass.

- [ ] **Step 2: Run the JavaScript gate**

Run:

```bash
npm run test:js
```

Expected: all JS tests pass.

- [ ] **Step 3: Fix any failures and rerun the gates**

Fix only regressions caused by this feature, then rerun both commands until clean.

- [ ] **Step 4: Commit any final fixes**

```bash
git add -A
git commit -m "test: cover expected stopped services"
```

Skip this commit when no files changed.
