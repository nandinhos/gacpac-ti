<?php

namespace App\Models;

use App\Enums\AssetStatus;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

class MaintenanceRecord extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'maintenance_records';

    protected $fillable = [
        'asset_id',
        'type',
        'date',
        'description',
        'performed_by',
        'cost',
        'next_maintenance_date',
        'notes',
        'is_upgrade',
        'parts_replaced',
    ];

    protected $casts = [
        'date' => 'date',
        'cost' => 'decimal:2',
        'next_maintenance_date' => 'date',
        'is_upgrade' => 'boolean',
        'annulled_at' => 'datetime',
    ];

    /** Só o upgrade é anulado, uma vez. As linhas de configuração são anuladas pelo `MaintenanceService`. */
    public function annul(User $author, string $reason): void
    {
        if (! $this->is_upgrade || $this->annulled_at) {
            throw new LogicException('Só um upgrade ainda válido pode ser anulado.');
        }

        if (trim($reason) === '') {
            throw new LogicException('A anulação exige motivo.');
        }

        $this->forceFill(['annulled_at' => now(), 'annulled_by' => $author->id, 'annulment_reason' => trim($reason)])->save();
    }

    public function save(array $options = [])
    {
        // Sem isto, desmarcar o upgrade abriria caminho para excluí-lo.
        if ($this->exists && $this->isDirty('is_upgrade')) {
            throw new LogicException('A marca de upgrade de um registro não muda.');
        }

        return parent::save($options);
    }

    public function delete()
    {
        if ($this->getRawOriginal('is_upgrade')) {
            throw new LogicException('Upgrade não é excluído: anule, informando o motivo.');
        }

        return parent::delete();
    }

    public function photos()
    {
        return $this->hasMany(AssetPhoto::class);
    }

    public function annuller()
    {
        return $this->belongsTo(User::class, 'annulled_by');
    }

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

    public function scopeUpcoming($query, $days = 30)
    {
        return $query->whereNull('annulled_at')
            // Ativo descarregado não tem mais manutenção a fazer.
            ->whereDoesntHave('asset', fn ($asset) => $asset->where('status', AssetStatus::BAIXADO))
            ->whereNotNull('next_maintenance_date')
            ->whereBetween('next_maintenance_date', [now(), now()->addDays($days)]);
    }

    public function scopeOverdue($query)
    {
        return $query->whereNull('annulled_at')
            // Ativo descarregado não tem mais manutenção a fazer.
            ->whereDoesntHave('asset', fn ($asset) => $asset->where('status', AssetStatus::BAIXADO))
            ->whereNotNull('next_maintenance_date')
            ->where('next_maintenance_date', '<', now());
    }
}
