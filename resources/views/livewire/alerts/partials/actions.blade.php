@if ($canOperate)
    <section class="border-t border-border pt-5" aria-labelledby="actions-heading">
        <h2 id="actions-heading" class="text-[15px] font-semibold text-text">Actions</h2>

        @if ($alert->status->value === 'open')
            <button type="button" wire:click="acknowledge" class="secondary-button mt-3 w-full">Acknowledge</button>
            <p class="mt-1.5 text-[11px] text-text-muted">Pauses email and Telegram reminders until the alert resolves.</p>
        @endif

        @if ($alert->status->value !== 'resolved')
            <form
                wire:submit="resolve"
                class="mt-5 border-t border-divider pt-4"
                @if ($errors->has('note')) x-data x-init="$nextTick(() => document.getElementById('resolution_note')?.focus())" @endif
            >
                <label for="resolution_note" class="field-label">Resolution note</label>
                <textarea
                    id="resolution_note"
                    wire:model="note"
                    rows="3"
                    class="field field-area"
                    aria-describedby="note-help note-error"
                    @error('note') aria-invalid="true" @enderror
                ></textarea>
                <p id="note-help" class="mt-1.5 text-[11px] text-text-muted">Required. Record what fixed the condition.</p>
                @error('note')
                    <p id="note-error" class="mt-1.5 text-[12px] text-critical">{{ $message }}</p>
                @enderror

                <button type="submit" class="primary-button mt-3 w-full">Resolve alert</button>
                <p class="mt-1.5 text-[11px] text-text-muted">Sends one recovery message per channel that actually opened this alert.</p>
            </form>
        @else
            <p class="mt-3 border-t border-divider pt-3 text-[12px] text-text-sub">
                Resolved {{ $alert->resolved_at ? $this->formatDate($alert->resolved_at) : '' }}
                @if ($alert->resolution_note)
                    · {{ $alert->resolution_note }}
                @endif
            </p>
        @endif
    </section>
@else
    <section class="border-t border-border pt-5" aria-labelledby="readonly-heading">
        <h2 id="readonly-heading" class="text-[15px] font-semibold text-text">Read-only</h2>
        <p class="mt-2 text-[12px] text-text-muted">Operators and administrators can acknowledge or resolve this alert.</p>
    </section>
@endif
