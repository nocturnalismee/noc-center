<x-ui.page width="document">
    @section('title', 'Settings · NOC Center')
    @section('breadcrumb')
        <a href="{{ route('dashboard') }}" class="hover:text-text">Fleet</a>
        <span class="px-2 text-border-strong">/</span>
        <span class="text-text">Settings</span>
    @endsection

    <x-ui.page-header
        title="Settings"
        summary="Account, access, and alert delivery configuration. Administrators see every area; operators can review activity."
    />

    @include('livewire.settings.nav')

    @php
        $user = auth()->user();
        $groups = [
            'account' => [
                'heading' => 'Account',
                'entries' => [
                    [
                        'label' => 'Profile',
                        'href' => route('settings.profile'),
                        'description' => 'Your name, email address, alert email preference, and password.',
                        'meta' => 'Every role',
                    ],
                    [
                        'label' => 'Security',
                        'href' => route('settings.security'),
                        'description' => 'Two-factor authentication and recovery codes.',
                        'meta' => 'Every role',
                    ],
                ],
            ],
            'operations' => [
                'heading' => 'Operations',
                'entries' => [],
            ],
            'data' => [
                'heading' => 'Data',
                'entries' => [],
            ],
        ];

        if ($user?->isAdmin()) {
            $groups['operations']['entries'][] = [
                'label' => 'Users',
                'href' => route('settings.users'),
                'description' => 'Create accounts, change roles, deactivate users, and reset passwords.',
                'meta' => 'Administrators',
            ];
            $groups['operations']['entries'][] = [
                'label' => 'Alerts',
                'href' => route('settings.alerts'),
                'description' => 'Thresholds, reminder cadence, SMTP status, and Telegram delivery.',
                'meta' => 'Administrators',
            ];
            $groups['data']['entries'][] = [
                'label' => 'Deleted servers',
                'href' => route('settings.deleted-servers'),
                'description' => 'Auto-purge policy and permanent purge for servers removed from the fleet.',
                'meta' => 'Administrators',
            ];
        }

        if ($user?->canOperate()) {
            $groups['operations']['entries'][] = [
                'label' => 'Audit log',
                'href' => route('audit-log.index'),
                'description' => 'Read-only audit trail of sign-ins, server, token, alert, and settings changes.',
                'meta' => 'Administrators and operators',
            ];
        }

        $groups = array_filter($groups, fn (array $group): bool => $group['entries'] !== []);
    @endphp

    @foreach ($groups as $key => $group)
        <section class="mt-8" data-settings-group="{{ $key }}" aria-labelledby="settings-group-{{ $key }}">
            <h2 id="settings-group-{{ $key }}" class="text-[11px] font-medium uppercase tracking-[0.08em] text-text-muted">
                {{ $group['heading'] }}
            </h2>

            <ul class="mt-2 border-t border-border">
                @foreach ($group['entries'] as $entry)
                    <li class="border-b border-divider">
                        <a
                            href="{{ $entry['href'] }}"
                            data-settings-row
                            class="group flex min-h-11 items-center justify-between gap-6 px-1 py-4 transition-colors hover:bg-surface-2 focus-visible:bg-surface-2 sm:px-2"
                        >
                            <span class="min-w-0">
                                <span class="block text-[15px] font-medium text-text">{{ $entry['label'] }}</span>
                                <span class="mt-0.5 block max-w-[70ch] text-[13px] leading-5 text-text-sub">{{ $entry['description'] }}</span>
                                <span class="mt-1 block text-[11px] uppercase tracking-[0.08em] text-text-muted">{{ $entry['meta'] }}</span>
                            </span>
                            <span data-settings-chevron class="shrink-0 text-text-muted transition-transform group-hover:translate-x-0.5 group-hover:text-text" aria-hidden="true">
                                <x-heroicon-o-chevron-right class="size-4" />
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
</x-ui.page>
