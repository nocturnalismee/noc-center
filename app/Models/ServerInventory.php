<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServerInventory extends Model
{
    use HasUlids;

    protected $fillable = [
        'server_id',
        'hash',
        'os_id',
        'os_id_like',
        'os_version',
        'os_codename',
        'os_pretty_name',
        'arch',
        'package_manager',
        'ecosystem',
        'coverage',
        'coverage_reason',
        'package_count',
        'collected_at',
        'received_at',
        'scan_status',
        'scan_error',
        'scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'package_count' => 'integer',
            'collected_at' => 'datetime',
            'received_at' => 'datetime',
            'scanned_at' => 'datetime',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(ServerPackage::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(VulnerabilityFinding::class);
    }
}
