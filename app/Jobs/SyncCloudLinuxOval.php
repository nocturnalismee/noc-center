<?php

namespace App\Jobs;

use App\Models\VulnerabilitySyncState;
use App\Services\Vulnerabilities\FeedHttp;
use App\Services\Vulnerabilities\OvalSynchronizer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SyncCloudLinuxOval implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public array $backoff = [60, 300];

    public function __construct(public int $major)
    {
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('vulnerability-oval-'.$this->major))
                ->releaseAfter(60)
                ->expireAfter(900),
        ];
    }

    public function handle(FeedHttp $http, OvalSynchronizer $synchronizer): void
    {
        $source = 'oval:cloudlinux:'.$this->major;
        $state = VulnerabilitySyncState::query()->firstOrNew(['source' => $source]);
        $state->last_attempt_at = now();
        $state->save();

        $path = tempnam(sys_get_temp_dir(), 'oval-');
        if ($path === false) {
            $this->failSync($state, new RuntimeException('Unable to create temporary OVAL file.'));

            return;
        }

        try {
            $template = (string) config(
                'vulnerabilities.oval.url_template',
                'https://errata.cloudlinux.com/oval/org.cloudlinux.clsa-%d.xml',
            );
            $url = sprintf($template, $this->major);
            $http->download(
                $url,
                $path,
                (int) config('vulnerabilities.oval.timeout', 240),
            );

            $feed = $synchronizer->import($this->major, $path);

            $state->last_success_at = now();
            $state->last_error = null;
            $state->meta = [
                'schema_version' => $feed->schema_version,
                'definition_count' => $feed->definition_count,
                'skipped_count' => $feed->skipped_count,
            ];
            $state->save();
        } catch (Throwable $exception) {
            $this->failSync($state, $exception);
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    private function failSync(VulnerabilitySyncState $state, Throwable $exception): void
    {
        $state->last_error = Str::limit($exception->getMessage(), 2000);
        $state->save();

        throw new RuntimeException(
            'CloudLinux OVAL sync failed: '.$exception->getMessage(),
            0,
            $exception,
        );
    }
}
