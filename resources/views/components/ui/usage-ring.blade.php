@props([
    'label',
    'value' => null,
    'showLabel' => false,
])

@php
    $hasValue = $value !== null;
    $clamped = $hasValue ? max(0, min(100, (float) $value)) : 0;
    $rounded = $hasValue ? round((float) $value) : null;
    $tone = ! $hasValue ? null : ($rounded >= 80 ? 'critical' : ($rounded >= 50 ? 'warning' : 'ok'));
    $toneClass = 'usage-ring--'.($tone ?? 'ok');
    $offset = 100 - round($clamped, 1);
    $percent = \App\Support\MetricFormatter::percent($hasValue ? (float) $value : null);
    $stateLabel = match ($tone) {
        'warning' => 'Warning threshold',
        'critical' => 'Critical threshold',
        default => null,
    };
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-2']) }}>
    @if ($showLabel)
        <span class="text-[11px] font-medium uppercase tracking-[0.06em] text-text-muted">{{ $label }}</span>
    @endif

    @if ($hasValue)
        <span class="usage-ring {{ $toneClass }} h-10 w-10" data-usage-ring="{{ $tone }}">
            <svg class="usage-ring__svg" viewBox="0 0 40 40" aria-hidden="true" focusable="false">
                <circle class="usage-ring__track" cx="20" cy="20" r="16" />
                <circle
                    class="usage-ring__value"
                    cx="20"
                    cy="20"
                    r="16"
                    pathLength="100"
                    stroke-dasharray="100"
                    stroke-dashoffset="{{ $offset }}"
                />
            </svg>
            <span class="usage-ring__label">{{ $percent }}</span>
            @if ($stateLabel)
                <span class="sr-only">, {{ $stateLabel }}</span>
            @endif
        </span>
    @else
        <span class="inline-flex h-10 w-10 items-center justify-center font-mono text-[13px] text-text-muted" data-usage-empty>{{ $percent }}</span>
    @endif
</span>
