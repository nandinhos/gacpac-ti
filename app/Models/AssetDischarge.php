<?php

namespace App\Models;

use App\Enums\DischargeReason;
use App\Traits\Auditable;
use App\Traits\NeverDeleted;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Prova de que o ativo saiu da carga: só se acrescenta.
 */
class AssetDischarge extends Model
{
    use Auditable, HasFactory, NeverDeleted;

    public const UPDATED_AT = null;

    protected $fillable = [
        'asset_id',
        'user_id',
        'reason',
        'justification',
        'document_path',
        'document_name',
        'document_mime',
        'sha256',
    ];

    protected $casts = [
        'reason' => DischargeReason::class,
    ];

    public function save(array $options = [])
    {
        if ($this->exists) {
            throw new LogicException('Uma descarga registrada não pode ser alterada.');
        }

        return parent::save($options);
    }

    public function isIntact(): bool
    {
        return hash_equals($this->sha256, CustodyDocument::fingerprint($this->document_path));
    }

    public function asset()
    {
        return $this->belongsTo(Asset::class)->withTrashed();
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
