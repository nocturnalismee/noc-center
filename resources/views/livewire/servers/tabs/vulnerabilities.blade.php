@php
    $latest = $vulnerability['latest'] ?? null;
    $completed = $vulnerability['completed'] ?? null;
    $groups = $vulnerability['finding_groups'] ?? [];
    $clean = $vulnerability['clean'] ?? false;
    $showPreviousNote = $latest !== null && $completed !== null && $latest->getKey() !== $completed->getKey();
@endphp

<section class="mt-6" aria-labelledby="vulnerabilities-heading">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 id="vulnerabilities-heading" class="text-[15px] font-semibold text-text">Server vulnerabilities</h2>
            <p class="mt-1 text-[12px] text-text-muted">
                Installed OS packages checked against OSV advisories, CISA KEV, EPSS, and CloudLinux OVAL.
            </p>
        </div>

        @if ($latest)
            <div class="flex flex-wrap items-center gap-3 text-[12px]">
                <span class="text-text-muted">Coverage</span>
                <span class="font-medium {{ \App\Support\VulnerabilityPresenter::coverageTone($latest->coverage) }}">
                    {{ \App\Support\VulnerabilityPresenter::coverageLabel($latest->coverage) }}
                </span>
                <span class="text-text-muted">Scan</span>
                <span class="font-medium {{ \App\Support\VulnerabilityPresenter::scanStatusTone($latest->scan_status) }}">
                    {{ \App\Support\VulnerabilityPresenter::scanStatusLabel($latest->scan_status) }}
                </span>
            </div>
        @endif
    </div>

    @if ($latest)
        <p class="mt-2 text-[12px] text-text-muted">
            Last scan {{ \App\Support\VulnerabilityPresenter::lastScan($latest->scanned_at ?? $completed?->scanned_at) }}
            @if ($latest->os_pretty_name)
                <span class="px-1.5 text-border-strong">·</span>
                {{ $latest->os_pretty_name }}
            @endif
            @if ($latest->ecosystem)
                <span class="px-1.5 text-border-strong">·</span>
                {{ $latest->ecosystem }}
            @endif
        </p>
    @endif

    @if ($latest === null)
        <x-ui.notice tone="neutral" class="mt-4">
            <p class="font-medium">Awaiting inventory</p>
            <p class="mt-1 text-[12px] text-text-sub">
                No package inventory has been received for this server yet. Findings appear after the agent sends an inventory and the panel scans it.
            </p>
        </x-ui.notice>
    @else
        @if ($latest->scan_status === 'failed')
            <x-ui.notice tone="critical" class="mt-4">
                <p class="font-medium">Scan failed</p>
                <p class="mt-1 text-[12px]">{{ $latest->scan_error ?: 'The scan did not complete.' }}</p>
                @if ($showPreviousNote)
                    <p class="mt-1 text-[12px] text-text-sub">Findings from the last completed scan are kept until a scan succeeds.</p>
                @endif
            </x-ui.notice>
        @elseif (in_array($latest->scan_status, ['pending', 'running'], true))
            <x-ui.notice tone="warning" class="mt-4">
                <p class="font-medium">{{ $latest->scan_status === 'running' ? 'Scan running' : 'Scan pending' }}</p>
                <p class="mt-1 text-[12px]">
                    The latest inventory has not finished scanning.
                    @if ($showPreviousNote)
                        Findings from the last completed scan are shown below.
                    @endif
                </p>
            </x-ui.notice>
        @endif

        @if ($latest->coverage === 'limited')
            <x-ui.notice tone="warning" class="mt-4">
                <p class="font-medium">Limited coverage</p>
                <p class="mt-1 text-[12px]">
                    {{ $latest->coverage_reason ?: 'Some checks could not be evaluated for this operating system, so this result cannot be treated as complete.' }}
                </p>
            </x-ui.notice>
        @elseif ($latest->coverage === 'unsupported')
            <x-ui.notice tone="critical" class="mt-4">
                <p class="font-medium">Coverage unsupported</p>
                <p class="mt-1 text-[12px]">
                    {{ $latest->coverage_reason ?: 'This operating system is not covered by the configured vulnerability sources.' }}
                </p>
            </x-ui.notice>
        @endif

        @if ($clean)
            <x-ui.notice tone="neutral" class="mt-4">
                <p class="font-medium">No known vulnerabilities</p>
                <p class="mt-1 text-[12px] text-text-sub">
                    The latest inventory completed scanning with full coverage and no matching findings.
                </p>
            </x-ui.notice>
        @elseif ($groups !== [])
            <x-ui.table-surface class="mt-4">
                <div class="overflow-x-auto">
                    <table class="data-table table-responsive vulnerability-findings-table">
                        <caption class="sr-only">Server vulnerability advisories grouped by advisory and sorted by risk priority</caption>
                        <thead>
                            <tr class="table-heading">
                                <th scope="col" class="font-medium">Advisory</th>
                                <th scope="col" class="font-medium">Affected packages</th>
                                <th scope="col" class="font-medium">Risk</th>
                                <th scope="col" class="text-right font-medium">EPSS</th>
                                <th scope="col" class="font-medium">References</th>
                            </tr>
                        </thead>
                        <tbody data-mobile-list class="mobile-record-list">
                            @foreach ($groups as $group)
                                <tr class="mobile-record align-top text-[13px]">
                                    <td data-label="Advisory">
                                        <p class="font-mono text-[12px] text-text">{{ $group['advisory_id'] }}</p>
                                        <p class="mt-0.5 break-words text-[12px] text-text-sub">{{ $group['title'] }}</p>
                                        @if ($group['cve_ids'] !== [])
                                            <details class="vulnerability-cves mt-1">
                                                <summary class="text-[12px] font-medium text-focus hover:underline">
                                                    CVEs ({{ count($group['cve_ids']) }})
                                                </summary>
                                                <div class="vulnerability-cves__list flex flex-wrap gap-1.5">
                                                    @foreach ($group['cve_ids'] as $cve)
                                                        <span class="font-mono text-[11px] text-text-muted">{{ $cve }}</span>
                                                    @endforeach
                                                </div>
                                            </details>
                                        @endif
                                    </td>
                                    <td data-label="Affected packages">
                                        <div class="vulnerability-packages">
                                            @foreach ($group['packages'] as $package)
                                                <div class="vulnerability-package">
                                                    <span class="font-mono text-[12px] text-text">{{ $package['package'] }}</span>
                                                    <span class="font-mono text-[11px] text-text-muted">
                                                        {{ $package['installed'] }} → {{ $package['fixed'] }}
                                                    </span>
                                                </div>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td data-label="Risk">
                                        <div class="flex flex-wrap items-center gap-2">
                                            @if ($group['is_kev'])
                                                <span class="rounded border border-critical px-1.5 py-0.5 text-[11px] font-semibold uppercase tracking-[0.06em] text-critical">KEV</span>
                                            @endif
                                            <span class="font-medium {{ $group['severity_tone'] }}">{{ $group['severity'] }}</span>
                                            <span class="font-mono text-[11px] text-text-muted">CVSS {{ $group['cvss'] }}</span>
                                        </div>
                                    </td>
                                    <td data-label="EPSS" class="text-right font-mono text-[12px] text-text-sub">
                                        {{ $group['epss'] }}
                                    </td>
                                    <td data-label="References">
                                        @if ($group['references'] !== [])
                                            <details class="vulnerability-references">
                                                <summary class="text-[12px] font-medium text-focus hover:underline">
                                                    References ({{ count($group['references']) }})
                                                </summary>
                                                <div class="vulnerability-references__list space-y-1">
                                                    @foreach ($group['references'] as $reference)
                                                        <a
                                                            href="{{ $reference }}"
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            class="block break-all text-[12px] text-focus hover:underline"
                                                        >
                                                            Reference {{ $loop->iteration }}
                                                        </a>
                                                    @endforeach
                                                </div>
                                            </details>
                                        @else
                                            <span class="text-text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.table-surface>

            @if (($vulnerability['groups_paginator'] ?? null) && $vulnerability['groups_paginator']->total() > 0)
                <div class="mt-3 flex flex-wrap items-center justify-between gap-3 text-[12px] text-text-muted">
                    <p>Showing {{ $vulnerability['groups_paginator']->firstItem() }}–{{ $vulnerability['groups_paginator']->lastItem() }} of {{ $vulnerability['groups_paginator']->total() }}</p>
                    <div>{{ $vulnerability['groups_paginator']->withQueryString()->links() }}</div>
                </div>
            @endif
        @else
            <p class="mt-4 border-y border-divider py-6 text-center text-[13px] text-text-muted">
                No findings were matched, but a complete clean result requires a successful scan with full coverage.
            </p>
        @endif
    @endif
</section>
