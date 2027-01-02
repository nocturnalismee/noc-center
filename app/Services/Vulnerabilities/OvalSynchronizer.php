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
        $parsed = $this->parser->parseFile($xmlPath);

        return DB::transaction(function () use ($major, $parsed): OvalFeed {
            $feed = OvalFeed::query()->firstOrNew([
                'family' => 'cloudlinux',
                'major' => $major,
            ]);

            $feed->fill([
                'schema_version' => $parsed['schema_version'],
                'definition_count' => $parsed['definition_count'],
                'skipped_count' => $parsed['skipped_count'],
                'skipped_reasons' => $parsed['skipped_reasons'],
                'synced_at' => now(),
                'active' => true,
            ]);
            $feed->save();

            OvalDefinition::query()->where('oval_feed_id', $feed->id)->delete();

            foreach ($parsed['definitions'] as $definition) {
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
            }

            return $feed->fresh();
        });
    }
}
