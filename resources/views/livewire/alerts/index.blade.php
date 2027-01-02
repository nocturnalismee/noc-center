<div
    @if (config('noc.realtime.enabled'))
        wire:poll.60s.visible="pollRefresh"
        data-realtime="alerts-index"
        x-data="nocRealtimeRefresh({ listeners: [{ channel: 'alerts', event: 'AlertChanged' }], debounce: {{ (int) config('noc.realtime.debounce_ms', 750) }} })"
    @else
        wire:poll.30s.visible="pollRefresh"
    @endif
>
    @section('title', 'Alerts · NOC Center')
    @section('breadcrumb')
        <a href="{{ route('dashboard') }}" class="hover:text-text">Fleet</a>
        <span class="px-2 text-border-strong">/</span>
        <span class="text-text">Alerts</span>
    @endsection

    <x-ui.page>
        <x-ui.page-header title="Alerts">
            <x-slot:lead>
                <p class="page-header__summary flex flex-wrap items-center gap-x-2">
                    <span>{{ $counts['open'] }} open</span>
                    <span class="text-border-strong">·</span>
                    <span>{{ $counts['critical'] }} critical active</span>
                    <span class="text-border-strong">·</span>
                    <span>{{ $counts['acknowledged'] }} acknowledged</span>
                    <span class="text-border-strong">·</span>
                    <span>{{ $counts['resolved'] }} resolved</span>
                </p>
            </x-slot:lead>
        </x-ui.page-header>

    <x-ui.tabs label="Alert status" class="mt-6">
        @foreach (['open' => 'Open', 'acknowledged' => 'Acknowledged', 'resolved' => 'Resolved', 'all' => 'All'] as $key => $label)
            <button
                type="button"
                wire:click="$set('status', '{{ $key }}')"
                class="tab"
                aria-pressed="{{ $status === $key ? 'true' : 'false' }}"
            >
                {{ $label }}
                <span class="font-mono text-[12px] text-text-muted">{{ $counts[$key] }}</span>
            </button>
        @endforeach
    </x-ui.tabs>

    <div class="mt-3 flex flex-wrap items-center gap-3" data-table-toolbar>
        <label for="severity-filter" class="sr-only">Severity</label>
        <select id="severity-filter" wire:model.live="severity" class="field h-9 w-auto min-w-32">
            <option value="all">All severities</option>
            <option value="warning">Warning</option>
            <option value="critical">Critical</option>
        </select>

        <label for="server-filter" class="sr-only">Server</label>
        <select id="server-filter" wire:model.live="serverId" class="field h-9 w-auto min-w-40">
            <option value="">All servers</option>
            @foreach ($servers as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </select>
    </div>

    @if ($alerts->isEmpty())
        <div class="mt-6 border-y border-divider py-10 text-center">
            <p class="text-[13.5px] text-text-sub">
                @if ($status === 'open')
                    No open alerts.
                @elseif ($status === 'acknowledged')
                    No acknowledged alerts.
                @elseif ($status === 'resolved')
                    No resolved alerts.
                @else
                    No alerts recorded yet.
                @endif
            </p>
            @if ($severity !== 'all' || $serverId !== '')
                <button type="button" wire:click="clearFilters" class="secondary-button mt-4">Clear filters</button>
            @endif
        </div>
    @else
        {{-- Desktop master–detail: list left, detail pane right (420px / 492px). --}}
        <div
            class="mt-4 hidden items-start gap-4 lg:grid lg:grid-cols-[minmax(0,1fr)_420px] xl:grid-cols-[minmax(0,1fr)_492px]"
            data-alert-master-detail
        >
            <section class="min-w-0" data-alert-master aria-label="Alerts">
                <div class="border-y border-divider">
                    @foreach ($alerts as $alert)
                        @php($isSelected = $selectedAlert?->getKey() === $alert->getKey())
                        <button
                            type="button"
                            wire:key="alert-row-{{ $alert->id }}"
                            wire:click="selectAlert('{{ $alert->id }}')"
                            aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                            @class([
                                'block w-full border-b border-divider px-3 py-3 text-left transition-colors last:border-b-0 hover:bg-surface-3 focus-visible:bg-surface-2',
                                'bg-selected' => $isSelected,
                            ])
                        >
                            <span class="flex items-center justify-between gap-3">
                                <span @class([
                                    'inline-flex items-center gap-1.5 text-[11px] font-medium uppercase tracking-[0.06em]',
                                    'text-critical' => $alert->severity->value === 'critical',
                                    'text-warning' => $alert->severity->value === 'warning',
                                ])>
                                    <span aria-hidden="true" @class([
                                        'h-[6px] w-[6px] shrink-0 rounded-full',
                                        'bg-critical' => $alert->severity->value === 'critical',
                                        'bg-warning' => $alert->severity->value === 'warning',
                                    ])></span>
                                    {{ $alert->severity->value }}
                                </span>
                                <span class="font-mono text-[12px] text-text-muted">
                                    {{ $alert->last_seen_at?->diffForHumans(short: true) ?? '—' }}
                                </span>
                            </span>
                            <span class="mt-1 block truncate text-[13px] font-medium text-text">{{ $alert->title }}</span>
                            <span class="mt-0.5 flex flex-wrap items-center gap-x-2 text-[12px] text-text-muted">
                                <span class="font-mono">{{ $alert->server?->hostname ?? 'Deleted server' }}</span>
                                <span aria-hidden="true">·</span>
                                <span>{{ $alert->server?->server_type ?: 'Unassigned' }}</span>
                            </span>
                            <span class="mt-1 block text-[12px] text-text-sub">{{ ucfirst($alert->status->value) }}</span>
                        </button>
                    @endforeach
                </div>

                <div class="mt-3 flex flex-wrap items-center justify-between gap-3 text-[12px] text-text-muted">
                    <p>Showing {{ $alerts->firstItem() }}–{{ $alerts->lastItem() }} of {{ $alerts->total() }}</p>
                    <div>{{ $alerts->links() }}</div>
                </div>
            </section>

            <aside
                class="min-w-0 lg:sticky lg:top-4"
                data-alert-detail
                data-alert-selected="{{ $selectedAlert?->getKey() }}"
                aria-label="Alert detail"
            >
                @if ($selectedAlert)
                    <div class="rounded-panel border border-border bg-surface p-4 lg:max-h-[calc(100dvh-2rem)] lg:overflow-y-auto">
                        <livewire:alerts.show
                            :alert="$selectedAlert"
                            :embedded="true"
                            :key="'alert-detail-'.$selectedAlert->getKey()"
                        />
                    </div>
                @endif
            </aside>
        </div>

        {{-- Below 1024px: list table/cards; opening a row uses the full detail route. --}}
        <div class="lg:hidden" data-alert-mobile-list>
            <x-ui.table-surface class="mt-4">
                <div class="overflow-x-auto">
                <table class="data-table table-responsive">
                    <caption class="sr-only">Alerts</caption>
                    <thead>
                        <tr class="table-heading">
                            <th scope="col" class="w-[112px] font-medium">Severity</th>
                            <th scope="col" class="font-medium">Alert</th>
                            <th scope="col" class="w-[136px] font-medium">Status</th>
                            <th scope="col" class="w-[104px] text-right font-medium">Age</th>
                        </tr>
                    </thead>
                    <tbody data-mobile-list class="mobile-record-list">
                        @foreach ($alerts as $alert)
                            <tr class="mobile-record align-top text-[13px]" wire:key="alert-{{ $alert->id }}">
                                <td data-label="Severity">
                                    <span @class([
                                        'inline-flex items-center gap-1.5 font-medium whitespace-nowrap',
                                        'text-critical' => $alert->severity->value === 'critical',
                                        'text-warning' => $alert->severity->value === 'warning',
                                    ])>
                                        <span aria-hidden="true" @class([
                                            'h-[6px] w-[6px] shrink-0 rounded-full',
                                            'bg-critical' => $alert->severity->value === 'critical',
                                            'bg-warning' => $alert->severity->value === 'warning',
                                        ])></span>
                                        {{ ucfirst($alert->severity->value) }}
                                    </span>
                                </td>
                                <td data-label="Alert">
                                    <a href="{{ route('alerts.show', $alert) }}" class="block text-[13px] font-medium text-text hover:underline">
                                        {{ $alert->title }}
                                    </a>
                                    <p class="mt-0.5 flex flex-wrap items-center gap-x-2 text-[12px] text-text-muted">
                                        <span class="font-mono">{{ $alert->server?->hostname ?? 'Deleted server' }}</span>
                                        <span aria-hidden="true">·</span>
                                        <span>{{ $alert->server?->server_type ?: 'Unassigned' }}</span>
                                    </p>
                                </td>
                                <td class="text-text-sub" data-label="Status">{{ ucfirst($alert->status->value) }}</td>
                                <td class="text-right font-mono text-[12px] text-text-muted" data-label="Age">
                                    {{ $alert->last_seen_at?->diffForHumans(short: true) ?? '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            </x-ui.table-surface>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-[12px] text-text-muted">
                <p>Showing {{ $alerts->firstItem() }}–{{ $alerts->lastItem() }} of {{ $alerts->total() }}</p>
                {{ $alerts->links() }}
            </div>
        </div>
    @endif
    </x-ui.page>
</div>
