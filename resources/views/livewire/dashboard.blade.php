@php
    $latestSampleAt = $latestSample
        ? \Illuminate\Support\Carbon::parse($latestSample)->timezone('Asia/Jakarta')
        : null;
    $freshness = $latestSampleAt
        ? 'Last sample '.($latestSampleAt->isSameDay(now('Asia/Jakarta'))
            ? $latestSampleAt->format('H:i:s')
            : $latestSampleAt->format('d M Y · H:i:s')).' WIB'
        : 'No samples yet';
    $metrics = [
        ['label' => 'Online', 'value' => $summary['online'].'/'.$summary['total'], 'meta' => $summary['total'] > 0 ? round($summary['online'] / $summary['total'] * 100).'% reporting' : 'No servers', 'dot' => null],
        ['label' => 'Attention', 'value' => (string) $summary['attention'], 'meta' => 'Health warning or critical', 'dot' => $summary['attention'] > 0 ? 'warning' : null],
        ['label' => 'Hot resources', 'value' => (string) $summary['hot'], 'meta' => 'CPU · RAM · disk ≥ warning', 'dot' => null],
        ['label' => 'Not reporting', 'value' => (string) $summary['gaps'], 'meta' => 'Stale · offline · never', 'dot' => $summary['gaps'] > 0 ? 'unknown' : null],
        ['label' => 'Open alerts', 'value' => (string) $summary['open_alerts'], 'meta' => 'Unacknowledged', 'dot' => $summary['open_alerts'] > 0 ? 'critical' : null],
        ['label' => 'Samples / min', 'value' => (string) $summary['samples_per_minute'], 'meta' => 'From online intervals', 'dot' => null],
    ];
@endphp

<div
    @if (config('noc.realtime.enabled'))
        data-realtime="dashboard"
        x-data="nocRealtimeRefresh({ listeners: [{ channel: 'fleet', event: 'SampleStored' }, { channel: 'alerts', event: 'AlertChanged' }, { channel: 'fleet', event: 'OperationsChanged' }], debounce: {{ (int) config('noc.realtime.debounce_ms', 750) }}, method: 'refreshSummary' })"
    @endif
>
<x-ui.page>
    <x-ui.page-header
        title="Fleet"
        :summary="$summary['total'].' '.($summary['total'] === 1 ? 'server' : 'servers').' · '.$summary['online'].' reporting'"
    >
        <x-slot:actions>
            <p class="font-mono text-[11px] text-text-muted sm:mr-2" data-live-value>{{ $freshness }}</p>
            <a href="{{ route('servers.create') }}" class="primary-button">Add server</a>
        </x-slot:actions>
    </x-ui.page-header>

    <x-fleet-composition :counts="$summary" class="mt-6" />

    <x-ui.summary-strip class="mt-4">
        @foreach ($metrics as $metric)
            <x-ui.metric-item
                :label="$metric['label']"
                :value="$metric['value']"
                :meta="$metric['meta']"
                :dot="$metric['dot']"
                :live="true"
            />
        @endforeach
    </x-ui.summary-strip>

    <div class="mt-8 grid gap-8 xl:grid-cols-[minmax(0,1fr)_360px]">
        <div class="min-w-0">
            <livewire:servers.server-table />
        </div>

        <aside class="flex min-w-0 flex-col gap-8" aria-label="Fleet overview">
            <section aria-labelledby="open-alerts-heading">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 id="open-alerts-heading" class="text-[15px] font-semibold text-text">Open alerts</h2>
                    <a href="{{ route('alerts.index') }}" class="text-[12px] text-focus hover:underline">View all</a>
                </div>

                @if ($openAlerts->isEmpty())
                    <p class="mt-3 border-t border-divider pt-3 text-[12px] text-text-muted">No open alerts.</p>
                @else
                    <ul class="mt-3 border-t border-divider">
                        @foreach ($openAlerts as $alert)
                            @php
                                $severity = $alert->severity->value;
                                $severityText = $severity === 'critical' ? 'text-critical' : 'text-warning';
                                $severityDot = $severity === 'critical' ? 'bg-critical' : 'bg-warning';
                            @endphp
                            <li class="border-b border-divider py-3" wire:key="open-alert-{{ $alert->id }}">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <span class="size-1.5 shrink-0 rounded-full {{ $severityDot }}" aria-hidden="true"></span>
                                            <a href="{{ route('alerts.show', $alert) }}" class="truncate text-[13px] font-medium text-text hover:underline">{{ $alert->title }}</a>
                                        </div>
                                        <p class="mt-1 pl-3.5 text-[12px] leading-5 text-text-muted">
                                            {{ $alert->server?->name ?? 'Unknown server' }} · {{ $alert->message }}
                                        </p>
                                    </div>
                                    <span class="shrink-0 font-mono text-[11px] text-text-muted">{{ $alert->last_seen_at?->diffForHumans(short: true) ?? '—' }}</span>
                                </div>
                                <p class="mt-1 pl-3.5 text-[11px] font-medium uppercase tracking-[0.06em] {{ $severityText }}">
                                    {{ ucfirst($severity) }}
                                </p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section aria-labelledby="collection-heading">
                <h2 id="collection-heading" class="text-[15px] font-semibold text-text">Collection</h2>
                <dl class="mt-3 border-t border-divider text-[12px]">
                    <div class="flex items-baseline justify-between gap-4 border-b border-divider py-2.5">
                        <dt class="text-text-muted">Agents reporting</dt>
                        <dd class="font-mono text-text">{{ $collection['agents'] }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-4 border-b border-divider py-2.5">
                        <dt class="text-text-muted">Scheduler heartbeat</dt>
                        <dd class="font-mono {{ str_starts_with($collection['scheduler_heartbeat'], 'Delayed') || $collection['scheduler_heartbeat'] === 'Not yet' ? 'text-critical' : 'text-text' }}">{{ $collection['scheduler_heartbeat'] }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-4 border-b border-divider py-2.5">
                        <dt class="text-text-muted">Last rollup</dt>
                        <dd class="font-mono {{ str_contains($collection['last_rollup'], 'Delayed') || str_contains($collection['last_rollup'], 'failed') || $collection['last_rollup'] === 'Not yet' ? 'text-critical' : (str_starts_with($collection['last_rollup'], 'Running') ? 'text-warning' : 'text-text') }}">{{ $collection['last_rollup'] }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-4 border-b border-divider py-2.5">
                        <dt class="text-text-muted">Last prune</dt>
                        <dd class="font-mono {{ str_contains($collection['last_prune'], 'Delayed') || str_contains($collection['last_prune'], 'failed') || $collection['last_prune'] === 'Not yet' ? 'text-critical' : (str_starts_with($collection['last_prune'], 'Running') ? 'text-warning' : 'text-text') }}">{{ $collection['last_prune'] }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-4 border-b border-divider py-2.5">
                        <dt class="text-text-muted">Next retention</dt>
                        <dd class="font-mono text-text">{{ $collection['next_retention'] }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-4 border-b border-divider py-2.5">
                        <dt class="text-text-muted">Failed jobs</dt>
                        <dd class="font-mono {{ $collection['failed_jobs'] > 0 ? 'text-critical' : 'text-text' }}">{{ $collection['failed_jobs'] }}</dd>
                    </div>
                </dl>
                @if ($collection['database'] !== null)
                    <p class="mt-3 font-mono text-[11px] leading-5 text-text-muted">
                        SQLite {{ $collection['database'] }}
                        @if ($collection['wal'] !== null)
                            · WAL {{ $collection['wal'] }}
                        @endif
                        · {{ $summary['total'] }} {{ $summary['total'] === 1 ? 'agent' : 'agents' }}
                    </p>
                @endif
            </section>

        </aside>
    </div>

    @if ($canViewActivity)
        <section class="mt-8" data-dashboard-activity aria-labelledby="activity-heading">
            <div class="flex items-baseline justify-between gap-3">
                <h2 id="activity-heading" class="text-[15px] font-semibold text-text">Activity</h2>
                <a href="{{ route('activity.index') }}" class="text-[12px] text-focus hover:underline">Open audit log</a>
            </div>

            @if ($activityEvents->isEmpty())
                <p class="mt-3 border-t border-divider pt-3 text-[12px] text-text-muted">No activity yet.</p>
            @else
                <ol class="mt-3 border-t border-divider">
                    @foreach ($activityEvents as $event)
                        @php($subject = $this->activitySubject($event, $activityServerNames))
                        <li class="grid grid-cols-[52px_minmax(0,1fr)] gap-3 border-b border-divider py-2.5" wire:key="activity-{{ $event->id }}">
                            <span class="font-mono text-[11px] leading-5 text-text-muted">{{ $event->created_at?->timezone('Asia/Jakarta')->format('H:i:s') ?? '—' }}</span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                                    <span class="text-[12px] text-text-sub">{{ $event->user?->name ?? 'System' }}</span>
                                    <span class="text-[12px] font-medium text-text">{{ $this->actionLabel($event->action) }}</span>
                                </div>
                                @if ($subject !== '')
                                    <p class="truncate font-mono text-[11px] text-text-muted">{{ $subject }}</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    @endif
</x-ui.page>
</div>
