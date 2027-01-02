@section('title', 'Alert settings · NOC Center')
@section('breadcrumb')
    <a href="{{ route('dashboard') }}" class="hover:text-text">Fleet</a>
    <span class="px-2 text-border-strong">/</span>
    <a href="{{ route('settings.index') }}" class="hover:text-text">Settings</a>
    <span class="px-2 text-border-strong">/</span>
    <span class="text-text">Alert settings</span>
@endsection

<x-ui.page width="document">
    <x-ui.page-header
        title="Alert settings"
        summary="Thresholds, reminders, and delivery channels. In-app alerts are always on. Threshold changes apply at the next evaluation."
    />

    @include('livewire.settings.nav')

    @php
        $ruleGroups = [
            'availability' => [
                'heading' => 'Availability',
                'rules' => ['server_offline', 'server_stale'],
            ],
            'resource-pressure' => [
                'heading' => 'Resource pressure',
                'rules' => ['cpu_high', 'memory_high', 'disk_high', 'inode_high', 'load_high'],
            ],
            'hardware-and-services' => [
                'heading' => 'Hardware and services',
                'rules' => ['smart_failed', 'smart_warning', 'service_down', 'mysql_unreachable', 'quota_over'],
            ],
            'modules-and-security' => [
                'heading' => 'Modules and security',
                'rules' => ['module_cache_stale', 'security_disabled'],
            ],
        ];

        $initialState = [
            'rules' => $rules,
            'reminderHours' => $reminderHours,
            'emailEnabled' => $emailEnabled,
            'telegramEnabled' => $telegramEnabled,
            'chatId' => $chatId,
            'messageThreadId' => $messageThreadId,
            'botToken' => $botToken,
        ];
    @endphp

    <x-ui.tabs label="Alert settings sections" class="mt-4">
        <a href="#alert-rules" class="tab" aria-current="location">Rules</a>
        <a href="#alert-email" class="tab">Email</a>
        <a href="#alert-telegram" class="tab">Telegram</a>
    </x-ui.tabs>

    <x-status-toast :message="$statusMessage" />

    @error('channel')
        <p class="mt-4 border-y border-divider py-2.5 text-[13px] text-critical" role="alert">{{ $message }}</p>
    @enderror

    <form
        wire:submit="save"
        data-alert-settings-form
        class="mt-6 flex flex-col gap-8 pb-24 md:pb-4"
        x-data="{ dirty: false, initial: @js($initialState) }"
        x-init="
            const readForm = () => JSON.stringify({
                rules: $wire.rules,
                reminderHours: $wire.reminderHours,
                emailEnabled: $wire.emailEnabled,
                telegramEnabled: $wire.telegramEnabled,
                chatId: $wire.chatId,
                messageThreadId: $wire.messageThreadId,
                botToken: $wire.botToken,
            });
            $watch(() => readForm(), (value) => { $data.dirty = value !== JSON.stringify($data.initial); });
            $watch(() => $wire.statusMessage, (value) => {
                if (value === 'Alert settings saved.') {
                    $data.initial = JSON.parse(readForm());
                    $data.dirty = false;
                }
            });
        "
    >
        <x-ui.form-section
            id="alert-rules"
            title="Rules and thresholds"
            description="Thresholds, reminders, and evaluation windows. Changes apply at the next evaluation."
            class="scroll-mt-6"
        >
            <div class="flex items-center justify-end">
                <p class="text-[11px] uppercase tracking-[0.08em] text-text-muted">System defaults</p>
            </div>

            <div class="mt-3 border-t border-divider">
                @foreach ($ruleGroups as $groupKey => $group)
                    @php
                        $groupRules = [];

                        foreach ($group['rules'] as $rule) {
                            if (isset($ruleConfig[$rule])) {
                                $groupRules[$rule] = $ruleConfig[$rule];
                            }
                        }

                        $enabledCount = collect($groupRules)
                            ->keys()
                            ->filter(fn ($rule) => (bool) ($rules[$rule]['enabled'] ?? false))
                            ->count();

                        $groupHasError = collect($errors->keys())->contains(
                            fn ($key) => collect($groupRules)
                                ->keys()
                                ->contains(fn ($rule) => Str::startsWith($key, 'rules.'.$rule.'.'))
                        );
                    @endphp

                    <details
                        wire:key="rule-group-{{ $groupKey }}"
                        data-rule-group="{{ $groupKey }}"
                        class="group border-b border-divider py-3"
                        @if ($groupHasError) open data-has-error="true" @endif
                    >
                        <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
                            <span class="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-1">
                                <span class="text-[13px] font-semibold text-text">{{ $group['heading'] }}</span>
                                <span class="text-[12px] text-text-muted" data-rule-group-count>
                                    {{ $enabledCount }} of {{ count($groupRules) }} rules enabled
                                </span>
                            </span>
                            <svg
                                class="h-4 w-4 shrink-0 text-text-muted transition-transform duration-[var(--motion-medium)] ease-[var(--ease-out)] group-open:rotate-90"
                                viewBox="0 0 20 20"
                                fill="currentColor"
                                aria-hidden="true"
                            >
                                <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd" />
                            </svg>
                        </summary>

                        @if ($groupHasError)
                            <span
                                data-error-focus
                                hidden
                                x-init="$nextTick(() => { const field = $el.closest('details')?.querySelector('[aria-invalid=true]'); field?.focus(); })"
                            ></span>
                        @endif

                        <div class="mt-2 space-y-2">
                            @foreach ($groupRules as $rule => $keys)
                                @php
                                    $ruleState = $rules[$rule] ?? [];
                                    $isEnabled = (bool) ($ruleState['enabled'] ?? false);
                                    $inputs = collect($keys)->except('enabled');
                                @endphp

                                <div
                                    wire:key="rule-{{ $rule }}"
                                    class="rounded-control border border-divider p-3"
                                    x-data="{ enabled: @js($isEnabled) }"
                                >
                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="text-[13px] font-medium text-text">{{ $this->ruleLabel($rule) }}</p>
                                            <p class="mt-0.5 text-[12px] text-text-muted">
                                                @switch($rule)
                                                    @case('server_offline') Critical when the server passes its offline deadline. @break
                                                    @case('server_stale') Warning when no sample arrives before the stale deadline. @break
                                                    @case('cpu_high') CPU percentage across consecutive samples. @break
                                                    @case('memory_high') Memory percentage. @break
                                                    @case('disk_high') Root disk percentage. @break
                                                    @case('inode_high') Root inode percentage. @break
                                                    @case('load_high') Load average relative to CPU cores. @break
                                                    @case('smart_failed') SMART reports a failed device. @break
                                                    @case('smart_warning') SMART warning or a pending/reallocated sector. @break
                                                    @case('service_down') Installed and enabled service is not running. @break
                                                    @case('mysql_unreachable') MySQL is reported unavailable. @break
                                                    @case('quota_over') Panel disk quota is exceeded. @break
                                                    @case('module_cache_stale') Collector module data is older than the configured window. @break
                                                    @case('security_disabled') CSF or ModSecurity is explicitly disabled (opt-in). @break
                                                    @default Rule from the alert engine.
                                                @endswitch
                                            </p>
                                        </div>

                                        <label for="rule-enabled-{{ $rule }}" class="inline-flex min-h-9 cursor-pointer items-center gap-2 text-[13px] text-text-sub">
                                            <input
                                                id="rule-enabled-{{ $rule }}"
                                                type="checkbox"
                                                wire:model="rules.{{ $rule }}.enabled"
                                                x-on:change="enabled = $event.target.checked"
                                                class="h-4 w-4 rounded border-border bg-surface-2"
                                            >
                                            Enabled
                                        </label>
                                    </div>

                                    @if ($inputs->isNotEmpty())
                                        <div
                                            class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                                            x-show="enabled"
                                            @if (! $isEnabled) style="display: none" @endif
                                        >
                                            @foreach ($inputs as $key => $default)
                                                @php
                                                    $step = str_contains($key, 'multiplier') ? '0.1' : '1';
                                                    $label = match ($key) {
                                                        'warning' => 'Warning',
                                                        'critical' => 'Critical',
                                                        'warning_multiplier' => 'Warning × cores',
                                                        'critical_multiplier' => 'Critical × cores',
                                                        'consecutive_samples' => 'Consecutive samples',
                                                        'smart_days' => 'SMART cache (days)',
                                                        'diskquota_hours' => 'Quota cache (hours)',
                                                        'imunify_minutes' => 'Imunify cache (minutes)',
                                                        'mysql_minutes' => 'MySQL cache (minutes)',
                                                        default => Str::headline($key),
                                                    };
                                                @endphp

                                                <div>
                                                    <label for="rule-{{ $rule }}-{{ $key }}" class="field-label">{{ $label }}</label>
                                                    <input
                                                        id="rule-{{ $rule }}-{{ $key }}"
                                                        type="number"
                                                        step="{{ $step }}"
                                                        wire:model="rules.{{ $rule }}.{{ $key }}"
                                                        class="field max-w-[180px] font-mono"
                                                        @error('rules.'.$rule.'.'.$key) aria-invalid="true" @enderror
                                                    >
                                                    @error('rules.'.$rule.'.'.$key)
                                                        <p class="mt-1.5 text-[12px] text-critical">{{ $message }}</p>
                                                    @enderror
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endforeach
            </div>

            <div class="mt-5 max-w-xs">
                <label for="reminder-hours" class="field-label">Reminder hours</label>
                <input
                    id="reminder-hours"
                    type="number"
                    min="1"
                    max="720"
                    wire:model="reminderHours"
                    class="field max-w-[180px] font-mono"
                    @error('reminderHours') aria-invalid="true" @enderror
                >
                <p class="mt-1.5 text-[11px] text-text-muted">Open alerts are reminded at most once per window. Acknowledged alerts are not reminded.</p>
                @error('reminderHours')
                    <p class="mt-1.5 text-[12px] text-critical">{{ $message }}</p>
                @enderror
            </div>
        </x-ui.form-section>

        <x-ui.form-section
            id="alert-email"
            title="Email via SMTP"
            description="Configured through MAIL_* environment variables. The password is never shown."
            class="scroll-mt-6"
        >
            <label for="email-enabled" class="inline-flex min-h-9 cursor-pointer items-center gap-2 text-[13px] text-text-sub">
                <input id="email-enabled" type="checkbox" wire:model="emailEnabled" class="h-4 w-4 rounded border-border bg-surface-2">
                Send email alerts
            </label>

            <dl class="mt-4 grid gap-x-8 gap-y-3 border-t border-divider pt-4 text-[13px] sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-[11px] uppercase tracking-[0.08em] text-text-muted">Transport</dt>
                    <dd class="mt-1 font-mono text-text">{{ $smtp['default'] ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] uppercase tracking-[0.08em] text-text-muted">Host</dt>
                    <dd class="mt-1 font-mono text-text">{{ $smtp['host'] ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] uppercase tracking-[0.08em] text-text-muted">Port / encryption</dt>
                    <dd class="mt-1 font-mono text-text">{{ $smtp['port'] ?: '—' }} · {{ $smtp['encryption'] }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] uppercase tracking-[0.08em] text-text-muted">From</dt>
                    <dd class="mt-1 truncate font-mono text-text">{{ $smtp['from'] ?: '—' }}</dd>
                </div>
            </dl>

            <div class="mt-4 flex flex-wrap items-center gap-3">
                <p class="text-[12px] text-text-sub">
                    {{ $smtp['configured'] ? 'Configured' : 'Not configured' }}
                    @if ($smtp['username'] !== '')
                        · user {{ $smtp['username'] }}
                    @endif
                </p>

                <button type="button" wire:click="sendTest('email')" class="secondary-button h-9">Send test email</button>
            </div>
        </x-ui.form-section>

        <x-ui.form-section
            id="alert-telegram"
            title="Telegram"
            description="One global target: a group/channel ID such as -100… or @channelname, plus an optional forum topic ID."
            class="scroll-mt-6"
        >
            <label for="telegram-enabled" class="inline-flex min-h-9 cursor-pointer items-center gap-2 text-[13px] text-text-sub">
                <input id="telegram-enabled" type="checkbox" wire:model="telegramEnabled" class="h-4 w-4 rounded border-border bg-surface-2">
                Send Telegram alerts
            </label>

            <div class="mt-4 grid gap-5 border-t border-divider pt-4 sm:grid-cols-2">
                <div>
                    <span class="field-label">Chat ID</span>

                    @if ($chatIdConfigured && ! $editingChatId)
                        <div class="mt-1 flex flex-wrap items-center gap-3">
                            <p class="font-mono text-[13px] text-text">{{ $maskedChatId !== '' ? $maskedChatId : '—' }}</p>
                            <button type="button" wire:click="editChatId" class="secondary-button h-9">Change</button>
                        </div>
                        <p class="mt-1.5 text-[11px] text-text-muted">Partially masked. Use Change to replace the chat or channel.</p>
                    @else
                        <input
                            id="telegram-chat-id"
                            type="text"
                            wire:model="chatId"
                            class="field mt-1 font-mono"
                            autocomplete="off"
                            spellcheck="false"
                            placeholder="-1001234567890 or @channelname"
                            @error('chatId') aria-invalid="true" @enderror
                        >
                        <p class="mt-1.5 text-[11px] text-text-muted">Group IDs may be negative; channel usernames start with @.</p>
                        @error('chatId')
                            <p class="mt-1.5 text-[12px] text-critical">{{ $message }}</p>
                        @enderror

                        @if ($chatIdConfigured)
                            <button type="button" wire:click="cancelEditChatId" class="secondary-button mt-2 h-8">Cancel change</button>
                        @endif
                    @endif
                </div>

                <div>
                    <label for="telegram-thread-id" class="field-label">Message thread ID</label>
                    <input
                        id="telegram-thread-id"
                        type="number"
                        min="1"
                        wire:model="messageThreadId"
                        class="field max-w-[180px] font-mono"
                        placeholder="Optional"
                        @error('messageThreadId') aria-invalid="true" @enderror
                    >
                    <p class="mt-1.5 text-[11px] text-text-muted">Positive integer for a forum topic. Leave blank to omit it from the payload.</p>
                    @error('messageThreadId')
                        <p class="mt-1.5 text-[12px] text-critical">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sm:col-span-2">
                    <span class="field-label">Bot token</span>

                    @if ($tokenConfigured && ! $replacingToken)
                        <div class="mt-1 flex flex-wrap items-center gap-3">
                            <p class="text-[13px] text-text">Configured</p>
                            <button type="button" wire:click="replaceToken" class="secondary-button h-9">Replace</button>
                            <button type="button" wire:click="startClearToken" class="secondary-button h-9">Clear</button>
                        </div>
                        @if ($confirmingClearToken)
                            <x-ui.notice tone="warning" class="mt-2 flex flex-wrap items-center justify-between gap-3" x-data x-init="$nextTick(() => $el.querySelector('[data-confirm-focus]')?.focus())">
                                <span class="text-[12px] text-text">Clear the Telegram bot token? Telegram alerts stop until a new token is saved.</span>
                                <span class="flex items-center gap-2">
                                    <button type="button" wire:click="cancelClearToken" class="secondary-button h-9">Cancel</button>
                                    <button type="button" wire:click="clearToken" class="secondary-button h-9 border-critical" data-confirm-focus>Clear token</button>
                                </span>
                            </x-ui.notice>
                        @endif
                        <p class="mt-1.5 text-[11px] text-text-muted">The token is stored encrypted and is never shown again.</p>
                    @else
                        <input
                            id="telegram-bot-token"
                            type="password"
                            wire:model="botToken"
                            class="field mt-1 font-mono"
                            autocomplete="off"
                            spellcheck="false"
                            placeholder="123456789:AA…"
                            @error('botToken') aria-invalid="true" @enderror
                        >
                        <p class="mt-1.5 text-[11px] text-text-muted">Write-only. Saving replaces the stored token.</p>
                        @error('botToken')
                            <p class="mt-1.5 text-[12px] text-critical">{{ $message }}</p>
                        @enderror
                    @endif
                </div>
            </div>

            <div class="mt-4">
                <button type="button" wire:click="sendTest('telegram')" class="secondary-button h-9">Send test message</button>
            </div>
        </x-ui.form-section>

        <x-ui.sticky-actions class="mt-8">
            <p
                data-unsaved-bar
                role="status"
                aria-live="polite"
                class="mr-auto text-[12px] text-text-muted"
                x-text="dirty ? 'Unsaved changes' : 'No unsaved changes'"
            >No unsaved changes</p>

            <button
                type="submit"
                class="primary-button"
                wire:loading.attr="disabled"
                wire:target="save"
            >
                <span wire:loading.remove wire:target="save">Save alert settings</span>
                <span wire:loading wire:target="save">Saving…</span>
            </button>
        </x-ui.sticky-actions>
    </form>
</x-ui.page>
