<?php

namespace App\Services\Vulnerabilities;

use App\Models\KevEntry;
use App\Models\VulnerabilitySyncState;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class KevFeedSynchronizer
{
    public function __construct(private readonly FeedHttp $http)
    {
    }

    public function sync(): int
    {
        $state = VulnerabilitySyncState::query()->firstOrNew(['source' => 'kev']);
        $state->last_attempt_at = now();
        $state->save();

        try {
            $body = $this->http->get((string) config('vulnerabilities.feeds.kev_url'));
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

            if (! is_array($data) || ! isset($data['vulnerabilities']) || ! is_array($data['vulnerabilities'])) {
                throw new RuntimeException('KEV feed is missing the vulnerabilities list');
            }

            $now = now();
            $rows = [];

            foreach ($data['vulnerabilities'] as $item) {
                if (! is_array($item)) {
                    throw new RuntimeException('KEV feed contains a malformed entry');
                }

                $cve = $item['cveID'] ?? null;

                if (! is_string($cve) || ! preg_match('/^CVE-\d{4}-\d{4,}$/i', $cve)) {
                    throw new RuntimeException('KEV feed contains an invalid CVE identifier');
                }

                $rows[] = [
                    'cve_id' => strtoupper($cve),
                    'vendor_project' => $this->nullableString($item['vendorProject'] ?? null),
                    'product' => $this->nullableString($item['product'] ?? null),
                    'vulnerability_name' => $this->nullableString($item['vulnerabilityName'] ?? null),
                    'date_added' => $this->date($item['dateAdded'] ?? null),
                    'due_date' => $this->date($item['dueDate'] ?? null),
                    'known_ransomware_campaign_use' => strtolower((string) ($item['knownRansomwareCampaignUse'] ?? '')) === 'known',
                    'required_action' => $this->nullableString($item['requiredAction'] ?? null),
                    'short_description' => $this->nullableString($item['shortDescription'] ?? null),
                    'notes' => $this->nullableString($item['notes'] ?? null),
                    'synced_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::transaction(function () use ($rows): void {
                KevEntry::query()->delete();

                foreach (array_chunk($rows, 500) as $chunk) {
                    KevEntry::query()->insert($chunk);
                }
            });

            $state->last_success_at = now();
            $state->last_error = null;
            $state->meta = [
                'count' => count($rows),
                'catalog_version' => is_string($data['catalogVersion'] ?? null) ? $data['catalogVersion'] : null,
                'date_released' => is_string($data['dateReleased'] ?? null) ? $data['dateReleased'] : null,
            ];
            $state->save();

            return count($rows);
        } catch (Throwable $exception) {
            $state->last_error = $exception->getMessage();
            $state->save();

            if ($exception instanceof RuntimeException) {
                throw $exception;
            }

            throw new RuntimeException('KEV feed sync failed: '.$exception->getMessage(), 0, $exception);
        }
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
