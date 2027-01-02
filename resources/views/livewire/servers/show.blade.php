<div
    @if (config('noc.realtime.enabled'))
        wire:poll.60s.visible="pollRefresh"
        data-realtime="server-detail"
        x-data="nocRealtimeRefresh({ listeners: [{ channel: 'server.{{ $server->getKey() }}', event: 'SampleStored' }, { channel: 'server.{{ $server->getKey() }}', event: 'ServerChanged' }, { channel: 'server.{{ $server->getKey() }}', event: 'AlertChanged' }], debounce: {{ (int) config('noc.realtime.debounce_ms', 750) }} })"
    @else
        wire:poll.30s.visible="pollRefresh"
    @endif
>
    @section('title')
        {{ $server->name }} · NOC Center
    @endsection
    @section('breadcrumb')
        <a href="{{ route('dashboard') }}" class="hover:text-text">Fleet</a>
        <span class="px-2 text-border-strong">/</span>
        <span class="text-text">{{ $server->name }}</span>
    @endsection

    <x-ui.page>
        <x-ui.page-header>
            <x-slot:before>
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1.5 text-[13px] text-text-muted hover:text-text">
                    <x-heroicon-o-arrow-left class="size-3.5" />
                    Back to fleet
                </a>
            </x-slot:before>

            <x-slot:heading>
                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-2">
                    <h1 class="page-header__title">{{ $server->name }}</h1>
                    <x-status :state="$statusState" :label="$this->statusLabel()" />
                </div>
            </x-slot:heading>

            <x-slot:lead>
                <p class="page-header__summary flex flex-wrap items-center gap-x-2">
                    <span>{{ $server->hostname }}</span>
                    <span class="text-border-strong">·</span>
                    <span>{{ $server->server_type ?: 'Unassigned' }}</span>
                    <span class="text-border-strong">·</span>
                    <span>{{ $server->panel ?: 'No panel' }}</span>
                    <span class="text-border-strong">·</span>
                    <span>{{ $server->agent_version ? 'agent v'.$server->agent_version : 'agent unknown' }}</span>
                    <span class="text-border-strong">·</span>
                    <span>{{ $server->interval_seconds }}s interval</span>
                </p>
            </x-slot:lead>

            <x-slot:after>
                @if ($server->last_seen_at !== null)
                    <p class="mt-1 text-[12px] text-text-muted">{{ $lastSeen }}</p>
                @endif

                @if ($issueLabels !== [])
                    <ul class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-[12px] {{ $server->health->value === 'critical' ? 'text-critical' : 'text-warning' }}">
                        @foreach ($issueLabels as $issue)
                            <li>{{ $issue }}</li>
                        @endforeach
                    </ul>
                @endif
            </x-slot:after>

            <x-slot:actions>
                @if ($canViewSnapshot)
                    <a href="{{ route('servers.snapshot', $server) }}" class="secondary-button">Stored snapshot</a>
                @endif
                @if ($canOperate)
                    <a href="{{ route('servers.tokens', $server) }}" class="secondary-button">Manage tokens</a>
                    <a href="{{ route('servers.edit', $server) }}" class="secondary-button">Edit server</a>
                @endif
            </x-slot:actions>
        </x-ui.page-header>

    @if ($server->status() === \App\Enums\ServerStatus::NeverSeen)
        <div class="mt-6 border-y border-divider py-5">
            <p class="text-[13px] font-medium text-text">Waiting for first check-in</p>
            <p class="mt-1 text-[13px] text-text-sub">
                This server has not sent a sample yet. Install the agent with its token, then the live metrics appear here.
            </p>
        </div>
    @elseif ($server->status() === \App\Enums\ServerStatus::Offline)
        <div class="mt-6 border-y border-divider py-5">
            <p class="text-[13px] font-medium text-text">
                Data ends {{ $sample?->collected_at->diffForHumans(short: true) ?? $server->last_seen_at?->diffForHumans(short: true) ?? 'unknown' }}
            </p>
            <p class="mt-1 text-[13px] text-text-sub">
                No sample has arrived within the offline window. The last recorded values are shown below and are not live.
            </p>
        </div>
    @endif

    <x-ui.summary-strip class="mt-6">
        @foreach ($metrics as $metric)
            <x-ui.metric-item
                :label="$metric['label']"
                :value="$metric['value']"
                :meta="$metric['meta']"
                :live="true"
            />
        @endforeach
    </x-ui.summary-strip>

    <x-ui.tabs label="Server sections" class="mt-8">
        @foreach (['overview' => 'Overview', 'performance' => 'Performance', 'panel' => 'Panel', 'modules' => 'Modules', 'vulnerabilities' => 'Vulnerabilities', 'alerts' => 'Alerts', 'history' => 'History'] as $key => $label)
            @continue($key === 'history' && ! $canViewHistory)

            <a
                href="{{ route('servers.show', ['server' => $server, 'tab' => $key, 'range' => $range]) }}"
                class="tab"
                @if ($tab === $key) aria-current="page" @endif
            >
                {{ $label }}
            </a>
        @endforeach
    </x-ui.tabs>

    @if ($tab === 'overview')
        <div class="mt-6 grid gap-8 xl:grid-cols-[minmax(0,1fr)_340px]">
            <section aria-labelledby="performance-heading" class="space-y-8">
                <div>
                    <h2 id="performance-heading" class="text-[15px] font-semibold text-text">Performance</h2>
                    <p class="mt-1 text-[12px] text-text-muted">Last hour</p>
                </div>

                <p class="text-[12px] text-text-muted">Data as of {{ $sample?->collected_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') ?? 'no sample received' }}{{ $sample ? ' WIB' : '' }}</p>

                <x-series-chart :chart="$charts['resources']" :sample="$sample" :interval="$server->interval_seconds" :height="280" />
                <x-series-chart :chart="$charts['load']" :sample="$sample" :interval="$server->interval_seconds" :height="240" />
                <x-series-chart :chart="$charts['network']" :sample="$sample" :interval="$server->interval_seconds" :height="240" />
            </section>

            <aside class="space-y-6">
                <section aria-labelledby="issues-heading">
                    <h2 id="issues-heading" class="text-[15px] font-semibold text-text">Active issues</h2>
                    <p class="mt-1 text-[12px] text-text-muted">{{ $issueLabels === [] ? 'No active issues' : count($issueLabels).' reported' }}</p>
                    <ul class="mt-3 border-t border-divider">
                        @forelse ($issueLabels as $issue)
                            <li class="flex items-start gap-2 border-b border-divider py-2.5 text-[13px] text-text-sub">
                                <span class="mt-1.5 size-1.5 shrink-0 rounded-full {{ $server->health->value === 'critical' ? 'bg-critical' : 'bg-warning' }}"></span>
                                {{ $issue }}
                            </li>
                        @empty
                            <li class="border-b border-divider py-3 text-[13px] text-text-muted">Resource checks are within limits.</li>
                        @endforelse
                    </ul>
                </section>

                <section aria-labelledby="agent-heading">
                    <h2 id="agent-heading" class="text-[15px] font-semibold text-text">Server facts</h2>
                    <dl class="mt-3 border-t border-divider">
                        @foreach ($itsm as $label => $value)
                            <div class="flex items-baseline justify-between gap-4 border-b border-divider py-2">
                                <dt class="text-[12px] text-text-muted">{{ $label }}</dt>
                                <dd class="text-right text-[12px] text-text-sub">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            </aside>
        </div>
    @elseif ($tab === 'performance')
        <section class="mt-6" aria-labelledby="range-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="range-heading" class="text-[15px] font-semibold text-text">Resource history</h2>
                    <p class="mt-1 text-[12px] text-text-muted">Downsampled for longer ranges</p>
                </div>
                <x-ui.tabs label="Time range" class="text-[12px]">
                    @foreach ($ranges as $key)
                        <a
                            href="{{ route('servers.show', ['server' => $server, 'tab' => 'performance', 'range' => $key]) }}"
                            class="tab"
                            @if ($range === $key) aria-current="page" @endif
                        >
                            {{ $key }}
                        </a>
                    @endforeach
                </x-ui.tabs>
            </div>

            <p class="mt-4 text-[12px] text-text-muted">Data as of {{ $sample?->collected_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') ?? 'no sample received' }}{{ $sample ? ' WIB' : '' }}</p>

            <div class="mt-4 grid gap-8 xl:grid-cols-2">
                @foreach ($charts as $chart)
                    <x-series-chart :chart="$chart" :sample="$sample" :interval="$server->interval_seconds" />
                @endforeach
            </div>

            <p class="mt-6 border-t border-divider pt-3 text-[12px] text-text-muted">
                Series are read from raw samples up to 24 hours and from rollups for longer ranges. Missing data stays blank.
            </p>
        </section>
    @elseif ($tab === 'panel')
        <section class="mt-6" aria-labelledby="panel-heading">
            <h2 id="panel-heading" class="text-[15px] font-semibold text-text">Panel metrics</h2>
            <p class="mt-1 text-[12px] text-text-muted">cPanel and security facts reported by the agent.</p>
            <p class="mt-4 text-[12px] text-text-muted">Data as of {{ $sample?->collected_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') ?? 'no sample received' }}{{ $sample ? ' WIB' : '' }}</p>
            @include('livewire.servers.tabs.panel', ['panel' => $panel])
        </section>
    @elseif ($tab === 'modules')
        <section class="mt-6" aria-labelledby="modules-heading">
            <h2 id="modules-heading" class="text-[15px] font-semibold text-text">Module freshness</h2>
            <p class="mt-1 text-[12px] text-text-muted">SMART, quota, Imunify, and database module state.</p>
            <p class="mt-4 text-[12px] text-text-muted">Data as of {{ $sample?->collected_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') ?? 'no sample received' }}{{ $sample ? ' WIB' : '' }}</p>
            @include('livewire.servers.tabs.modules', ['modules' => $panel])
        </section>
    @elseif ($tab === 'vulnerabilities')
        @include('livewire.servers.tabs.vulnerabilities', ['vulnerability' => $vulnerability])
    @elseif ($tab === 'alerts')
        <section class="mt-6" aria-labelledby="alerts-heading">
            <h2 id="alerts-heading" class="text-[15px] font-semibold text-text">Alerts</h2>
            <p class="mt-1 text-[12px] text-text-muted">Open, acknowledged, and recently resolved alerts for this server.</p>

            @if ($alerts->isEmpty())
                <div class="mt-4 border-y border-divider py-8 text-center text-[13px] text-text-muted">
                    No alerts have been recorded for this server.
                </div>
            @else
                <x-ui.table-surface class="mt-4">
                    <div class="overflow-x-auto">
                        <table class="data-table table-responsive">
                            <caption class="sr-only">Alerts for this server</caption>
                            <thead>
                                <tr class="table-heading">
                                    <th scope="col" class="w-[112px] font-medium">Severity</th>
                                    <th scope="col" class="font-medium">Alert</th>
                                    <th scope="col" class="w-[136px] font-medium">Status</th>
                                    <th scope="col" class="w-[120px] text-right font-medium">Last seen</th>
                                </tr>
                            </thead>
                            <tbody data-mobile-list class="mobile-record-list">
                                @foreach ($alerts as $alert)
                                    <tr class="mobile-record align-top text-[13px]">
                                        <td data-label="Severity">
                                            <span class="{{ $alert->severity->value === 'critical' ? 'text-critical' : 'text-warning' }}">
                                                {{ ucfirst($alert->severity->value) }}
                                            </span>
                                        </td>
                                        <td class="text-text" data-label="Alert">{{ $alert->title }}</td>
                                        <td class="text-text-sub" data-label="Status">{{ ucfirst($alert->status->value) }}</td>
                                        <td class="text-right text-[12px] text-text-muted" data-label="Last seen">
                                            {{ $alert->last_seen_at?->diffForHumans(short: true) ?? '—' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-ui.table-surface>
            @endif
        </section>
    @elseif ($tab === 'history')
        <section class="mt-6" aria-labelledby="history-heading">
            <h2 id="history-heading" class="text-[15px] font-semibold text-text">History</h2>

            @if (! $canViewHistory)
                <p class="mt-3 border-y border-divider py-6 text-[13px] text-text-sub">
                    History is restricted to operators and administrators.
                </p>
            @else
                <p class="mt-1 text-[12px] text-text-muted">Audit events for this server and its tokens.</p>

                @if ($history->isEmpty())
                    <div class="mt-4 border-y border-divider py-8 text-center text-[13px] text-text-muted">
                        No audit events have been recorded for this server.
                    </div>
                @else
                    <ol class="mt-4 border-t border-divider">
                        @foreach ($history as $event)
                            <li class="flex flex-wrap items-baseline gap-x-4 gap-y-1 border-b border-divider py-2.5 text-[13px]">
                                <span class="w-16 shrink-0 text-[11px] text-text-muted">
                                    {{ $event->created_at?->timezone('Asia/Jakarta')->format('H:i:s') }}
                                </span>
                                <span class="min-w-32 text-text-sub">{{ $actors[$event->user_id] ?? 'System' }}</span>
                                <span class="font-medium text-text">{{ $event->action }}</span>
                                @if (isset($event->meta_json['note']))
                                    <span class="text-text-muted">{{ $event->meta_json['note'] }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            @endif
        </section>
    @endif
    </x-ui.page>
</div>
