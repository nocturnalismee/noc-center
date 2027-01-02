@php($caption = $caption ?? 'Audit events')

<x-ui.table-surface class="mt-4">
    <div class="overflow-x-auto">
    <table class="data-table table-responsive">
        <caption class="sr-only">{{ $caption }}</caption>
        <thead>
            <tr class="table-heading">
                <th scope="col" class="w-[176px] font-medium">Time</th>
                <th scope="col" class="w-[192px] font-medium">Action</th>
                <th scope="col" class="w-[152px] font-medium">Actor</th>
                <th scope="col" class="font-medium">Target</th>
                <th scope="col" class="w-[128px] font-medium">IP</th>
                <th scope="col" class="w-[220px] font-medium">Metadata</th>
            </tr>
        </thead>
        <tbody data-mobile-list class="mobile-record-list">
            @foreach ($events as $event)
                <tr class="mobile-record align-top text-[13px]" wire:key="audit-{{ $event->id }}">
                    <td class="whitespace-nowrap font-mono text-[12px] text-text-muted" data-label="Time">
                        {{ $event->created_at ? $event->created_at->timezone('Asia/Jakarta')->format('Y-m-d H:i:s').' WIB' : '—' }}
                    </td>
                    <td class="font-mono text-[12px] text-text" data-label="Action">{{ $event->action }}</td>
                    <td class="text-text-sub" data-label="Actor">
                        {{ $event->user?->name ?? 'System' }}
                    </td>
                    <td class="font-mono text-[12px] text-text-muted" data-label="Target">
                        {{ $this->targetLabel($event, $targetNames) ?: '—' }}
                    </td>
                    <td class="font-mono text-[12px] text-text-muted" data-label="IP">{{ $event->ip ?? '—' }}</td>
                    <td class="break-words font-mono text-[12px] text-text-muted" data-label="Metadata">
                        {{ $this->metadataSummary($event) }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>
</x-ui.table-surface>
