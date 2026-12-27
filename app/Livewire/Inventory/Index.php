<?php

namespace App\Livewire\Inventory;

use App\Models\InventoryRecord;
use App\Models\Sector;
use App\Services\InventoryService;
use App\Support\InputRules;
use App\Traits\IgnoresInvalidFilters;
use App\Traits\WithSorting;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use IgnoresInvalidFilters;
    use WithPagination;
    use WithSorting;

    public $search = '';

    public $status = '';

    public $sector_id = '';

    protected $queryString = [
        'search' => ['except' => ''],
        'status' => ['except' => ''],
        'sector_id' => ['except' => ''],
    ];

    protected function sortableFields(): array
    {
        return ['commission_number', 'sector_name', 'responsible_user_name', 'start_date', 'status', 'created_at'];
    }

    protected function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedSectorId()
    {
        $this->resetPage();
    }

    public $confirmingDelete = null;

    public function confirmDelete($id)
    {
        $inventory = InventoryRecord::findOrFail($id);
        $this->authorize('delete', $inventory);

        $this->confirmingDelete = $inventory->id;
        $this->dispatch('open-confirm-delete-modal');
    }

    public function delete($id)
    {
        $inventory = InventoryRecord::findOrFail($id);
        $this->authorize('delete', $inventory);

        $this->dispatch('close-confirm-delete-modal');

        if ($inventory->status === 'Concluído') {
            session()->flash('message', 'Inventários concluídos não podem ser excluídos.');

            return;
        }

        $inventory->delete();
        session()->flash('message', 'Inventário excluído com sucesso.');
    }

    public $reopenId = null;

    public $reopenJustification = '';

    public $showReopenModal = false;

    public function openReopenModal($id)
    {
        $this->reopenId = $id;
        $this->reopenJustification = '';
        $this->showReopenModal = true;
        $this->dispatch('open-confirm-reopen-modal');
    }

    public function confirmReopen()
    {
        $this->authorize('inventory.approve');

        $this->validate([
            'reopenJustification' => 'required|string|min:5|max:255',
        ]);

        $inventory = InventoryRecord::findOrFail($this->reopenId);

        app(InventoryService::class)->reopen($inventory, $this->reopenJustification);

        session()->flash('message', 'Inventário reaberto com sucesso.');

        $this->showReopenModal = false;
        $this->reopenId = null;
        $this->dispatch('close-confirm-reopen-modal');
    }

    public function mount()
    {
        $this->authorize('viewAny', InventoryRecord::class);
    }

    protected function filterRules(): array
    {
        return [
            'search' => InputRules::filterText(),
            'status' => ['nullable', Rule::in(['Em Andamento', 'Concluído', 'Reaberto'])],
            'sector_id' => ['nullable', 'integer'],
        ];
    }

    public function render()
    {
        $this->ignoreInvalidFilters();

        $query = InventoryRecord::with(['sector', 'responsibleUser'])
            ->withAggregate('sector', 'name')
            ->withAggregate('responsibleUser', 'name')
            ->when($this->search, function ($query) {
                $query->whereLike('commission_number', '%'.$this->search.'%');
            })
            ->when($this->status, function ($query) {
                $query->where('status', $this->status);
            })
            ->when($this->sector_id, function ($query) {
                $query->where('sector_id', $this->sector_id);
            });

        $inventories = $this->applySort($query)->paginate(15);

        return view('livewire.inventory.index', [
            'inventories' => $inventories,
            'sectors' => Sector::orderBy('name')->get(),
            'statuses' => ['Em Andamento', 'Concluído', 'Reaberto'],
        ])->layout('layouts.sgaiti');
    }
}
