<?php

namespace App\Services\Vulnerabilities;

use App\Models\OvalDefinition;
use App\Models\OvalFeed;
use Illuminate\Support\Facades\DB;

class OvalSynchronizer
{
    public function __construct(private OvalParser $parser)
    {
    }

    public function import(int $major, string $xmlPath): OvalFeed
    {
        return DB::transaction(function () use ($major, $xmlPath): OvalFeed {
            $feed = OvalFeed::query()->firstOrNew([
                'family' => 'cloudlinux',
                'major' => $major,
            ]);

            $feed->fill([
                'synced_at' => now(),
                'active' => true,
            ]);
            $feed->save();

            OvalDefinition::query()->where('oval_feed_id', $feed->id)->delete();

            $summary = $this->parser->parseFileStreaming(
                $xmlPath,
                function (array $definition) use ($feed): void {
                    OvalDefinition::query()->create([
                        'oval_feed_id' => $feed->id,
                        'definition_id' => $definition['definition_id'],
                        'advisory_id' => $definition['advisory_id'],
                        'title' => $definition['title'],
                        'description' => $definition['description'],
                        'severity' => $definition['severity'],
                        'cvss_score' => $definition['cvss_score'],
                        'cve_ids' => $definition['cve_ids'],
                        'references' => $definition['references'],
                        'criteria' => $definition['criteria'],
                        'skipped' => $definition['skipped'],
                        'skip_reason' => $definition['skip_reason'],
                    ]);
                },
            );

            $feed->fill([
                'schema_version' => $summary['schema_version'],
                'definition_count' => $summary['definition_count'],
                'skipped_count' => $summary['skipped_count'],
                'skipped_reasons' => $summary['skipped_reasons'],
                'synced_at' => now(),
                'active' => true,
            ]);
            $feed->save();

            return $feed->fresh();
        });
    }
}
