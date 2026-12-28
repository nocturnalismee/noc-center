@props([
    'title',
    'description' => null,
])

<section {{ $attributes->class(['form-section']) }}>
    <header class="form-section__header">
        <h2 class="form-section__title">{{ $title }}</h2>
        @if (filled($description))
            <p class="form-section__description">{{ $description }}</p>
        @endif
    </header>

    <div class="form-section__body">
        {{ $slot }}
    </div>
</section>
