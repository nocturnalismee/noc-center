@section('title', 'Activity · NOC Center')
@section('breadcrumb')
    <a href="{{ route('dashboard') }}" class="hover:text-text">Fleet</a>
    <span class="px-2 text-border-strong">/</span>
    <span class="text-text">Activity</span>
@endsection

<x-ui.page>
    <x-ui.page-header
        title="Activity"
        summary="Recent operations across the fleet. Read-only; open Audit log for filters and the full history."
    >
        <x-slot:actions>
            <a href="{{ route('audit-log.index') }}" class="secondary-button">Open audit log</a>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($events->isEmpty())
        <x-empty-state class="mt-4">
            No activity yet.
        </x-empty-state>
    @else
        @include('livewire.audit.event-table', ['caption' => 'Recent activity'])
    @endif
</x-ui.page>
