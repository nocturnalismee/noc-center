<?php

use App\Http\Controllers\Api\IngestController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Middleware\LogIngestRequest;
use Illuminate\Support\Facades\Route;

Route::post('/v1/ingest', IngestController::class)
    ->middleware([LogIngestRequest::class, 'ingest.size', 'ingest.rate', 'ingest.auth', 'ingest.throttle'])
    ->name('ingest');

Route::post('/v1/inventory', InventoryController::class)
    ->middleware([LogIngestRequest::class, 'inventory.size', 'ingest.rate', 'ingest.auth', 'inventory.throttle'])
    ->name('inventory');
