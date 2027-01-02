<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KevEntry extends Model
{
    protected $primaryKey = 'cve_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'cve_id',
        'vendor_project',
        'product',
        'vulnerability_name',
        'date_added',
        'due_date',
        'known_ransomware_campaign_use',
        'required_action',
        'short_description',
        'notes',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'known_ransomware_campaign_use' => 'boolean',
            'date_added' => 'date',
            'due_date' => 'date',
            'synced_at' => 'datetime',
        ];
    }
}
