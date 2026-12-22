<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    /**
     * Rótulo e cor de tela por evento; o valor gravado não muda.
     */
    public const EVENTS = [
        'created' => ['Criação', 'green'],
        'updated' => ['Alteração', 'blue'],
        'deleted' => ['Exclusão', 'red'],
        'restored' => ['Restauração', 'yellow'],
    ];

    protected $fillable = [
        'user_id',
        'event',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'url',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function auditable()
    {
        return $this->morphTo();
    }
}
