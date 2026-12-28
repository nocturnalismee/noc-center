@props(['label'])

<nav {{ $attributes->class(['tabs']) }} aria-label="{{ $label }}" data-tabs>
    <div class="tabs__track" data-tabs-track>
        {{ $slot }}
        <span class="tabs__indicator" data-tab-indicator aria-hidden="true"></span>
    </div>
</nav>
