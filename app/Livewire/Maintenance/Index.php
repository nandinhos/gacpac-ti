<?php

namespace App\Livewire\Maintenance;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\MaintenanceRecord;
use App\Services\MaintenanceService;
use App\Support\InputRules;
use App\Traits\IgnoresInvalidFilters;
use Livewire\Attributes\Layout;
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

    public function confirmDelete($id)
    {
        $record = MaintenanceRecord::where('asset_id', $this->asset->id)->findOrFail($id);
        $this->authorize('delete', $record);

        $this->confirmingDelete = $record->id;
        $this->dispatch('open-confirm-delete-maintenance');
    }

    public function delete($id)
    {
        $record = MaintenanceRecord::where('asset_id', $this->asset->id)->findOrFail($id);
        $this->authorize('delete', $record);
        $record->delete();
        $this->dispatch('close-confirm-delete-maintenance');
        session()->flash('message', 'Registro de manutenção excluído com sucesso.');
    }

    public function conclude(MaintenanceService $service)
    {
        $this->authorize('maintenance.edit');
        $this->dispatch('close-confirm-conclude-maintenance');

        $service->conclude($this->asset);
        $this->asset->refresh();

        // A tela de edição do ativo, quando esta lista está dentro dela, precisa do novo status.
        $this->dispatch('maintenance-concluded');
        session()->flash('concluded', 'Manutenção concluída. O ativo está disponível.');
    }

    protected function filterRules(): array
    {
        return [
            'search' => InputRules::filterText(),
            'typeFilter' => InputRules::filterText(),
        ];
    }

    public function render()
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
        $totalCost = (clone $query)->sum('cost');
        $records = $query->orderByDesc('date')->orderByDesc('id')->paginate(15);

        return view('livewire.maintenance.index', [
            'records' => $records,
            'totalCost' => $totalCost,
            'canConclude' => $this->asset->status === AssetStatus::MANUTENCAO && auth()->user()->can('maintenance.edit'),
        ]);
    }
}
