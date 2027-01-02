<div
    @if (config('noc.realtime.enabled'))
        wire:poll.60s.visible="pollRefresh"
    @else
        wire:poll.30s.visible="pollRefresh"
    @endif
>
    @section('title', 'Vulnerabilities · NOC Center')
    @section('breadcrumb')
        <a href="{{ route('dashboard') }}" class="hover:text-text">Fleet</a>
        <span class="px-2 text-border-strong">/</span>
        <span class="text-text">Vulnerabilities</span>
    @endsection

    <x-ui.page>
        <x-ui.page-header title="Vulnerabilities">
            <x-slot:lead>
                <p class="page-header__summary">
                    Known vulnerabilities in OS packages, prioritized by known exploitation, EPSS, and severity.
                </p>
            </x-slot:lead>
        </x-ui.page-header>

        <x-ui.summary-strip class="summary-strip--four mt-6">
            <x-ui.metric-item label="Servers" :value="number_format($summary['servers'])" meta="Monitored fleet" />
            <x-ui.metric-item label="Affected servers" :value="number_format($summary['affected'])" meta="With findings" />
            <x-ui.metric-item label="Known exploited" :value="number_format($summary['known_exploited'])" meta="CISA KEV matched" />
            <x-ui.metric-item
                label="Highest EPSS"
                :value="\App\Support\VulnerabilityPresenter::epss($summary['highest_epss'])"
                meta="Highest exploitation probability"
            />
        </x-ui.summary-strip>

        <section class="mt-8" aria-labelledby="vulnerability-feed-heading">
            <h2 id="vulnerability-feed-heading" class="text-[13px] font-medium text-text">Feed freshness</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                @foreach ($feeds as $feed)
                    <div class="rounded-panel border border-border bg-surface p-3" data-vulnerability-feed="{{ $feed['key'] }}">
                        <p class="text-[12px] font-medium text-text">{{ $feed['label'] }}</p>
                        @if ($feed['last_success_at'] !== null)
                            <p class="mt-1 text-[12px] text-text-muted">Updated {{ $feed['last_success_at']->diffForHumans() }}</p>
                        @else
                            <p class="mt-1 text-[12px] text-text-muted">Never synced</p>
                        @endif
                        @if ($feed['failed'])
                            <p class="mt-1 text-[12px] text-warning">Last sync failed</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        @if ($rows->isEmpty())
            <div class="mt-6 border-y border-divider py-10 text-center">
                <p class="text-[13.5px] text-text-sub">No servers yet.</p>
            </div>
        @else
            <x-ui.table-surface class="mt-6">
                <div class="overflow-x-auto">
                    <table class="data-table table-responsive">
                        <caption class="sr-only">Server vulnerability overview</caption>
                        <thead>
                            <tr class="table-heading">
                                <th scope="col" class="font-medium">Server</th>
                                <th scope="col" class="font-medium">OS</th>
                                <th scope="col" class="text-right font-medium">Findings</th>
                                <th scope="col" class="text-right font-medium">KEV</th>
                                <th scope="col" class="text-right font-medium">Highest EPSS</th>
                                <th scope="col" class="font-medium">Coverage</th>
                                <th scope="col" class="font-medium">Scan</th>
                                <th scope="col" class="text-right font-medium">Last scan</th>
                            </tr>
                        </thead>
                        <tbody data-mobile-list class="mobile-record-list">
                            @foreach ($rows as $row)
                                <tr
                                    class="mobile-record row-link align-top text-[13px]"
                                    wire:key="vulnerability-server-{{ $row['server']->getKey() }}"
                                    x-data
                                    data-href="{{ route('servers.show', ['server' => $row['server'], 'tab' => 'vulnerabilities']) }}"
                                    x-on:click="if (! $event.target.closest('a, button') && ! $event.metaKey && ! $event.ctrlKey && ! $event.shiftKey && ! $event.altKey) window.location = $el.dataset.href"
                                >
                                    <td data-label="Server">
                                        <a
                                            href="{{ route('servers.show', ['server' => $row['server'], 'tab' => 'vulnerabilities']) }}"
                                            class="row-link__target font-medium text-text hover:underline"
                                        >
                                            {{ $row['server']->name }}
                                        </a>
                                        <p class="mt-0.5 font-mono text-[11px] text-text-muted">{{ $row['server']->hostname }}</p>
                                    </td>
                                    <td data-label="OS" class="text-text-sub">{{ $row['os'] }}</td>
                                    <td data-label="Findings" class="text-right font-mono text-[12px]">
                                        @if ($row['clean'])
                                            <span class="text-ok">Clean</span>
                                        @elseif ($row['findings_count'] === null)
                                            <span class="text-text-muted">—</span>
                                        @else
                                            {{ number_format($row['findings_count']) }}
                                        @endif
                                    </td>
                                    <td data-label="KEV" class="text-right font-mono text-[12px] {{ $row['kev_count'] > 0 ? 'text-critical' : 'text-text-muted' }}">
                                        {{ number_format($row['kev_count']) }}
                                    </td>
                                    <td data-label="Highest EPSS" class="text-right font-mono text-[12px] text-text-sub">
                                        {{ \App\Support\VulnerabilityPresenter::epss($row['highest_epss']) }}
                                    </td>
                                    <td data-label="Coverage">
                                        <span class="text-[12px] font-medium {{ $row['coverage_tone'] }}">{{ $row['coverage_label'] }}</span>
                                        @if ($row['coverage_reason'])
                                            <p class="mt-0.5 max-w-[220px] text-[11px] text-text-muted">{{ \Illuminate\Support\Str::limit($row['coverage_reason'], 120) }}</p>
                                        @endif
                                    </td>
                                    <td data-label="Scan">
                                        <span class="text-[12px] font-medium {{ $row['scan_status_tone'] }}">{{ $row['scan_status_label'] }}</span>
                                        @if ($row['scan_error'])
                                            <p class="mt-0.5 max-w-[220px] text-[11px] text-critical">{{ \Illuminate\Support\Str::limit($row['scan_error'], 120) }}</p>
                                        @endif
                                    </td>
                                    <td data-label="Last scan" class="text-right font-mono text-[12px] text-text-muted">{{ $row['last_scan'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.table-surface>
        @endif
    </x-ui.page>
</div>
