<?php

namespace App\Http\Middleware;

use App\Http\Middleware\Concerns\RejectsIngestRequests;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInventoryBodySize
{
    use RejectsIngestRequests;

    public function handle(Request $request, Closure $next): Response
    {
        $maxBytes = (int) config('vulnerabilities.inventory.max_bytes');

        $contentLength = $request->headers->get('Content-Length');

        if ($contentLength !== null && (int) $contentLength > $maxBytes) {
            return $this->payloadTooLarge();
        }

        $content = $request->getContent();

        if (strlen($content) > $maxBytes) {
            return $this->payloadTooLarge();
        }

        if ($content !== '' && ! $this->isJson($request->headers->get('Content-Type'))) {
            return $this->reject('unsupported_media_type', 415);
        }

        return $next($request);
    }

    private function payloadTooLarge(): Response
    {
        return $this->reject('payload_too_large', 413);
    }

    private function isJson(?string $contentType): bool
    {
        if ($contentType === null) {
            return false;
        }

        $type = strtolower(trim($contentType));

        return preg_match('/^application\/json(?:\s*;|$)/', $type) === 1;
    }
}
