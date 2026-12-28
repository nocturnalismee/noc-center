@extends('layouts.app')

@section('title')
    Stored snapshot · {{ $server->name }} · NOC Center
@endsection

@section('breadcrumb')
    <span>Fleet</span>
    <span class="text-divider" aria-hidden="true">/</span>
    <a href="{{ route('servers.show', $server) }}" class="hover:text-text">{{ $server->name }}</a>
    <span class="text-divider" aria-hidden="true">/</span>
    <span class="text-text">Stored snapshot</span>
@endsection

@section('content')
    <x-ui.page>
        <a href="{{ route('servers.show', $server) }}" class="mb-3 inline-flex items-center gap-1.5 text-[13px] text-text-muted hover:text-text">
            <x-heroicon-o-arrow-left class="h-3.5 w-3.5" aria-hidden="true" />
            Back to {{ $server->name }}
        </a>

        @php
            $snapshotSummary = $server->name
                .($server->hostname ? ' · '.$server->hostname : '')
                .($sample ? ' · collected '.$sample->collected_at->utc()->format('Y-m-d H:i:s').' UTC' : '');
        @endphp

        <x-ui.page-header title="Stored snapshot" :summary="$snapshotSummary">
            <x-slot:actions>
                <span class="rounded-control border border-border px-2 py-1 text-[11px] font-medium uppercase tracking-[0.09em] text-text-muted">Admin only</span>
            </x-slot:actions>
        </x-ui.page-header>

        <div class="mt-6 border-y border-divider py-8">
            @if ($snapshot === null)
                <div class="text-center">
                    <p class="text-[13px] text-text-sub">No stored snapshot is available for this server.</p>
                    <p class="mt-1 text-[12px] text-text-muted">The first snapshot appears after the agent reports a sample.</p>
                </div>
            @else
                <p class="mb-3 text-[12px] text-text-muted">
                    Latest sample only. MySQL statement values are masked before display.
                </p>
                <pre class="overflow-x-auto rounded-panel border border-border bg-surface p-4 font-mono text-[13px] leading-5 text-text">{{ $snapshot }}</pre>
            @endif
        </div>
    </x-ui.page>
@endsection
