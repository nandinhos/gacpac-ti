<?php

namespace App\Models;

use App\Enums\ConfigurationComponent;
use App\Enums\ConfigurationSource;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Histórico da configuração real: só se acrescenta. A única mudança possível numa linha é
 * anulá-la, uma vez, por `annul`.
 */
class AssetConfigurationChange extends Model
{
    use Auditable, HasFactory;

    public const UPDATED_AT = null;

    private bool $annulling = false;

    protected $fillable = [
        'asset_id',
        'component',
        'value',
        'source',
        'date',
        'user_id',
        'maintenance_record_id',
    ];

    protected $casts = [
        'component' => ConfigurationComponent::class,
        'source' => ConfigurationSource::class,
        'date' => 'date',
        'annulled_at' => 'datetime',
    ];

    public function annul(User $author, string $reason): void
    {
        if ($this->annulled_at) {
            throw new LogicException('Este registro de configuração já foi anulado.');
        }

        if (trim($reason) === '') {
            throw new LogicException('A anulação exige motivo.');
        }

        // Alteração pendente em outro campo pegaria carona na anulação.
        if ($this->isDirty()) {
            throw new LogicException('Um registro de configuração não pode ser alterado.');
        }

        $this->forceFill(['annulled_at' => now(), 'annulled_by' => $author->id, 'annulment_reason' => trim($reason)]);
        $this->annulling = true;

        try {
            $this->save();
        } finally {
            $this->annulling = false;
        }
    }

    public function save(array $options = [])
    {
        if ($this->exists && ! $this->annulling) {
            throw new LogicException('Um registro de configuração não pode ser alterado.');
        }

        return parent::save($options);
    }

    public function delete()
    {
        throw new LogicException('Um registro de configuração não pode ser excluído.');
    }

    public function asset()
    {
        return $this->belongsTo(Asset::class)->withTrashed();
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** As fotos do que foi encontrado ficam na primeira linha do levantamento (`survey_change_id` das demais). */
    public function photos()
    {
        return $this->hasMany(AssetPhoto::class);
    }

    public function annuller()
    {
        return $this->belongsTo(User::class, 'annulled_by');
    }
}
