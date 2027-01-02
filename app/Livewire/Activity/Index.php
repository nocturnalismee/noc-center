<?php

namespace App\Livewire\Activity;

use App\Models\AuditEvent;
use App\Services\Audit\AuditEventPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Short recent-operations feed for the Fleet section. The complete filterable
 * ledger lives under Admin → Audit log.
 */
#[Layout('layouts.app')]
class Index extends Component
{
    public function mount(): void
    {
        Gate::authorize('viewAny', AuditEvent::class);
    }

    public function render(): View
    {
        $presenter = app(AuditEventPresenter::class);
        $events = AuditEvent::query()
            ->with('user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('livewire.activity.index', [
            'events' => $events,
            'targetNames' => $presenter->targetNames($events),
        ]);
    }

    public function targetLabel(AuditEvent $event, array $names = []): string
    {
        return app(AuditEventPresenter::class)->targetLabel($event, $names);
    }

    public function metadataSummary(AuditEvent $event): string
    {
        return app(AuditEventPresenter::class)->metadataSummary($event);
    }
}
