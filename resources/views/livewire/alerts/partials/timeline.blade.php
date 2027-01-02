<section aria-labelledby="timeline-heading">
    <h2 id="timeline-heading" class="text-[11px] font-medium uppercase tracking-[0.09em] text-text-muted">Timeline</h2>

    <ol class="mt-2 border-t border-divider">
        @foreach ($timeline as $entry)
            <li class="grid gap-1 border-b border-divider py-2.5 sm:grid-cols-[170px_120px_minmax(0,1fr)] sm:items-baseline">
                <span class="font-mono text-[12px] text-text-muted">{{ $entry['at'] }}</span>
                <span class="text-[13px] font-medium text-text">{{ $entry['label'] }}</span>
                <span class="text-[12px] text-text-sub">{{ $entry['detail'] }}</span>
            </li>
        @endforeach
    </ol>
</section>
