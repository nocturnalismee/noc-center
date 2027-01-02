<?php

namespace App\Livewire\Vulnerabilities;

use App\Models\Server;
use App\Models\VulnerabilitySyncState;
use App\Support\VulnerabilityPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Index extends Component
{
    public function mount(): void
    {
        Gate::authorize('viewAny', Server::class);
    }

    public function pollRefresh(): void
    {
        // A no-op render target for the Livewire polling safety net.
    }

    public function render(): View
    {
        $servers = Server::query()
            ->with(['latestInventory', 'latestCompletedInventory.findings'])
            ->orderBy('name')
            ->get();

        $rows = $servers->map(fn (Server $server): array => $this->row($server));
        $epssValues = $rows->pluck('highest_epss')->filter(fn (mixed $value): bool => $value !== null);

        return view('livewire.vulnerabilities.index', [
            'rows' => $rows,
            'summary' => [
                'servers' => $rows->count(),
                'affected' => $rows->where('findings_count', '>', 0)->count(),
                'known_exploited' => (int) $rows->sum('kev_count'),
                'highest_epss' => $epssValues->isEmpty() ? null : (float) $epssValues->max(),
            ],
            'feeds' => $this->feeds(),
        ]);
    }

    /**
     * @return array{
     *     server: Server,
     *     os: string,
     *     findings_count: ?int,
     *     kev_count: int,
     *     highest_epss: ?float,
     *     coverage: string,
     *     coverage_label: string,
     *     coverage_tone: string,
     *     coverage_reason: ?string,
     *     scan_status: string,
     *     scan_status_label: string,
     *     scan_status_tone: string,
     *     scan_error: ?string,
     *     last_scan: string,
     *     clean: bool
     * }
     */
    private function row(Server $server): array
    {
        $latest = $server->latestInventory;
        $completed = $server->latestCompletedInventory;
        $findings = $completed?->findings ?? collect();

        $findingsCount = $completed === null ? null : $findings->count();
        $kevCount = $completed === null ? 0 : $findings->where('is_kev', true)->count();
        $epssValues = $findings->pluck('epss_score')->filter(fn (mixed $value): bool => $value !== null);
        $highestEpss = $epssValues->isEmpty() ? null : (float) $epssValues->max();

        $scanStatus = $latest?->scan_status ?? 'awaiting';
        $coverage = $latest?->coverage ?? 'pending';
        $clean = $latest !== null
            && $completed !== null
            && $latest->getKey() === $completed->getKey()
            && $latest->scan_status === 'completed'
            && $latest->coverage === 'full'
            && $findings->isEmpty();

        $inventory = $latest ?? $completed;

        return [
            'server' => $server,
            'os' => $this->osLabel($inventory, $server),
            'findings_count' => $findingsCount,
            'kev_count' => $kevCount,
            'highest_epss' => $highestEpss,
            'coverage' => $coverage,
            'coverage_label' => VulnerabilityPresenter::coverageLabel($coverage),
            'coverage_tone' => VulnerabilityPresenter::coverageTone($coverage),
            'coverage_reason' => $latest?->coverage_reason,
            'scan_status' => $scanStatus,
            'scan_status_label' => VulnerabilityPresenter::scanStatusLabel($scanStatus),
            'scan_status_tone' => VulnerabilityPresenter::scanStatusTone($scanStatus),
            'scan_error' => $latest?->scan_error,
            'last_scan' => VulnerabilityPresenter::lastScan($latest?->scanned_at ?? $completed?->scanned_at),
            'clean' => $clean,
        ];
    }

    private function osLabel(mixed $inventory, Server $server): string
    {
        if ($inventory !== null) {
            $pretty = trim((string) ($inventory->os_pretty_name ?? ''));

            if ($pretty !== '') {
                return $pretty;
            }

            $id = trim((string) ($inventory->os_id ?? ''));

            if ($id !== '') {
                $version = trim((string) ($inventory->os_version ?? ''));

                return trim(ucfirst($id).' '.$version);
            }
        }

        $name = trim((string) ($server->os_name ?? ''));
        $version = trim((string) ($server->os_version ?? ''));

        if ($name === '' && $version === '') {
            return '—';
        }

        return trim($name.' '.$version);
    }

    /**
     * @return list<array{key:string,label:string,last_success_at:mixed,failed:bool}>
     */
    private function feeds(): array
    {
        $states = VulnerabilitySyncState::query()
            ->whereIn('source', ['kev', 'epss'])
            ->get()
            ->keyBy('source');

        $ovalStates = VulnerabilitySyncState::query()
            ->where('source', 'like', 'oval:cloudlinux:%')
            ->get()
            ->sortByDesc(fn (VulnerabilitySyncState $state): int => $state->last_success_at?->getTimestamp() ?? 0)
            ->values();

        $oval = $ovalStates->first();

        return [
            $this->feedItem('kev', 'CISA KEV', $states->get('kev')),
            $this->feedItem('epss', 'EPSS', $states->get('epss')),
            $this->feedItem('oval', 'CloudLinux OVAL', $oval, $ovalStates->contains(fn (VulnerabilitySyncState $state): bool => $state->last_error !== null)),
        ];
    }

    /**
     * @return array{key:string,label:string,last_success_at:mixed,failed:bool}
     */
    private function feedItem(string $key, string $label, ?VulnerabilitySyncState $state, ?bool $failed = null): array
    {
        $failed ??= $state !== null
            && $state->last_error !== null
            && ($state->last_success_at === null || $state->last_attempt_at === null || $state->last_attempt_at->gt($state->last_success_at));

        return [
            'key' => $key,
            'label' => $label,
            'last_success_at' => $state?->last_success_at,
            'failed' => $failed,
        ];
    }
}
