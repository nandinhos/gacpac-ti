<?php

namespace App\Livewire\Sectors;

use App\Models\Sector;
use App\Traits\WithSorting;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;
    use WithSorting;

    public $search = '';

    public $confirmingDelete = null;

    protected function sortableFields(): array
    {
        return ['name', 'users_count', 'is_active'];
    }

    protected function defaultSort(): array
    {
        return ['name', 'asc'];
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function confirmDelete($id)
    {
        $this->confirmingDelete = $id;
        $this->dispatch('open-confirm-delete-modal');
    }

    public function delete()
    {
        if ($this->confirmingDelete) {
            $sector = Sector::findOrFail($this->confirmingDelete);
            $this->authorize('delete', $sector);
            $sector->delete();
            $this->confirmingDelete = null;
        }
        $this->dispatch('close-confirm-delete-modal');
    }

    public function cancelDelete()
    {
        $this->confirmingDelete = null;
        $this->dispatch('close-confirm-delete-modal');
    }

    public function mount()
    {
        $this->authorize('viewAny', Sector::class);
    }

    public function render()
    {
        return view('livewire.sectors.index', [
            'sectors' => $this->applySort(Sector::where(function ($query) {
                $query->whereLike('name', '%'.$this->search.'%')
                    ->orWhereLike('description', '%'.$this->search.'%');
            })
                ->withCount(['users' => function ($query) {
                    $query->where('is_active', true);
                }])
                ->with(['users' => function ($query) {
                    $query->where('is_active', true);
                }]))
                ->paginate(15),
        ])->layout('layouts.sgaiti');
    }
}
