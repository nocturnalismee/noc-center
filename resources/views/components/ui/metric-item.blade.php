@props([
    'label',
    'value',
    'meta' => null,
    'dot' => null,
    'live' => false,
])

<div {{ $attributes->class(['summary-strip__item']) }}>
    <dt class="summary-strip__label">{{ $label }}</dt>
    <dd class="summary-strip__value" @if ($live) data-live-value @endif>{{ $value }}</dd>
    @if (filled($meta))
        <dd class="summary-strip__meta">
            @if ($dot)
                <span class="summary-dot summary-dot--{{ $dot }}" aria-hidden="true"></span>
            @endif
            {{ $meta }}
        </dd>
    @endif
</div>
