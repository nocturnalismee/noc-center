<div {{ $attributes->class(['table-surface']) }} data-table-surface>
    @if (isset($toolbar))
        <div class="table-surface__toolbar" data-table-toolbar>
            {{ $toolbar }}
        </div>
    @endif

    <div class="table-surface__body">
        {{ $slot }}
    </div>
</div>
