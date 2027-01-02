@php
    $settingsUser = auth()->user();
    $sections = [
        ['label' => 'Profile', 'href' => route('settings.profile'), 'active' => request()->routeIs('settings.profile')],
        ['label' => 'Security', 'href' => route('settings.security'), 'active' => request()->routeIs('settings.security')],
    ];

    if ($settingsUser?->isAdmin()) {
        $sections[] = ['label' => 'Users', 'href' => route('settings.users'), 'active' => request()->routeIs('settings.users')];
        $sections[] = ['label' => 'Alerts', 'href' => route('settings.alerts'), 'active' => request()->routeIs('settings.alerts')];
        $sections[] = [
            'label' => 'Deleted servers',
            'href' => route('settings.deleted-servers'),
            'active' => request()->routeIs('settings.deleted-servers'),
        ];
    }

    if ($settingsUser?->canOperate()) {
        $sections[] = ['label' => 'Audit log', 'href' => route('audit-log.index'), 'active' => request()->routeIs('audit-log.index')];
    }
@endphp

<x-ui.tabs label="Settings sections" class="mt-6">
    @foreach ($sections as $section)
        <a
            href="{{ $section['href'] }}"
            class="tab"
            @if ($section['active']) aria-current="page" @endif
        >
            {{ $section['label'] }}
        </a>
    @endforeach
</x-ui.tabs>
