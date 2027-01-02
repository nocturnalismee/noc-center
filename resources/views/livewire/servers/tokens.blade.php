@section('title')
    Tokens · {{ $server->name }} · NOC Center
@endsection
@section('breadcrumb')
    <a href="{{ route('dashboard') }}" class="hover:text-text">Fleet</a>
    <span class="px-2 text-border-strong">/</span>
    <a href="{{ route('servers.show', $server) }}" class="hover:text-text">{{ $server->name }}</a>
    <span class="px-2 text-border-strong">/</span>
    <span class="text-text">Tokens</span>
@endsection

<x-ui.page>
    <x-ui.page-header
        title="Agent tokens"
        summary="Active, grace, and revoked tokens for {{ $server->name }}. Only an HMAC hash is stored; a token is shown once at issue or rotation. Grace window: 24 hours for the previous token after a rotation."
    >
        <x-slot:actions>
            @if ($canManage && ! $confirmingRotate)
                <button type="button" wire:click="startRotate" class="primary-button">Rotate token</button>
            @elseif (! $canManage)
                <p class="text-[12px] text-text-muted">Read-only view. Operators and administrators can rotate or revoke.</p>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if ($canManage && $confirmingRotate)
        <x-ui.notice tone="warning" class="mt-4 flex flex-wrap items-center justify-between gap-3" x-data x-init="$nextTick(() => $el.querySelector('[data-confirm-focus]')?.focus())">
            <span class="text-[13px] text-text">
                Rotate the token for {{ $server->name }}? The current token stays valid for {{ $this->graceWindow() }} after rotation.
            </span>
            <span class="flex items-center gap-2">
                <button type="button" wire:click="cancelRotate" class="secondary-button h-9">Cancel</button>
                <button type="button" wire:click="rotate" class="primary-button h-9" data-confirm-focus>Rotate token</button>
            </span>
        </x-ui.notice>
    @endif

    <x-status-toast :message="$statusMessage" />

    <x-ui.table-surface class="mt-6">
        <div class="overflow-x-auto">
        <table class="data-table table-responsive">
            <caption class="sr-only">Agent tokens</caption>
            <thead>
                <tr class="table-heading">
                    <th scope="col" class="w-[132px] font-medium">Prefix</th>
                    <th scope="col" class="w-[104px] font-medium">Status</th>
                    <th scope="col" class="font-medium">Label</th>
                    <th scope="col" class="w-[168px] font-medium">Created</th>
                    <th scope="col" class="w-[148px] font-medium">Last used</th>
                    <th scope="col" class="w-[148px] font-medium">Expires</th>
                    <th scope="col" class="w-[156px] font-medium">Created by</th>
                    @if ($canManage)
                        <th scope="col" class="w-[176px] text-right font-medium">Actions</th>
                    @endif
                </tr>
            </thead>
            <tbody data-mobile-list class="mobile-record-list">
                @forelse ($tokens as $token)
                    @php($status = $this->tokenStatus($token))
                    <tr class="mobile-record align-top text-[13px]" wire:key="token-{{ $token->id }}">
                        <td class="font-mono text-[13px] text-text" data-label="Prefix">{{ $token->token_prefix }}…</td>
                        <td data-label="Status">
                            <span @class([
                                'font-medium',
                                'text-ok' => $status === 'Active',
                                'text-warning' => $status === 'Expired',
                                'text-text-muted' => $status === 'Revoked',
                            ])>{{ $status }}</span>
                        </td>
                        <td class="text-text-sub" data-label="Label">{{ $token->label ?: '—' }}</td>
                        <td class="text-[12px] text-text-muted" data-label="Created">{{ $token->created_at ? $token->created_at->timezone('Asia/Jakarta')->format('d M Y · H:i').' WIB' : '—' }}</td>
                        <td class="text-[12px] text-text-muted" data-label="Last used">
                            {{ $token->last_used_at ? $token->last_used_at->timezone('Asia/Jakarta')->format('d M Y · H:i').' WIB' : 'Never' }}
                        </td>
                        <td class="text-[12px] text-text-muted" data-label="Expires">
                            {{ $this->tokenExpiry($token, isset($graceIds[$token->id])) }}
                        </td>
                        <td class="text-[12px] text-text-sub" data-label="Created by">
                            {{ $token->created_by !== null ? ($creators[$token->created_by] ?? 'User #'.$token->created_by) : 'System' }}
                        </td>
                        @if ($canManage)
                            <td class="text-right" data-label="Actions">
                                @if ($status === 'Active' || $status === 'Expired')
                                    @if ($revokingTokenId === $token->id)
                                        <x-ui.notice
                                            tone="critical"
                                            class="flex flex-col items-end gap-2 text-left"
                                            x-data
                                            x-init="$nextTick(() => $el.querySelector('[data-confirm-focus]')?.focus())"
                                        >
                                            <label for="revoke-name-{{ $token->id }}" class="text-[11px] text-text-muted">
                                                Type <span class="font-mono text-text">{{ $server->name }}</span> to revoke
                                            </label>
                                            <input
                                                id="revoke-name-{{ $token->id }}"
                                                type="text"
                                                wire:model="revokeName"
                                                class="field h-9 w-56"
                                                autocomplete="off"
                                                data-confirm-focus
                                            >
                                            @error('revokeName')
                                                <p class="text-[12px] text-critical">{{ $message }}</p>
                                            @enderror
                                            <div class="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    x-on:click="$wire.cancelRevoke().then(() => $nextTick(() => document.getElementById('revoke-token-{{ $token->id }}')?.focus()))"
                                                    class="secondary-button h-8 px-3 text-[12px]"
                                                >Cancel</button>
                                                <button type="button" wire:click="revoke" class="secondary-button h-8 px-3 text-[12px]">Revoke token</button>
                                            </div>
                                        </x-ui.notice>
                                    @else
                                        <button
                                            type="button"
                                            id="revoke-token-{{ $token->id }}"
                                            wire:click="startRevoke('{{ $token->id }}')"
                                            class="secondary-button h-8 px-3 text-[12px]"
                                            aria-label="Revoke token {{ $token->token_prefix }}"
                                        >Revoke</button>
                                    @endif
                                @else
                                    <span class="text-[11px] text-text-muted">—</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canManage ? 8 : 7 }}" class="py-8 text-center text-[13px] text-text-muted">
                            No tokens have been issued for this server.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </x-ui.table-surface>

    <p class="mt-4 text-[11px] text-text-muted">
        Rotating keeps the current token valid for 24 hours. Revoking is immediate and cannot be undone.
    </p>
</x-ui.page>
