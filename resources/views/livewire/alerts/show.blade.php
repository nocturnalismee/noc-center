<div
    @if (config('noc.realtime.enabled'))
        wire:poll.60s.visible="pollRefresh"
        data-realtime="alert-detail"
        x-data="nocRealtimeRefresh({ listeners: [{ channel: 'alert.{{ $alert->getKey() }}', event: 'AlertChanged' }@if ($alert->server_id), { channel: 'server.{{ $alert->server_id }}', event: 'AlertChanged' }@endif], debounce: {{ (int) config('noc.realtime.debounce_ms', 750) }} })"
    @else
        wire:poll.30s.visible="pollRefresh"
    @endif
>
    @section('title')
        {{ $alert->title }} · NOC Center
    @endsection
    @section('breadcrumb')
        <a href="{{ route('dashboard') }}" class="hover:text-text">Fleet</a>
        <span class="px-2 text-border-strong">/</span>
        <a href="{{ route('alerts.index') }}" class="hover:text-text">Alerts</a>
        <span class="px-2 text-border-strong">/</span>
        <span class="text-text">{{ $alert->title }}</span>
    @endsection

    <x-ui.page>
        <x-ui.page-header :title="$alert->title">
            <x-slot:before>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[12px]">
                    <span @class([
                        'inline-flex items-center gap-1.5 font-medium uppercase tracking-[0.06em]',
                        'text-critical' => $alert->severity->value === 'critical',
                        'text-warning' => $alert->severity->value === 'warning',
                    ])>
                        <span aria-hidden="true" @class([
                            'h-[6px] w-[6px] rounded-full',
                            'bg-critical' => $alert->severity->value === 'critical',
                            'bg-warning' => $alert->severity->value === 'warning',
                        ])></span>
                        {{ $alert->severity->value }}
                    </span>
                    <span class="text-border-strong">·</span>
                    <span class="text-text-sub">{{ ucfirst($alert->status->value) }}</span>
                    <span class="text-border-strong">·</span>
                    <span class="text-text-muted">{{ $alert->first_seen_at?->diffForHumans(short: true) }} old</span>
                </div>
            </x-slot:before>

            <x-slot:lead>
                <p class="page-header__summary flex flex-wrap items-center gap-x-2">
                    @if ($alert->server)
                        <a href="{{ route('servers.show', $alert->server) }}" class="font-mono hover:text-text">{{ $alert->server->hostname }}</a>
                    @else
                        <span class="font-mono">Deleted server</span>
                    @endif
                    <span class="text-border-strong">·</span>
                    <span>{{ $alert->server?->name ?? 'Deleted server' }}</span>
                    <span class="text-border-strong">·</span>
                    <span>{{ $alert->rule_key->label() }}</span>
                </p>
            </x-slot:lead>

            <x-slot:after>
                <p class="mt-1 text-[12px] text-text-muted">
                    First seen {{ $this->formatDate($alert->first_seen_at) }} · Last seen {{ $this->formatDate($alert->last_seen_at) }}
                </p>
            </x-slot:after>

            <x-slot:actions>
                <a href="{{ route('alerts.index') }}" class="secondary-button">Back to alerts</a>
            </x-slot:actions>
        </x-ui.page-header>

        <x-status-toast :message="$statusMessage" :tone="$statusTone" />

        <div class="mt-6 grid gap-10 xl:grid-cols-[minmax(0,1fr)_420px]">
            <div class="min-w-0 flex flex-col gap-8">
                @include('livewire.alerts.partials.context')
                @include('livewire.alerts.partials.delivery')
                @include('livewire.alerts.partials.timeline')
            </div>

            <aside class="flex min-w-0 flex-col gap-6">
                @include('livewire.alerts.partials.state')
                @include('livewire.alerts.partials.actions')
            </aside>
        </div>
    </x-ui.page>
</div>
