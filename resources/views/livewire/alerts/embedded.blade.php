<div
    @if (config('noc.realtime.enabled'))
        wire:poll.60s.visible="pollRefresh"
        data-realtime="alert-detail"
        data-embedded-alert
        x-data="nocRealtimeRefresh({ listeners: [{ channel: 'alert.{{ $alert->getKey() }}', event: 'AlertChanged' }@if ($alert->server_id), { channel: 'server.{{ $alert->server_id }}', event: 'AlertChanged' }@endif], debounce: {{ (int) config('noc.realtime.debounce_ms', 750) }} })"
    @else
        wire:poll.30s.visible="pollRefresh"
        data-embedded-alert
    @endif
    data-alert-id="{{ $alert->getKey() }}"
>
    <x-status-toast :message="$statusMessage" :tone="$statusTone" />

    <div class="flex flex-col gap-6">
        <header class="border-b border-divider pb-4">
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

            <h2 class="mt-1 text-[24px] font-semibold leading-8 tracking-[-0.01em] text-text">{{ $alert->title }}</h2>

            <p class="mt-1 flex flex-wrap items-center gap-x-2 text-[12px] text-text-muted">
                @if ($alert->server)
                    <a href="{{ route('servers.show', $alert->server) }}" class="font-mono hover:text-text">{{ $alert->server->hostname }}</a>
                @else
                    <span class="font-mono">Deleted server</span>
                @endif
                <span aria-hidden="true">·</span>
                <span>{{ $alert->server?->name ?? 'Deleted server' }}</span>
                <span aria-hidden="true">·</span>
                <span>{{ $alert->rule_key->label() }}</span>
            </p>

            <p class="mt-1 text-[12px] text-text-muted">
                First seen {{ $this->formatDate($alert->first_seen_at) }} · Last seen {{ $this->formatDate($alert->last_seen_at) }}
            </p>
        </header>

        @include('livewire.alerts.partials.context')
        @include('livewire.alerts.partials.delivery')
        @include('livewire.alerts.partials.timeline')
        @include('livewire.alerts.partials.state')
        @include('livewire.alerts.partials.actions')
    </div>
</div>
