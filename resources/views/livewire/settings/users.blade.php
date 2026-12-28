@section('title', 'Users · NOC Center')
@section('breadcrumb')
    <a href="{{ route('dashboard') }}" class="hover:text-text">Fleet</a>
    <span class="px-2 text-border-strong">/</span>
    <a href="{{ route('settings.index') }}" class="hover:text-text">Settings</a>
    <span class="px-2 text-border-strong">/</span>
    <span class="text-text">Users</span>
@endsection

<x-ui.page>
    <x-ui.page-header
        title="Users"
        summary="Accounts that can sign in to this dashboard. Administrator-set passwords must be changed at next sign-in."
    >
        <x-slot:actions>
            <button type="button" wire:click="openCreate" class="primary-button shrink-0">Add user</button>
        </x-slot:actions>
    </x-ui.page-header>

    @include('livewire.settings.nav')

    <x-status-toast :message="$statusMessage" />

    @error('delete')
        <p class="mt-4 border-y border-divider py-2.5 text-[13px] text-critical" role="alert">{{ $message }}</p>
    @enderror

    @if ($showForm)
        <section class="mt-6 border-t border-border pt-5" aria-labelledby="user-form-heading">
            <div class="flex items-baseline justify-between gap-4">
                <h2 id="user-form-heading" class="text-[15px] font-semibold text-text">
                    {{ $editingId ? 'Edit user' : 'New user' }}
                </h2>
                <button type="button" wire:click="closeForm" class="text-[13px] text-text-sub hover:text-text">Cancel</button>
            </div>

            <livewire:settings.user-form
                :key="'user-form-'.$formKey"
                :user-id="$editingId"
            />
        </section>
    @endif

    <div class="mt-8 flex flex-wrap items-center justify-between gap-3">
        <label for="user-search" class="sr-only">Search users</label>
        <input
            id="user-search"
            type="search"
            wire:model.live.debounce.300ms="q"
            class="field h-9 max-w-xs"
            placeholder="Search name or email"
            autocomplete="off"
        >

        <p class="font-mono text-[12px] text-text-muted">{{ $users->total() }} {{ Str::plural('account', $users->total()) }}</p>
    </div>

    @if ($users->isEmpty())
        <x-empty-state class="mt-4">
            @if ($q !== '')
                No user matches “{{ $q }}”.
            @else
                No users yet.
            @endif
        </x-empty-state>
    @else
        <x-ui.table-surface class="mt-4">
            <div class="overflow-x-auto">
            <table class="data-table table-responsive">
                <caption class="sr-only">Users</caption>
                <thead>
                    <tr class="border-b border-border table-heading">
                        <th scope="col" class="py-2 pr-4 font-medium">User</th>
                        <th scope="col" class="py-2 pr-4 font-medium">Role</th>
                        <th scope="col" class="py-2 pr-4 font-medium">Status</th>
                        <th scope="col" class="py-2 pr-4 font-medium">Last sign-in</th>
                        <th scope="col" class="py-2 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody data-mobile-list class="mobile-record-list">
                    @foreach ($users as $user)
                        <tr class="mobile-record border-b border-divider align-top text-[13px]" wire:key="user-{{ $user->id }}">
                            <td class="py-3 pr-4" data-label="User">
                                <p class="text-[13px] font-medium text-text">{{ $user->name }}</p>
                                <p class="mt-0.5 font-mono text-[12px] text-text-muted">{{ $user->email }}</p>
                            </td>
                            <td class="py-3 pr-4 text-text-sub" data-label="Role">{{ ucfirst($user->role()->value) }}</td>
                            <td class="py-3 pr-4" data-label="Status">
                                <span @class([
                                    'inline-flex items-center gap-1.5',
                                    'text-text-sub' => $user->is_active,
                                    'text-text-muted' => ! $user->is_active,
                                ])>
                                    <span aria-hidden="true" @class([
                                        'h-[6px] w-[6px] shrink-0 rounded-full',
                                        'bg-ok' => $user->is_active,
                                        'bg-border-strong' => ! $user->is_active,
                                    ])></span>
                                    {{ $user->is_active ? 'Active' : 'Inactive' }}
                                </span>
                                @if ($user->must_change_password)
                                    <p class="mt-1 text-[11px] text-text-muted">Password change required</p>
                                @endif
                            </td>
                            <td class="py-3 pr-4 font-mono text-[12px] text-text-muted" data-label="Last sign-in">
                                {{ $user->last_login_at ? $user->last_login_at->timezone('Asia/Jakarta')->format('Y-m-d H:i').' WIB' : '—' }}
                            </td>
                            <td class="py-3 text-right" data-label="Actions">
                                <div class="flex flex-wrap justify-end gap-3 text-[12px]">
                                    <button type="button" wire:click="openEdit({{ $user->id }})" class="text-text-sub hover:text-text">Edit</button>
                                    <button type="button" wire:click="startReset({{ $user->id }})" class="text-text-sub hover:text-text">Reset password</button>
                                    <button
                                        type="button"
                                        id="user-delete-{{ $user->id }}"
                                        wire:click="startDelete({{ $user->id }})"
                                        class="text-text-sub hover:text-critical"
                                    >Delete</button>
                                </div>

                                @if ($confirmingDeleteId === $user->id)
                                    <x-ui.notice
                                        tone="critical"
                                        class="mt-3 text-left"
                                        x-data
                                        x-init="$nextTick(() => $el.querySelector('[data-confirm-focus]')?.focus())"
                                    >
                                        <p class="text-[13px] text-text">
                                            Delete {{ $user->name }}? This cannot be undone.
                                        </p>
                                        <div class="mt-3 flex flex-wrap gap-2">
                                            <button
                                                type="button"
                                                wire:click="delete({{ $user->id }})"
                                                data-confirm-focus
                                                class="primary-button h-8"
                                            >Delete user</button>
                                            <button
                                                type="button"
                                                x-on:click="$wire.cancelDelete().then(() => $nextTick(() => document.getElementById('user-delete-{{ $user->id }}')?.focus()))"
                                                class="secondary-button h-8"
                                            >Cancel</button>
                                        </div>
                                    </x-ui.notice>
                                @endif

                                @if ($resetFor === $user->id)
                                    <form wire:submit="resetPassword" class="mt-3 border-t border-divider pt-3 text-left">
                                        <div class="grid gap-3 sm:grid-cols-2">
                                            <div>
                                                <label for="new-password-{{ $user->id }}" class="field-label">New password</label>
                                                <input
                                                    id="new-password-{{ $user->id }}"
                                                    type="password"
                                                    wire:model="newPassword"
                                                    class="field"
                                                    autocomplete="new-password"
                                                    aria-describedby="new-password-help-{{ $user->id }}"
                                                    @error('newPassword') aria-invalid="true" @enderror
                                                >
                                                <p id="new-password-help-{{ $user->id }}" class="mt-1.5 text-[11px] text-text-muted">
                                                    The user must change it at next sign-in.
                                                </p>
                                                @error('newPassword')
                                                    <p class="mt-1.5 text-[12px] text-critical">{{ $message }}</p>
                                                @enderror
                                            </div>

                                            <div>
                                                <label for="new-password-confirmation-{{ $user->id }}" class="field-label">Confirm password</label>
                                                <input
                                                    id="new-password-confirmation-{{ $user->id }}"
                                                    type="password"
                                                    wire:model="newPasswordConfirmation"
                                                    class="field"
                                                    autocomplete="new-password"
                                                >
                                            </div>
                                        </div>

                                        <div class="mt-3 flex gap-2">
                                            <button type="submit" class="secondary-button h-8">Reset password</button>
                                            <button type="button" wire:click="cancelReset" class="secondary-button h-8">Cancel</button>
                                        </div>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        </x-ui.table-surface>

        <div class="mt-4">
            {{ $users->links() }}
        </div>
    @endif
</x-ui.page>
