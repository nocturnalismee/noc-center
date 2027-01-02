<section aria-labelledby="delivery-heading">
    <h2 id="delivery-heading" class="text-[11px] font-medium uppercase tracking-[0.09em] text-text-muted">Delivery</h2>

    <x-ui.table-surface class="mt-2">
        <div class="overflow-x-auto">
        <table class="data-table table-responsive">
            <caption class="sr-only">Alert delivery</caption>
            <thead>
                <tr class="table-heading">
                    <th scope="col" class="w-[144px] font-medium">Channel</th>
                    <th scope="col" class="font-medium">Opened</th>
                    <th scope="col" class="font-medium">Recovery</th>
                </tr>
            </thead>
            <tbody data-mobile-list class="mobile-record-list">
                @foreach ($deliveryRows as $row)
                    <tr class="mobile-record align-top text-[13px]" wire:key="delivery-{{ $row['channel'] }}">
                        <td class="font-medium text-text" data-label="Channel">{{ $row['channel'] }}</td>
                        @foreach (['opened', 'recovery'] as $event)
                            <td data-label="{{ ucfirst($event) }}">
                                @php($cell = $row[$event])
                                <span @class([
                                    'font-medium',
                                    'text-ok' => in_array($cell['status'], ['Delivered', 'Sent'], true),
                                    'text-critical' => $cell['status'] === 'Failed',
                                    'text-warning' => $cell['status'] === 'Pending',
                                    'text-text-muted' => ! in_array($cell['status'], ['Delivered', 'Sent', 'Failed', 'Pending'], true),
                                ])>{{ $cell['status'] }}</span>

                                @if ($cell['meta'])
                                    <p class="mt-0.5 text-[11px] text-text-muted">{{ $cell['meta'] }}</p>
                                @endif

                                @if ($cell['error'])
                                    <p class="mt-0.5 break-words text-[11px] text-text-muted">{{ $cell['error'] }}</p>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </x-ui.table-surface>

    <p class="mt-3 text-[11px] text-text-muted">
        In-app delivery is the alert row itself. Email and Telegram fail independently and retry.
    </p>
</section>
