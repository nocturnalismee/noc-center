@props(['tone' => 'neutral'])

@php
    $border = match ($tone) {
        'warning' => 'border-warning',
        'critical' => 'border-critical',
        'success' => 'border-ok',
        default => 'border-border',
    };

    $role = in_array($tone, ['warning', 'critical'], true) ? 'alert' : 'status';
@endphp

<div {{ $attributes->class(['notice', 'notice--'.$tone, $border]) }} role="{{ $role }}">
    {{ $slot }}
</div>
