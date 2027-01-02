<?php

namespace App\Jobs;

use App\Services\Vulnerabilities\EpssFeedSynchronizer;
use App\Services\Vulnerabilities\FindingEnricher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

class SyncEpssScores implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('vulnerability-feed:epss'))
                ->releaseAfter(60)
                ->expireAfter(900),
        ];
    }

    public function handle(EpssFeedSynchronizer $synchronizer, FindingEnricher $enricher): void
    {
        $synchronizer->sync();
        $enricher->refreshAll();
    }
}
