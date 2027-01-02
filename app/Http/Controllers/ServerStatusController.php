<?php

namespace App\Http\Controllers;

use App\Models\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ServerStatusController extends Controller
{
    /**
     * Lightweight first-sample probe for the token reveal checklist. Exposes
     * only whether a sample has arrived and its timestamp — never token data.
     */
    public function __invoke(Server $server): JsonResponse
    {
        Gate::authorize('view', $server);

        return response()->json([
            'has_sample' => $server->last_sample_at !== null,
            'last_sample_at' => $server->last_sample_at?->utc()->toIso8601String(),
        ])->header('Cache-Control', 'no-store, private');
    }
}
