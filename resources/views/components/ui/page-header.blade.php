@props([
    'title' => null,
    'summary' => null,
])

<header {{ $attributes->class(['page-header']) }}>
    <div class="min-w-0">
        @isset($before)
            {{ $before }}
        @endisset

        @isset($heading)
            {{ $heading }}
        @else
            <h1 class="page-header__title">{{ $title }}</h1>
        @endisset

        @if (filled($summary))
            <p class="page-header__summary">{{ $summary }}</p>
        @elseif (isset($lead))
            {{ $lead }}
        @endisset

        @isset($after)
            {{ $after }}
        @endisset
    </div>

    @if (isset($actions))
        <div class="page-header__actions">
            {{ $actions }}
        </div>
    @endif
</header>
