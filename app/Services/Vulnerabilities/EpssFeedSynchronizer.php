<?php

namespace App\Services\Vulnerabilities;

use App\Models\EpssScore;
use App\Models\OvalDefinition;
use App\Models\VulnerabilityAdvisory;
use App\Models\VulnerabilityAdvisoryCve;
use App\Models\VulnerabilityFinding;
use App\Models\VulnerabilitySyncState;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class EpssFeedSynchronizer
{
    public function __construct(private readonly FeedHttp $http)
    {
    }

    public function sync(): int
    {
        $state = VulnerabilitySyncState::query()->firstOrNew(['source' => 'epss']);
        $state->last_attempt_at = now();
        $state->save();

        try {
            $body = $this->http->get((string) config('vulnerabilities.feeds.epss_url'));

            if ($body === '') {
                throw new RuntimeException('EPSS feed is empty');
            }

            $stream = fopen('php://temp', 'r+');

            if ($stream === false) {
                throw new RuntimeException('Unable to buffer EPSS feed');
            }

            try {
                fwrite($stream, $body);
                unset($body);
                rewind($stream);

                $comment = fgets($stream);

                if ($comment === false || ! str_starts_with(trim($comment), '#')) {
                    throw new RuntimeException('EPSS feed is missing its metadata comment');
                }

                $comment = trim($comment);

                if (preg_match('/model_version[=:]([^,]+)/i', $comment, $modelMatch) !== 1
                    || preg_match('/score_date[=:]([^,]+)/i', $comment, $dateMatch) !== 1) {
                    throw new RuntimeException('EPSS feed metadata is incomplete');
                }

                $modelVersion = trim($modelMatch[1]);
                $scoreDate = Carbon::parse(trim($dateMatch[1]))->toDateString();

                do {
                    $headerLine = fgets($stream);
                } while ($headerLine !== false && (trim($headerLine) === '' || str_starts_with(trim($headerLine), '#')));

                if ($headerLine === false) {
                    throw new RuntimeException('EPSS feed is missing its header');
                }

                $header = array_map(
                    static fn (string $column): string => strtolower(trim($column, " \t\r\n\xEF\xBB\xBF")),
                    str_getcsv(trim($headerLine)),
                );

                if (! in_array('cve', $header, true)
                    || ! in_array('epss', $header, true)
                    || ! in_array('percentile', $header, true)) {
                    throw new RuntimeException('EPSS feed header is invalid');
                }

                $cveIndex = array_search('cve', $header, true);
                $scoreIndex = array_search('epss', $header, true);
                $percentileIndex = array_search('percentile', $header, true);

                $relevant = [];

                foreach (VulnerabilityAdvisoryCve::query()->pluck('cve_id') as $cve) {
                    if (is_string($cve) && $cve !== '') {
                        $relevant[strtoupper($cve)] = true;
                    }
                }

                foreach (VulnerabilityAdvisory::query()->get(['cve_ids']) as $advisory) {
                    foreach ($advisory->cve_ids ?? [] as $cve) {
                        if (is_string($cve) && $cve !== '') {
                            $relevant[strtoupper($cve)] = true;
                        }
                    }
                }

                foreach (OvalDefinition::query()->get(['cve_ids']) as $definition) {
                    foreach ($definition->cve_ids ?? [] as $cve) {
                        if (is_string($cve) && $cve !== '') {
                            $relevant[strtoupper($cve)] = true;
                        }
                    }
                }

                foreach (VulnerabilityFinding::query()->get(['cve_ids']) as $finding) {
                    foreach ($finding->cve_ids ?? [] as $cve) {
                        if (is_string($cve) && $cve !== '') {
                            $relevant[strtoupper($cve)] = true;
                        }
                    }
                }

                $now = now();
                $rows = [];

                while (($line = fgets($stream)) !== false) {
                    $line = trim($line);

                    if ($line === '') {
                        continue;
                    }

                    $columns = str_getcsv($line);

                    if (count($columns) < 3) {
                        throw new RuntimeException('EPSS feed contains a malformed row');
                    }

                    $cve = strtoupper(trim((string) ($columns[$cveIndex] ?? '')));

                    if ($cve === '' || ! preg_match('/^CVE-\d{4}-\d{4,}$/i', $cve)) {
                        throw new RuntimeException('EPSS feed contains an invalid CVE identifier');
                    }

                    if (! isset($relevant[$cve])) {
                        continue;
                    }

                    $score = trim((string) ($columns[$scoreIndex] ?? ''));
                    $percentile = trim((string) ($columns[$percentileIndex] ?? ''));

                    if (! is_numeric($score) || ! is_numeric($percentile)) {
                        throw new RuntimeException('EPSS feed contains a non-numeric score');
                    }

                    $scoreValue = (float) $score;
                    $percentileValue = (float) $percentile;

                    if ($scoreValue < 0 || $scoreValue > 1 || $percentileValue < 0 || $percentileValue > 1) {
                        throw new RuntimeException('EPSS feed contains a score out of range');
                    }

                    $rows[$cve] = [
                        'cve_id' => $cve,
                        'score' => $scoreValue,
                        'percentile' => $percentileValue,
                        'score_date' => $scoreDate,
                        'model_version' => $modelVersion,
                        'synced_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            } finally {
                fclose($stream);
            }

            $rows = array_values($rows);

            DB::transaction(function () use ($rows): void {
                EpssScore::query()->delete();

                foreach (array_chunk($rows, 500) as $chunk) {
                    EpssScore::query()->insert($chunk);
                }
            });

            $state->last_success_at = now();
            $state->last_error = null;
            $state->meta = [
                'count' => count($rows),
                'model_version' => $modelVersion,
                'score_date' => $scoreDate,
            ];
            $state->save();

            return count($rows);
        } catch (Throwable $exception) {
            $state->last_error = $exception->getMessage();
            $state->save();

            if ($exception instanceof RuntimeException) {
                throw $exception;
            }

            throw new RuntimeException('EPSS feed sync failed: '.$exception->getMessage(), 0, $exception);
        }
    }
}
