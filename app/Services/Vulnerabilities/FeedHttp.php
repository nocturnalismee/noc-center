<?php

namespace App\Services\Vulnerabilities;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Small HTTP wrapper for the vulnerability intelligence feeds. Responses that
 * are gzip-compressed either as a file or via Content-Encoding are returned as
 * plain text so the synchronizers only deal with CSV/JSON.
 */
class FeedHttp
{
    public function get(string $url): string
    {
        $response = Http::timeout(90)
            ->connectTimeout(15)
            ->accept('*/*')
            ->withUserAgent('noc-center vulnerability feed sync')
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException('Feed request failed with HTTP '.$response->status());
        }

        $body = $response->body();

        if ($body !== '' && str_starts_with($body, "\x1f\x8b")) {
            $decoded = @gzdecode($body);

            if ($decoded === false) {
                throw new RuntimeException('Feed response contains invalid gzip data');
            }

            $body = $decoded;
        }

        return $body;
    }

    public function download(string $url, string $destination, int $timeout = 240): void
    {
        $response = Http::timeout($timeout)
            ->connectTimeout(15)
            ->accept('*/*')
            ->withUserAgent('noc-center vulnerability feed sync')
            ->sink($destination)
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException('Feed request failed with HTTP '.$response->status());
        }
    }
}
