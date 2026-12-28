<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryAsset extends Model
{
    use Auditable, SoftDeletes;

    protected $table = 'inventory_assets';

    protected $fillable = [
        'inventory_id',
        'asset_id',
        'observation',
    ];

    public function inventory()
    {
        return $this->belongsTo(InventoryRecord::class, 'inventory_id');
    }

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }
}
