<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerPackage extends Model
{
    use HasUlids;

    protected $fillable = [
        'server_inventory_id',
        'name',
        'version',
        'arch',
        'source_name',
        'source_version',
    ];

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(ServerInventory::class, 'server_inventory_id');
    }
}
