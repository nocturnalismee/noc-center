<?php

namespace App\Jobs;

use App\Services\Vulnerabilities\FindingEnricher;
use App\Services\Vulnerabilities\KevFeedSynchronizer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

class SyncKevFeed implements ShouldQueue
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
            (new WithoutOverlapping('vulnerability-feed:kev'))
                ->releaseAfter(60)
                ->expireAfter(900),
        ];
    }

    public function handle(KevFeedSynchronizer $synchronizer, FindingEnricher $enricher): void
    {
        $synchronizer->sync();
        $enricher->refreshAll();
    }
}
