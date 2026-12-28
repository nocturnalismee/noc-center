@props(['width' => 'wide'])

<div {{ $attributes->class(['page-shell', 'page-shell--'.$width]) }}>
    {{ $slot }}
</div>
