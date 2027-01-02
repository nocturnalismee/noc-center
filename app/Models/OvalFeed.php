<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OvalFeed extends Model
{
    use HasUlids;

    protected $fillable = [
        'family',
        'major',
        'schema_version',
        'definition_count',
        'skipped_count',
        'skipped_reasons',
        'synced_at',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'major' => 'integer',
            'definition_count' => 'integer',
            'skipped_count' => 'integer',
            'skipped_reasons' => 'array',
            'synced_at' => 'datetime',
            'active' => 'boolean',
        ];
    }

    public function definitions(): HasMany
    {
        return $this->hasMany(OvalDefinition::class);
    }
}
