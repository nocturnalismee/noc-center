<?php

namespace App\Livewire\AuditLog;

use App\Models\AuditEvent;
use App\Models\User;
use App\Services\Audit\AuditEventPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

/**
 * Full, filterable read-only audit ledger under Admin.
 */
#[Layout('layouts.app')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $action = '';

    #[Url(except: '')]
    public string $actorId = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', AuditEvent::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['action', 'actorId', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->action = '';
        $this->actorId = '';
        $this->from = '';
        $this->to = '';
        $this->resetPage();
    }

    public function render(): View
    {
        $presenter = app(AuditEventPresenter::class);
        $from = $this->dayBoundary($this->from, 'start');
        $to = $this->dayBoundary($this->to, 'end');

        $query = AuditEvent::query()
            ->with('user')
            ->when($this->action !== '', fn (Builder $query) => $query->where('action', $this->action))
            ->when($this->actorId !== '', fn (Builder $query) => $query->where('user_id', (int) $this->actorId))
            ->when($from !== null, fn (Builder $query) => $query->where('created_at', '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->where('created_at', '<=', $to))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $events = $query->paginate(25);

        return view('livewire.audit-log.index', [
            'events' => $events,
            'targetNames' => $presenter->targetNames($events->getCollection()),
            'actions' => AuditEvent::query()
                ->select('action')
                ->distinct()
                ->orderBy('action')
                ->pluck('action')
                ->all(),
            'actors' => User::query()->orderBy('name')->pluck('name', 'id'),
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

    private function dayBoundary(string $date, string $boundary): ?Carbon
    {
        if (trim($date) === '') {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('!Y-m-d', $date, 'Asia/Jakarta');
        } catch (Throwable) {
            return null;
        }

        if ($parsed === false) {
            return null;
        }

        return ($boundary === 'start' ? $parsed->startOfDay() : $parsed->endOfDay())->utc();
    }
}
