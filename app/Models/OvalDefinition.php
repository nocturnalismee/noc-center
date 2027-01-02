<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvalDefinition extends Model
{
    use HasUlids;

    protected $fillable = [
        'oval_feed_id',
        'definition_id',
        'advisory_id',
        'title',
        'description',
        'severity',
        'cvss_score',
        'cve_ids',
        'references',
        'criteria',
        'skipped',
        'skip_reason',
    ];

    protected function casts(): array
    {
        return [
            'cvss_score' => 'float',
            'cve_ids' => 'array',
            'references' => 'array',
            'criteria' => 'array',
            'skipped' => 'boolean',
        ];
    }

    public function feed(): BelongsTo
    {
        return $this->belongsTo(OvalFeed::class, 'oval_feed_id');
    }
}
