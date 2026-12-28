<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class UncataloguedItem extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'uncatalogued_items';

    protected $fillable = [
        'inventory_id',
        'description',
        'location',
        'found_date',
        'created_by_user_id',
    ];

    protected $casts = [
        'found_date' => 'date',
    ];

    public function inventory()
    {
        return $this->belongsTo(InventoryRecord::class, 'inventory_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
