@props([
    'target',
    'label' => 'Copy',
])

<button type="button" {{ $attributes->class(['copy-button', 'secondary-button']) }} data-copy-target="{{ $target }}">
    <x-heroicon-o-clipboard class="size-3.5" aria-hidden="true" />
    <span data-copy-label>{{ $label }}</span>
</button>
