<?php

namespace App\Jobs;

use App\Models\ServerInventory;
use App\Services\Vulnerabilities\ScanRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ScanServerInventory implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 240;

    public function __construct(public string $inventoryId)
    {
    }

    public function handle(ScanRunner $runner): void
    {
        $inventory = ServerInventory::query()->find($this->inventoryId);
        if ($inventory !== null) {
            $runner->run($inventory);
        }
    }
}
