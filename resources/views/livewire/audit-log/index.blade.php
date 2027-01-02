@section('title', 'Audit log · NOC Center')
@section('breadcrumb')
    <a href="{{ route('dashboard') }}" class="hover:text-text">Fleet</a>
    <span class="px-2 text-border-strong">/</span>
    <span class="text-text">Audit log</span>
@endsection

<x-ui.page>
    <x-ui.page-header
        title="Audit log"
        summary="Read-only full ledger of sign-ins, server and token changes, alert actions, and settings updates. Date filters use Asia/Jakarta calendar days."
    >
        <x-slot:actions>
            <a href="{{ route('activity.index') }}" class="secondary-button">Recent activity</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mt-6 flex flex-wrap items-end gap-3 border-y border-divider py-3">
        <div>
            <label for="activity-action" class="field-label">Action</label>
            <select id="activity-action" wire:model.live="action" class="field h-9 w-auto min-w-44">
                <option value="">All actions</option>
                @foreach ($actions as $option)
                    <option value="{{ $option }}">{{ $option }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="activity-actor" class="field-label">Actor</label>
            <select id="activity-actor" wire:model.live="actorId" class="field h-9 w-auto min-w-40">
                <option value="">All actors</option>
                @foreach ($actors as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="activity-from" class="field-label">From</label>
            <input id="activity-from" type="date" wire:model.live="from" class="field h-9 w-auto font-mono">
        </div>

        <div>
            <label for="activity-to" class="field-label">To</label>
            <input id="activity-to" type="date" wire:model.live="to" class="field h-9 w-auto font-mono">
        </div>

        <button type="button" wire:click="clearFilters" class="secondary-button h-9">Clear filters</button>

        <p class="ml-auto font-mono text-[12px] text-text-muted">{{ $events->total() }} {{ Str::plural('event', $events->total()) }}</p>
    </div>

    @if ($events->isEmpty())
        <x-empty-state class="mt-4">
            No audit events match the selected filters.
        </x-empty-state>
    @else
        @include('livewire.audit.event-table', ['caption' => 'Audit log events'])

        <div class="mt-4">
            {{ $events->links() }}
        </div>
    @endif
</x-ui.page>
