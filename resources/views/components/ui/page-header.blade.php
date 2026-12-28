@props([
    'title',
    'summary' => null,
])

<header {{ $attributes->class(['page-header']) }}>
    <div class="min-w-0">
        <h1 class="page-header__title">{{ $title }}</h1>
        @if (filled($summary))
            <p class="page-header__summary">{{ $summary }}</p>
        @endif
    </div>

    @if (isset($actions))
        <div class="page-header__actions">
            {{ $actions }}
        </div>
    @endif
</header>
