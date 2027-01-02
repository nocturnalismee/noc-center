<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * A small, real readiness probe for the guest layout footer. It verifies the
 * two stores the console depends on instead of printing a fixed green badge.
 */
class SystemHealth
{
    /**
     * @return array{state: 'online'|'warning'|'critical', label: string, checked_at: CarbonImmutable}
     */
    public function check(): array
    {
        $checkedAt = CarbonImmutable::now('Asia/Jakarta');

        $database = $this->probe(static function (): bool {
            DB::select('select 1');

            return true;
        });

        $cache = $this->probe(static function (): bool {
            Cache::put('health.probe', 'ok', 5);

            return Cache::get('health.probe') === 'ok';
        });

        if ($database && $cache) {
            return [
                'state' => 'online',
                'label' => 'All systems operational',
                'checked_at' => $checkedAt,
            ];
        }

        if ($database || $cache) {
            return [
                'state' => 'warning',
                'label' => 'Service degraded',
                'checked_at' => $checkedAt,
            ];
        }

        return [
            'state' => 'critical',
            'label' => 'Service unavailable',
            'checked_at' => $checkedAt,
        ];
    }

    private function probe(callable $check): bool
    {
        try {
            return (bool) $check();
        } catch (Throwable) {
            return false;
        }
    }
}
