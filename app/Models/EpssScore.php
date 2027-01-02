<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EpssScore extends Model
{
    protected $primaryKey = 'cve_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'cve_id',
        'score',
        'percentile',
        'score_date',
        'model_version',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'float',
            'percentile' => 'float',
            'score_date' => 'date',
            'synced_at' => 'datetime',
        ];
    }
}
