<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Prova de uma correção de dado oficial: só se acrescenta.
 */
class AssetCorrection extends Model
{
    use Auditable, HasFactory;

    public const UPDATED_AT = null;

    /** Campo oficial => rótulo de tela. */
    public const LABELS = [
        'name' => 'Descrição',
        'patrimony_number' => 'BMP (patrimônio)',
        'serial_number' => 'Número de Série',
        'brand' => 'Marca',
        'model' => 'Modelo',
        'qr_code' => 'Código QR',
    ];

    protected $fillable = [
        'asset_id',
        'user_id',
        'corrected_fields',
        'justification',
        'document_path',
        'document_name',
        'document_mime',
    ];

    protected $casts = [
        'corrected_fields' => 'array',
    ];

    public function save(array $options = [])
    {
        if ($this->exists) {
            throw new LogicException('Uma correção registrada não pode ser alterada.');
        }

        return parent::save($options);
    }

    public function delete()
    {
        throw new LogicException('Uma correção registrada não pode ser excluída.');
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
