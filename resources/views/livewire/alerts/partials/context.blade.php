<section aria-labelledby="context-heading">
    <h2 id="context-heading" class="text-[11px] font-medium uppercase tracking-[0.09em] text-text-muted">Context</h2>

    @if ($contextRows === [])
        <p class="mt-3 border-y border-divider py-4 text-[13px] text-text-muted">No context was recorded for this alert.</p>
    @else
        <dl class="mt-2 border-t border-divider">
            @foreach ($contextRows as $row)
                <div class="grid gap-1 border-b border-divider py-2.5 sm:grid-cols-[180px_minmax(0,1fr)] sm:items-baseline">
                    <dt class="font-mono text-[12px] text-text-muted">{{ $row['key'] }}</dt>
                    <dd class="break-words text-[13px] text-text">{{ $row['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif
</section>
