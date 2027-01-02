<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OsvQueryCache extends Model
{
    protected $table = 'osv_query_cache';

    protected $fillable = [
        'ecosystem',
        'package_name',
        'version',
        'vuln_ids',
        'result',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'vuln_ids' => 'array',
            'result' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
