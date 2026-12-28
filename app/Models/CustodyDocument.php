<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Papel assinado e digitalizado: termo da cautela ou comprovante de devolução. Trocar ou remover
 * não apaga o arquivo.
 */
class CustodyDocument extends Model
{
    use Auditable, NeverDeleted;

    public $timestamps = false;

    protected $fillable = [
        'custody_log_id', 'custody_return_id', 'path', 'sha256', 'asset_ids', 'justification',
        'uploaded_by', 'uploaded_at', 'removed_at', 'removed_by', 'removal_reason',
    ];

    protected $casts = [
        'asset_ids' => 'array',
        'uploaded_at' => 'datetime',
        'removed_at' => 'datetime',
    ];

    /** Nulo quando não há o que comparar: o arquivo é anterior ao registro do SHA-256. */
    public function isIntact(): ?bool
    {
        return $this->sha256 === null ? null : hash_equals($this->sha256, self::fingerprint($this->path));
    }

    public static function fingerprint(string $path): string
    {
        $disk = Storage::disk('local');

        return $disk->exists($path) ? hash_file('sha256', $disk->path($path)) : '';
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function remover()
    {
        return $this->belongsTo(User::class, 'removed_by');
    }
}
