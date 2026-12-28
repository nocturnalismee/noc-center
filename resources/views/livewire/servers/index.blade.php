<x-ui.page>
    <x-ui.page-header
        title="Servers"
        :summary="$total.' '.($total === 1 ? 'server' : 'servers').' · filters, search, and collection state'"
    >
        <x-slot:actions>
            <a href="{{ route('servers.create') }}" class="primary-button">Add server</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mt-8">
        <livewire:servers.server-table />
    </div>
</x-ui.page>
