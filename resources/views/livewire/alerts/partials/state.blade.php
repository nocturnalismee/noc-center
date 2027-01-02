<section class="border-t border-border pt-5" aria-labelledby="state-heading">
    <h2 id="state-heading" class="text-[15px] font-semibold text-text">State</h2>
    <dl class="mt-3 border-t border-divider">
        @foreach ([
            ['Severity', ucfirst($alert->severity->value)],
            ['Status', ucfirst($alert->status->value)],
            ['Server', $alert->server?->name ?? 'Deleted server'],
            ['Rule', $alert->rule_key->label()],
            ['Notifications sent', (string) $alert->notification_count],
            ['Last notified', $alert->last_notified_at ? $this->formatDate($alert->last_notified_at) : 'Never'],
        ] as $row)
            <div class="flex items-baseline justify-between gap-4 border-b border-divider py-2.5">
                <dt class="text-[12px] text-text-muted">{{ $row[0] }}</dt>
                <dd class="text-right text-[12px] text-text">{{ $row[1] }}</dd>
            </div>
        @endforeach
    </dl>
</section>
