@if ($modules === null)
    <div class="mt-4 border-y border-divider py-8 text-center text-[13px] text-text-muted">
        No module details are stored for the latest sample.
    </div>
@else
    @php
        $smart = $modules['smart'] ?? [];
        $quota = $modules['quota'] ?? [];
        $imunify = $modules['imunify'] ?? [];
        $hasSmart = ($smart['disks'] ?? []) !== [] || in_array($smart['status'] ?? 'unknown', ['ok', 'warning', 'failed', 'unavailable', 'unknown'], true);
        $hasQuota = ($quota['accounts'] ?? 'Not reported') !== 'Not reported' || ($quota['top'] ?? []) !== [];
        $hasImunify = ($imunify['scanning'] ?? 'Not reported') !== 'Not reported' || ($imunify['files'] ?? 'Not reported') !== 'Not reported';
        $quotaOver = $quota['over'] ?? 'Not reported';
        $quotaOverWarning = is_numeric($quotaOver) && (float) $quotaOver > 0;
    @endphp

    @if (! $hasSmart && ! $hasQuota && ! $hasImunify)
        <div class="mt-4 border-y border-divider py-8 text-center text-[13px] text-text-muted">
            No module data was reported for this sample.
        </div>
    @else
        <div class="mt-4 space-y-8">
            <section aria-labelledby="modules-smart">
                <div class="flex flex-wrap items-baseline justify-between gap-3">
                    <h3 id="modules-smart" class="text-[13px] font-semibold text-text">SMART</h3>
                    @php
                        $smartState = match ($smart['status'] ?? 'unknown') {
                            'ok' => 'online',
                            'failed' => 'critical',
                            'warning' => 'warning',
                            'unavailable' => 'unknown',
                            default => 'unknown',
                        };
                    @endphp
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="text-[11px] text-text-muted">Cache age {{ $smart['cache_age'] ?? 'Not reported' }}</span>
                        <x-status :state="$smartState" :label="$smart['status_label'] ?? 'Unknown'" />
                    </div>
                </div>

                @if (($smart['detail'] ?? '—') !== '—')
                    <p class="mt-1 text-[12px] text-text-muted">{{ $smart['detail'] }}</p>
                @endif

                @if (($smart['disks'] ?? []) === [])
                    <p class="mt-3 border-y border-divider py-4 text-[12px] text-text-muted">No disk health data reported.</p>
                @else
                    <x-ui.table-surface class="mt-2">
                    <div class="overflow-x-auto">
                        <table class="data-table table-responsive w-full min-w-[720px] table-fixed border-collapse text-left">
                            <caption class="sr-only">SMART health, model, serial, lifetime hours, and bytes written per disk</caption>
                            <thead>
                                <tr class="table-heading">
                                    <th scope="col" class="w-[24%] font-medium">Disk</th>
                                    <th scope="col" class="w-[17%] font-medium">Health</th>
                                    <th scope="col" class="w-[15%] text-right font-medium">Reallocated</th>
                                    <th scope="col" class="w-[12%] text-right font-medium">Pending</th>
                                    <th scope="col" class="w-[15%] text-right font-medium">Power-on</th>
                                    <th scope="col" class="w-[17%] text-right font-medium">Written</th>
                                </tr>
                            </thead>
                            <tbody data-mobile-list class="mobile-record-list">
                                @foreach ($smart['disks'] as $disk)
                                    @php
                                        $healthTone = match ($disk['health']) {
                                            'healthy' => 'text-ok',
                                            'warning' => 'text-warning',
                                            'failed' => 'text-critical',
                                            default => 'text-text-muted',
                                        };
                                    @endphp
                                    <tr class="mobile-record">
                                        <td class="text-text" data-label="Disk">
                                            <div class="font-mono text-[13px]">{{ $disk['device'] }}</div>
                                            @if (($disk['model'] ?? '—') !== '—')
                                                <div class="mt-0.5 text-[11px] leading-snug text-text-muted">{{ $disk['model'] }}</div>
                                            @endif
                                            @if (($disk['serial'] ?? '—') !== '—')
                                                <div class="mt-0.5 break-all font-mono text-[11px] text-text-muted">SN {{ $disk['serial'] }}</div>
                                            @endif
                                        </td>
                                        <td class="text-[13px] {{ $healthTone }}" data-label="Health">
                                            <div>{{ $disk['health_label'] }}</div>
                                            @if (($disk['health_pct'] ?? '—') !== '—')
                                                <div class="mt-0.5 text-[11px] tabular-nums text-text-muted">{{ $disk['health_pct'] }}</div>
                                            @endif
                                        </td>
                                        <td class="text-right text-[13px] tabular-nums text-text-sub" data-label="Reallocated">{{ $disk['realloc'] }}</td>
                                        <td class="text-right text-[13px] tabular-nums text-text-sub" data-label="Pending">{{ $disk['pending'] }}</td>
                                        <td class="text-right text-[13px] tabular-nums text-text-sub" data-label="Power-on" @if ($disk['power_on_hours_title']) title="{{ $disk['power_on_hours_title'] }}" @endif>{{ $disk['power_on_hours'] }}</td>
                                        <td class="text-right text-[13px] tabular-nums text-text-sub" data-label="Written">{{ $disk['written_gb'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    </x-ui.table-surface>
                @endif
            </section>

            <div class="grid gap-8 md:grid-cols-2">
                <section aria-labelledby="modules-quota">
                    <h3 id="modules-quota" class="text-[13px] font-semibold text-text">Disk quota</h3>
                    <dl class="mt-2 grid grid-cols-1 border-t border-divider sm:grid-cols-3">
                        <div class="flex items-baseline justify-between gap-4 border-b border-divider py-2 sm:block sm:pr-4">
                            <dt class="text-[12px] font-medium text-text-muted">Accounts</dt>
                            <dd class="text-[13px] tabular-nums text-text">{{ $quota['accounts'] ?? 'Not reported' }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4 border-b border-divider py-2 sm:block sm:px-4">
                            <dt class="text-[12px] font-medium text-text-muted">Over quota</dt>
                            <dd class="text-[13px] tabular-nums {{ $quotaOverWarning ? 'text-warning' : 'text-text' }}">{{ $quotaOver }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4 border-b border-divider py-2 sm:block sm:pl-4">
                            <dt class="text-[12px] font-medium text-text-muted">Cache age</dt>
                            <dd class="text-[13px] tabular-nums text-text">{{ $quota['cache_age'] ?? 'Not reported' }}</dd>
                        </div>
                    </dl>

                    @if (($quota['top'] ?? []) === [])
                        <p class="mt-3 border-b border-divider pb-3 text-[12px] text-text-muted">No quota usage reported.</p>
                    @else
                        <x-ui.table-surface class="mt-2">
                        <div class="overflow-x-auto">
                            <table class="data-table table-responsive w-full min-w-[280px] border-collapse text-left">
                                <caption class="sr-only">Largest disk quota usage by account</caption>
                                <thead>
                                    <tr class="table-heading">
                                        <th scope="col" class="font-medium">Account</th>
                                        <th scope="col" class="w-[160px] text-right font-medium">Used</th>
                                    </tr>
                                </thead>
                                <tbody data-mobile-list class="mobile-record-list">
                                    @foreach ($quota['top'] as $entry)
                                        <tr class="mobile-record">
                                            <td class="font-mono text-[13px] text-text" data-label="Account">{{ $entry['user'] }}</td>
                                            <td class="text-right text-[13px] tabular-nums text-text-sub" data-label="Used">{{ $entry['used_gb'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        </x-ui.table-surface>
                    @endif
                </section>

                <section aria-labelledby="modules-imunify">
                    <h3 id="modules-imunify" class="text-[13px] font-semibold text-text">Imunify</h3>
                    <dl class="mt-2 border-t border-divider">
                        <div class="flex items-baseline justify-between gap-6 border-b border-divider py-2">
                            <dt class="text-[13px] text-text-sub">Scanning</dt>
                            <dd class="text-[13px] text-text">{{ $imunify['scanning'] ?? 'Not reported' }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-6 border-b border-divider py-2">
                            <dt class="text-[13px] text-text-sub">Scan age</dt>
                            <dd class="text-[13px] tabular-nums text-text">{{ $imunify['age'] ?? 'Not reported' }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-6 border-b border-divider py-2">
                            <dt class="text-[13px] text-text-sub">Files scanned</dt>
                            <dd class="text-[13px] tabular-nums text-text">{{ $imunify['files'] ?? 'Not reported' }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-6 border-b border-divider py-2">
                            <dt class="text-[13px] text-text-sub">Target</dt>
                            <dd class="max-w-[60%] truncate text-right font-mono text-[13px] text-text" title="{{ $imunify['target'] ?? '' }}">{{ $imunify['target'] ?? 'Not reported' }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-6 border-b border-divider py-2">
                            <dt class="text-[13px] text-text-sub">Cache age</dt>
                            <dd class="text-[13px] tabular-nums text-text">{{ $imunify['cache_age'] ?? 'Not reported' }}</dd>
                        </div>
                    </dl>
                </section>
            </div>

            @if ($modules['module_truncated'] ?? false)
                <p class="text-[11px] text-text-muted">Some reported module rows are not shown because the list was truncated.</p>
            @endif
        </div>
    @endif
@endif
