<?php

namespace App\Services\Servers;

use App\Alerts\AlertEngine;
use App\Enums\AlertStatus;
use App\Enums\ServerHealth;
use App\Events\ServerChanged;
use App\Models\Alert;
use App\Models\Server;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Tokens\TokenService;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

class ServerService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TokenService $tokenService,
        private readonly AlertEngine $alertEngine,
    ) {
        //
    }

    /**
     * Create a monitored server and record who registered it.
     *
     * `name`, `hostname` and the identifying metadata are trimmed before
     * validation, so a whitespace name is rejected as empty. An empty `panel`
     * is normalised to `none`. Name uniqueness includes soft-deleted rows
     * because the underlying unique index still reserves the name. Health,
     * issue codes and the active flag are forced on create, so they cannot be
     * mass-assigned. Metadata is never unique and the primary IP is
     * identification only, never derived from the request or agent.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    public function create(array $attributes, ?User $actor = null): Server
    {
        foreach (['name', 'hostname', 'server_type', 'provider', 'location', 'ip_address', 'label'] as $key) {
            if (isset($attributes[$key]) && is_string($attributes[$key])) {
                $attributes[$key] = trim($attributes[$key]);
            }
        }

        foreach (['server_type', 'provider', 'location', 'ip_address', 'label'] as $key) {
            if (($attributes[$key] ?? null) === '') {
                $attributes[$key] = null;
            }
        }

        $validated = Validator::make($attributes, [
            'name' => ['required', 'string', 'max:100', Rule::unique('servers', 'name')],
            'hostname' => ['required', 'string', 'max:255'],
            'panel' => ['sometimes', 'string', 'max:32'],
            'server_type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'provider' => ['sometimes', 'nullable', 'string', 'max:100'],
            'location' => ['sometimes', 'nullable', 'string', 'max:100'],
            'ip_address' => ['sometimes', 'nullable', 'string', 'max:45', 'ip'],
            'label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'alerts_enabled' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'interval_seconds' => ['sometimes', 'integer', 'between:10,3600'],
        ])->validate();

        $panel = $validated['panel'] ?? 'none';

        $server = Server::query()->create([
            'name' => $validated['name'],
            'hostname' => $validated['hostname'],
            'panel' => $panel === '' ? 'none' : $panel,
            'server_type' => $validated['server_type'] ?? null,
            'provider' => $validated['provider'] ?? null,
            'location' => $validated['location'] ?? null,
            'ip_address' => $validated['ip_address'] ?? null,
            'label' => $validated['label'] ?? null,
            'alerts_enabled' => filter_var($validated['alerts_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'notes' => $validated['notes'] ?? null,
            'interval_seconds' => (int) ($validated['interval_seconds'] ?? 60),
            'health' => ServerHealth::Unknown,
            'issue_codes' => [],
            'is_active' => true,
            'last_seen_at' => null,
            'stale_after' => null,
            'offline_after' => null,
        ]);

        $this->audit->log(
            'server.created',
            $server,
            ['server_id' => $server->getKey()],
            $actor?->id,
        );

        Realtime::emit(new ServerChanged(
            serverId: (string) $server->getKey(),
            change: 'created',
        ));

        return $server;
    }

    /**
     * Update editable metadata and collection settings.
     *
     * Health, issue codes and the active flag are owned by ingest/liveness and
     * are never written here. Blank optional fields become NULL. Name
     * uniqueness ignores the row being edited but still reserves names of
     * soft-deleted servers. When `alerts_enabled` changes from true to false,
     * the server's open/acknowledged alerts are closed administratively with
     * no recovery delivery (R39/R44).
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    public function update(Server $server, array $attributes, ?User $actor = null): Server
    {
        foreach (['name', 'hostname', 'server_type', 'provider', 'location', 'ip_address', 'label', 'notes'] as $key) {
            if (array_key_exists($key, $attributes) && is_string($attributes[$key])) {
                $attributes[$key] = trim($attributes[$key]);
            }
        }

        foreach (['server_type', 'provider', 'location', 'ip_address', 'label', 'notes'] as $key) {
            if (($attributes[$key] ?? null) === '') {
                $attributes[$key] = null;
            }
        }

        if (array_key_exists('expected_stopped_services', $attributes)) {
            $attributes['expected_stopped_services'] = $this->normalizeExpectedStoppedServices(
                $attributes['expected_stopped_services'],
            );
        }

        $validated = Validator::make($attributes, [
            'name' => ['required', 'string', 'max:100', Rule::unique('servers', 'name')->ignore($server->getKey())],
            'hostname' => ['required', 'string', 'max:255'],
            'server_type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'provider' => ['sometimes', 'nullable', 'string', 'max:100'],
            'location' => ['sometimes', 'nullable', 'string', 'max:100'],
            'ip_address' => ['sometimes', 'nullable', 'string', 'max:45', 'ip'],
            'label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'alerts_enabled' => ['sometimes', 'boolean'],
            'expected_stopped_services' => ['sometimes', 'array', 'max:50'],
            'expected_stopped_services.*' => ['string', 'max:64', 'regex:/^[a-z0-9_-]+$/'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'interval_seconds' => ['sometimes', 'integer', 'between:10,3600'],
        ], [
            'expected_stopped_services.max' => 'List at most 50 expected stopped services.',
            'expected_stopped_services.*.max' => 'Each service name must be 64 characters or fewer.',
            'expected_stopped_services.*.regex' => 'Use only lowercase letters, numbers, hyphens, and underscores in service names.',
        ])->validate();

        $wasEnabled = (bool) $server->alerts_enabled;

        $updated = DB::transaction(function () use ($server, $validated, $wasEnabled, $actor): Server {
            $payload = [];

            foreach (['name', 'hostname', 'server_type', 'provider', 'location', 'ip_address', 'label', 'notes'] as $key) {
                if (array_key_exists($key, $validated)) {
                    $payload[$key] = $validated[$key];
                }
            }

            if (array_key_exists('interval_seconds', $validated)) {
                $payload['interval_seconds'] = (int) $validated['interval_seconds'];
            }

            if (array_key_exists('alerts_enabled', $validated)) {
                $payload['alerts_enabled'] = filter_var($validated['alerts_enabled'], FILTER_VALIDATE_BOOLEAN);
            }

            if (array_key_exists('expected_stopped_services', $validated)) {
                $payload['expected_stopped_services'] = $validated['expected_stopped_services'];
            }

            $server->fill($payload)->save();

            $alertsEnabled = (bool) $server->alerts_enabled;
            $closed = 0;

            if ($wasEnabled && ! $alertsEnabled) {
                $closed = $this->alertEngine->closeForDisabledAlerts($server, $actor);
            }

            $this->audit->log(
                'server.updated',
                $server,
                [
                    'server_id' => $server->getKey(),
                    'alerts_enabled' => $alertsEnabled,
                    'expected_stopped_services' => $server->expected_stopped_services ?? [],
                    'closed_alerts' => $closed,
                ],
                $actor?->getKey(),
            );

            return $server;
        });

        Realtime::emit(new ServerChanged(
            serverId: (string) $updated->getKey(),
            change: 'updated',
        ));

        return $updated;
    }

    /**
     * Soft-delete a server as an administrative action.
     *
     * Every token is revoked, every open/acknowledged alert is resolved with
     * `notify: false` (no recovery email/Telegram — this is not a condition
     * recovery), and the deletion is audited. Metrics are retained; pruning
     * remains the retention job's responsibility.
     */
    public function delete(Server $server, ?User $actor = null): void
    {
        $serverId = (string) $server->getKey();

        DB::transaction(function () use ($server, $actor): void {
            $revoked = 0;

            foreach ($server->tokens()->get() as $token) {
                $wasRevoked = $token->revoked_at !== null;

                $this->tokenService->revoke($token, $actor);

                if (! $wasRevoked) {
                    $revoked++;
                }
            }

            $alerts = Alert::query()
                ->where('server_id', $server->getKey())
                ->whereIn('status', [AlertStatus::Open->value, AlertStatus::Acknowledged->value])
                ->lockForUpdate()
                ->get();

            foreach ($alerts as $alert) {
                $this->alertEngine->resolve($alert, $actor, 'Server deleted', false);
            }

            $server->delete();

            $this->audit->log(
                'server.deleted',
                $server,
                [
                    'server_id' => $server->getKey(),
                    'revoked_count' => $revoked,
                    'resolved_count' => $alerts->count(),
                ],
                $actor?->getKey(),
            );
        });

        Realtime::emit(new ServerChanged(
            serverId: $serverId,
            change: 'deleted',
        ));
    }

    /**
     * Count the rows that a purge of this server would cascade-delete.
     *
     * Details and deliveries have no `server_id`; they are counted through
     * their parent sample or alert. Counting never writes anything, so it is
     * safe for a dry run.
     *
     * @return array{samples: int, details: int, rollups: int, alerts: int, deliveries: int, tokens: int}
     */
    public function purgeCounts(Server $server): array
    {
        $serverId = (string) $server->getKey();

        return [
            'samples' => DB::table('metric_samples')->where('server_id', $serverId)->count(),
            'details' => DB::table('metric_details')
                ->join('metric_samples', 'metric_samples.id', '=', 'metric_details.sample_id')
                ->where('metric_samples.server_id', $serverId)
                ->count(),
            'rollups' => DB::table('metric_rollups')->where('server_id', $serverId)->count(),
            'alerts' => DB::table('alerts')->where('server_id', $serverId)->count(),
            'deliveries' => DB::table('alert_deliveries')
                ->join('alerts', 'alerts.id', '=', 'alert_deliveries.alert_id')
                ->where('alerts.server_id', $serverId)
                ->count(),
            'tokens' => DB::table('server_tokens')->where('server_id', $serverId)->count(),
        ];
    }

    /**
     * Permanently delete one soft-deleted server and everything that cascades.
     *
     * Only a soft-deleted row may be purged, so callers must soft-delete
     * first. The audit event is written before the force delete and is never
     * removed by the cascade. No backup is taken here; the command prints the
     * backup reminder.
     *
     * @return array{samples: int, details: int, rollups: int, alerts: int, deliveries: int, tokens: int}
     *
     * @throws LogicException When the server is not soft-deleted.
     */
    public function purge(Server $server, ?User $actor = null, string $trigger = 'manual'): array
    {
        if (! $server->trashed()) {
            throw new LogicException('Only soft-deleted servers can be purged; soft-delete the server first.');
        }

        // Count and delete in one transaction so the reported counts describe
        // exactly the rows the force delete removes.
        return DB::transaction(function () use ($server, $actor, $trigger): array {
            $counts = $this->purgeCounts($server);

            $this->audit->log(
                'server.purged',
                $server,
                [
                    'server_id' => $server->getKey(),
                    'name' => $server->name,
                    'counts' => $counts,
                    'trigger' => $trigger,
                ],
                $actor?->getKey(),
            );

            $server->forceDelete();

            return $counts;
        });
    }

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
}
