<?php

namespace App\Models;

use App\Enums\PhotoMoment;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * A foto comum do ativo é excluída à vontade. A de evidência (com momento) não é excluída nem
 * trocada: a única mudança que prova algo é anulá-la, uma vez, por `annul`.
 */
class AssetPhoto extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    /** O que faz a prova. Legenda e foto principal continuam livres. */
    private const EVIDENCE_FIELDS = ['asset_id', 'url', 'uploaded_at', 'mime_type', 'file_size', 'moment', 'user_id', 'maintenance_record_id', 'asset_configuration_change_id'];

    private const ANNULMENT_FIELDS = ['annulled_at', 'annulled_by', 'annulment_reason'];

    private bool $annulling = false;

    protected $table = 'asset_photos';

    protected $fillable = [
        'asset_id',
        'url',
        'caption',
        'uploaded_at',
        'mime_type',
        'is_primary',
        'file_size',
        'moment',
        'user_id',
        'maintenance_record_id',
        'asset_configuration_change_id',
    ];

    protected $casts = [
        'uploaded_at' => 'datetime',
        'is_primary' => 'boolean',
        'moment' => PhotoMoment::class,
        'annulled_at' => 'datetime',
    ];

    public function isEvidence(): bool
    {
        return $this->getRawOriginal('moment') !== null;
    }

    public function annul(User $author, string $reason): void
    {
        if (! $this->isEvidence() || $this->getRawOriginal('annulled_at') !== null) {
            throw new LogicException('Só uma foto de evidência ainda válida pode ser anulada.');
        }

        if (trim($reason) === '') {
            throw new LogicException('A anulação exige motivo.');
        }

        $this->forceFill(['annulled_at' => now(), 'annulled_by' => $author->id, 'annulment_reason' => trim($reason), 'is_primary' => false]);
        $this->annulling = true;

        try {
            $this->save();
        } finally {
            $this->annulling = false;
        }
    }

    public function save(array $options = [])
    {
        if ($this->exists && ($this->isEvidence() ? $this->isDirty(self::EVIDENCE_FIELDS) : $this->isDirty('moment'))) {
            throw new LogicException('Uma foto de evidência não pode ser trocada.');
        }

        if ($this->exists && ! $this->annulling && $this->isDirty(self::ANNULMENT_FIELDS)) {
            throw new LogicException('A foto só é anulada por `annul`, uma vez.');
        }

        return parent::save($options);
    }

    public function delete()
    {
        if ($this->isEvidence()) {
            throw new LogicException('Foto de evidência não é excluída: anule, informando o motivo.');
        }

        return parent::delete();
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function annuller()
    {
        return $this->belongsTo(User::class, 'annulled_by');
    }

    public function maintenanceRecord()
    {
        return $this->belongsTo(MaintenanceRecord::class);
    }

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

    public function scopePrimary($query)
    {
        return $query->where('is_primary', true);
    }

    public function getStorageUrlAttribute(): string
    {
        return route('asset-photos.show', $this);
    }
}
