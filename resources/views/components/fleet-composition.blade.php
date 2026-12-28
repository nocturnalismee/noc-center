@props(['counts' => []])

@php
    $total = (int) ($counts['total'] ?? 0);
    $segments = [
        ['key' => 'healthy', 'label' => 'Healthy', 'count' => (int) ($counts['healthy'] ?? 0), 'tone' => 'ok'],
        ['key' => 'warning', 'label' => 'Warning', 'count' => (int) ($counts['warning'] ?? 0), 'tone' => 'warning'],
        ['key' => 'critical', 'label' => 'Critical', 'count' => (int) ($counts['critical'] ?? 0), 'tone' => 'critical'],
        ['key' => 'unknown', 'label' => 'Unknown / no report', 'count' => (int) ($counts['unknown'] ?? 0), 'tone' => 'unknown'],
    ];
    $visible = array_values(array_filter($segments, fn (array $segment): bool => $segment['count'] > 0));
    $accessible = 'Fleet composition: '
        .($counts['healthy'] ?? 0).' healthy, '
        .($counts['warning'] ?? 0).' warning, '
        .($counts['critical'] ?? 0).' critical, '
        .($counts['unknown'] ?? 0).' unknown / no report, '
        .$total.' total. '
        .'Unknown / no report includes servers not currently reporting.';
@endphp

<section {{ $attributes->class(['fleet-composition']) }} data-fleet-composition aria-labelledby="fleet-composition-heading">
    <h2 id="fleet-composition-heading" class="text-[11px] font-medium uppercase tracking-[0.09em] text-text-muted">Fleet composition</h2>

    @if ($total > 0 && $visible !== [])
        <div class="fleet-composition__bar mt-2" aria-hidden="true">
            @foreach ($visible as $segment)
                <div
                    class="fleet-composition__segment fleet-composition__segment--{{ $segment['key'] }}"
                    style="width: {{ round($segment['count'] / $total * 100, 4) }}%"
                ></div>
            @endforeach
        </div>

        <ul class="mt-2 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-[12px]">
            @foreach ($visible as $segment)
                <li class="flex items-center gap-1.5">
                    <span class="summary-dot summary-dot--{{ $segment['tone'] }}" aria-hidden="true"></span>
                    <span class="text-text-muted">{{ $segment['label'] }}</span>
                    <span class="font-mono text-text">{{ $segment['count'] }}</span>
                </li>
            @endforeach
        </ul>
    @else
        <p class="mt-2 text-[12px] text-text-muted">No servers yet</p>
    @endif

    <p class="sr-only">{{ $accessible }}</p>
</section>
