@props(['chart', 'sample', 'interval', 'height' => 260])

@php
    $hasSample = $sample !== null;
    $chartHeight = max(180, (int) $height);
    $thresholds = $chart['thresholds'] ?? [];
@endphp

<figure data-chart-key="{{ $chart['key'] }}" class="min-w-0">
    <figcaption>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="text-[15px] font-semibold text-text" data-chart-title>{{ $chart['title'] }}</h3>
                <p class="mt-1 text-[12px] text-text-muted">{{ $chart['subtitle'] }}</p>
            </div>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-[12px]" data-chart-legend>
            @foreach ($chart['series'] as $index => $line)
                <span class="flex items-center gap-1.5 text-text-sub">
                    <span class="h-0.5 w-3" style="background: var({{ $line['color'] }})"></span>
                    {{ $line['label'] }}
                    <span class="font-mono text-text" data-series-latest="{{ $index }}">—</span>
                </span>
            @endforeach
        </div>

        @if ($thresholds !== [])
            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-[12px] text-text-muted" data-chart-threshold-legend>
                @foreach ($thresholds as $threshold)
                    <span class="flex items-center gap-1.5" data-chart-threshold="{{ $threshold['tone'] }}">
                        <span class="w-3 border-t border-dashed" style="border-color: var(--{{ $threshold['tone'] }})"></span>
                        {{ $threshold['label'] }} {{ $threshold['value'] }}{{ $chart['unit'] === 'percent' ? '%' : '' }}
                    </span>
                @endforeach
            </div>
        @endif

    </figcaption>

    <div
        class="relative mt-3"
        style="height: {{ $chartHeight }}px"
        data-series-chart
        data-chart-unit="{{ $chart['unit'] }}"
        data-series="{{ json_encode($chart['series'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) }}"
        data-chart-thresholds="{{ json_encode($thresholds, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) }}"
        data-interval="{{ max(1, (int) $interval) }}"
        data-chart-has-sample="{{ $hasSample ? 'true' : 'false' }}"
        aria-busy="false"
    >
        <canvas role="img" aria-label="{{ $chart['title'] }} chart. {{ $chart['summary'] }}"></canvas>

        <div data-chart-skeleton class="chart-skeleton" aria-hidden="true" hidden>
            <span class="chart-skeleton__bar" style="width: 88%"></span>
            <span class="chart-skeleton__bar" style="width: 64%"></span>
            <span class="chart-skeleton__bar" style="width: 76%"></span>
            <span class="chart-skeleton__bar" style="width: 52%"></span>
        </div>

        <div data-chart-status class="pointer-events-none absolute left-3 top-2 z-10 text-[12px] text-text-muted" role="status" aria-live="polite" hidden></div>

        <div data-chart-error class="absolute inset-x-3 bottom-3 z-20 flex items-center justify-between gap-3 border border-border bg-canvas px-3 py-2 text-[12px] text-critical" role="alert" hidden>
            <span data-chart-error-message>Chart data could not be loaded.</span>
            <button type="button" data-chart-retry class="pointer-events-auto underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-focus">Try again</button>
        </div>

        @if (! $hasSample)
            <div class="absolute inset-0 z-10 flex items-center justify-center border-y border-divider bg-canvas">
                <div class="max-w-[36ch] text-center">
                    <p class="text-[13.5px] font-medium text-text">No samples yet</p>
                    <p class="mt-1 text-[12px] text-text-muted">The chart appears after this server sends its first sample.</p>
                </div>
            </div>
        @endif

        <noscript>
            <p class="py-8 text-[13px] text-text-sub">
                Charts require JavaScript. The latest values are shown in the summary strip above.
            </p>
        </noscript>
    </div>

    <p class="border-t border-divider pt-3 text-[12px] text-text-muted" data-chart-summary>{{ $chart['summary'] }}</p>

    <details class="mt-3 border-t border-divider pt-3" data-chart-table>
        <summary class="cursor-pointer select-none text-[12px] font-medium text-text-sub hover:text-text">Data table</summary>
        <div class="mt-3 overflow-x-auto">
            <table class="data-table w-full border-collapse text-left">
                <caption class="sr-only" data-chart-caption>Chart data</caption>
                <thead>
                    <tr class="table-heading">
                        <th scope="col" class="font-medium">Time</th>
                        @foreach ($chart['series'] as $line)
                            <th scope="col" class="font-medium">{{ $line['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody data-chart-table-body>
                    <tr>
                        <td colspan="{{ count($chart['series']) + 1 }}" class="text-[12px] text-text-muted">
                            Chart data appears after samples load.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </details>
</figure>
