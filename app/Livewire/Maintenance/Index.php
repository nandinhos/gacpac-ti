<?php

namespace App\Livewire\Maintenance;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\MaintenanceRecord;
use App\Services\AssetConfigurationService;
use App\Services\MaintenanceService;
use App\Support\InputRules;
use App\Traits\IgnoresInvalidFilters;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.sgaiti')]
class Index extends Component
{
    use IgnoresInvalidFilters;
    use WithPagination;

    public Asset $asset;

    public bool $isEmbedded = false;

    public $search = '';

    public $typeFilter = '';

    protected $queryString = [
        'search' => ['except' => ''],
        'typeFilter' => ['except' => ''],
    ];

    public function mount(Asset $asset, bool $isEmbedded = false)
    {
        $this->authorize('viewAny', MaintenanceRecord::class);

        $this->asset = $asset;
        $this->isEmbedded = $isEmbedded;
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedTypeFilter()
    {
        $this->resetPage();
    }

    public $confirmingDelete = null;

    #[Locked]
    public ?int $annullingId = null;

    public string $reason = '';

    /** Cautela que devolveu o ativo para esta manutenção: ao concluir, a nova parte dela. */
    #[Locked]
    public ?int $previousCustodyId = null;

    public function confirmDelete($id)
    {
        $record = MaintenanceRecord::where('asset_id', $this->asset->id)->findOrFail($id);
        $this->authorize('delete', $record);

        $this->confirmingDelete = $record->id;
        $this->dispatch('open-confirm-delete-maintenance');
    }

    public function delete($id, MaintenanceService $service)
    {
        $record = MaintenanceRecord::where('asset_id', $this->asset->id)->findOrFail($id);
        $this->authorize('delete', $record);
        // Antes da recusa: o aviso aparece na lista, não atrás da confirmação.
        $this->dispatch('close-confirm-delete-maintenance');
        $service->delete($record);
        session()->flash('message', 'Registro de manutenção excluído com sucesso.');
    }

    public function confirmAnnul($id)
    {
        $record = MaintenanceRecord::where('asset_id', $this->asset->id)->findOrFail((int) $id);
        $this->authorize('annul', $record);

        $this->annullingId = $record->id;
        $this->reset('reason');
        $this->resetValidation();
        $this->dispatch('open-confirm-annul-upgrade');
    }

    public function annul(MaintenanceService $service)
    {
        $record = MaintenanceRecord::where('asset_id', $this->asset->id)->findOrFail((int) $this->annullingId);
        $this->authorize('annul', $record);

        $this->resetValidation();
        $service->annul($record, auth()->user(), $this->reason);

        $this->reset('annullingId', 'reason');
        $this->asset->refresh();
        $this->dispatch('close-confirm-annul-upgrade');
        // O selo "Modificado" da ficha muda junto.
        $this->dispatch('configuration-changed');
        session()->flash('concluded', 'Upgrade anulado. A configuração atual foi recalculada.');
    }

    public function conclude(MaintenanceService $service)
    {
        $this->authorize('maintenance.edit');
        $this->dispatch('close-confirm-conclude-maintenance');

        $service->conclude($this->asset);
        $this->asset->refresh();
        $this->previousCustodyId = $this->custodyReturnedForMaintenance()?->id;

        // A tela de edição do ativo, quando esta lista está dentro dela, precisa do novo status.
        $this->dispatch('maintenance-concluded');
        session()->flash('concluded', 'Manutenção concluída. O ativo está disponível.');
    }

    /**
     * A última devolução só conta se o ativo foi devolvido pouco antes do registro: devolução antiga não pede outra.
     */
    private function custodyReturnedForMaintenance(): ?CustodyLog
    {
        $record = MaintenanceRecord::where('asset_id', $this->asset->id)->latest('id')->first();
        $custody = $this->asset->custodyLogs()
            ->orderByRaw('coalesce(custody_assets.returned_at, custody_logs.checkin_date) desc nulls last')
            ->latest('custody_logs.id')
            ->first();

        // Cautela anterior à devolução por item só tem a data da baixa.
        $returnedAt = $custody?->pivot->returned_at ? Carbon::parse($custody->pivot->returned_at) : $custody?->checkin_date;

        return $record && $returnedAt?->between($record->created_at->subDay(), $record->created_at) ? $custody : null;
    }

    protected function filterRules(): array
    {
        return [
            'search' => InputRules::filterText(),
            'typeFilter' => InputRules::filterText(),
        ];
    }

    public function render(AssetConfigurationService $configurations)
    {
        $this->ignoreInvalidFilters();

        $query = MaintenanceRecord::where('asset_id', $this->asset->id);

        if ($this->search) {
            $query->where(function ($q) {
                $q->whereLike('description', '%'.$this->search.'%')
                    ->orWhereLike('performed_by', '%'.$this->search.'%')
                    ->orWhereLike('notes', '%'.$this->search.'%');
            });
        }

        if ($this->typeFilter) {
            $query->where('type', $this->typeFilter);
        }

        // Antes de paginar: paginate() deixa limit e offset na consulta, e a soma viria zerada
        $totalCost = (clone $query)->whereNull('annulled_at')->sum('cost');
        $records = $query->with(['annuller', 'photos.author'])->orderByDesc('date')->orderByDesc('id')->paginate(15);

        return view('livewire.maintenance.index', [
            'records' => $records,
            'evidence' => $records->getCollection()->flatMap->photos->sortBy('id')->values(),
            'upgradeLines' => $configurations->upgradeLines($this->asset),
            'totalCost' => $totalCost,
            'canConclude' => $this->asset->status === AssetStatus::MANUTENCAO && auth()->user()->can('maintenance.edit'),
        ]);
    }
}
