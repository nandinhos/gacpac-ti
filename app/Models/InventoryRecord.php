<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryRecord extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'inventory_records';

    protected $fillable = [
        'commission_number',
        'start_date',
        'end_date',
        'sector_id',
        'responsible_user_id',
        'status',
        'notes',
        'is_commission',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_commission' => 'boolean',
    ];

    protected $appends = ['found_items', 'uncatalogued_items', 'pending_items', 'summary'];

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }

    public function responsibleUser()
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function inventoryAssets()
    {
        return $this->hasMany(InventoryAsset::class, 'inventory_id');
    }

    public function assets()
    {
        return $this->belongsToMany(Asset::class, 'inventory_assets', 'inventory_id', 'asset_id')->wherePivotNull('deleted_at');
    }

    public function uncataloguedItems()
    {
        return $this->hasMany(UncataloguedItem::class, 'inventory_id');
    }

    // Compatibilidade com frontend
    public function getFoundItemsAttribute()
    {
        return $this->inventoryAssets()->with('asset')->get()->map(function ($inventoryAsset) {
            $asset = $inventoryAsset->asset;
            if ($asset) {
                $asset->observation = $inventoryAsset->observation;

                return $asset;
            }

            return null;
        })->filter()->values();
    }

    // Atributo para itens não catalogados - retornar objetos completos
    public function getUncataloguedItemsAttribute()
    {
        return $this->uncataloguedItems()->with('createdBy')->get()->map(function ($item) {
            return [
                'id' => $item->id,
                'description' => $item->description,
                'created_at' => $item->created_at,
                'created_by_user_id' => $item->created_by_user_id,
                'creator_name' => $item->createdBy->name ?? 'Unknown',
            ];
        })->values();
    }

    /**
     * O que falta conferir: ativos do setor (ou todos) fora dos encontrados. Inventário aberto só cobra o
     * que está na carga. No concluído, o que foi descarregado depois continua como não encontrado.
     */
    public function pendingAssets(): Collection
    {
        $done = $this->status === 'Concluído' && $this->end_date;

        $pending = Asset::query()
            ->when(! $done, fn ($query) => $query->inCharge())
            ->when($this->sector_id, fn ($query, $sectorId) => $query->where('sector_id', $sectorId))
            ->whereNotIn('id', $this->inventoryAssets()->select('asset_id'))
            ->get();

        $discharged = $pending->filter->isDischarged();

        if ($discharged->isEmpty()) {
            return $pending;
        }

        // A conclusão guarda só o dia: descarga do mesmo dia fica na lista, que é o lado seguro.
        $before = AssetDischarge::whereIn('asset_id', $discharged->modelKeys())
            ->where('created_at', '<', $this->end_date->startOfDay())
            ->pluck('asset_id');

        return $pending->except($before->all())->values();
    }

    public function getPendingItemsAttribute()
    {
        return $this->pendingAssets();
    }

    // Resumo do inventário
    public function getSummaryAttribute()
    {
        $foundCount = $this->inventoryAssets()->count();
        $uncataloguedCount = $this->uncataloguedItems()->count();

        // Contado direto: um item conferido pode ter mudado de setor ou sido descarregado depois.
        $pendingCount = $this->pending_items->count();

        return [
            'total' => $foundCount + $pendingCount,
            'found' => $foundCount,
            'pending' => $pendingCount,
            'uncatalogued' => $uncataloguedCount,
        ];
    }

    public function reopenHistory()
    {
        return $this->hasMany(ReopenHistory::class, 'inventory_id');
    }

    public function commissionMembers()
    {
        return $this->belongsToMany(User::class, 'inventory_commission_members', 'inventory_record_id', 'military_user_id');
    }
}
