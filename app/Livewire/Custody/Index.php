<?php

namespace App\Livewire\Custody;

use App\Models\CustodyLog;
use App\Services\CustodyService;
use App\Support\InputRules;
use App\Traits\IgnoresInvalidFilters;
use App\Traits\WithSorting;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use IgnoresInvalidFilters;
    use WithPagination;
    use WithSorting;

    #[Url(history: true)]
    public $search = '';

    #[Url(history: true)]
    public $status = ''; // 'open' or 'closed'

    public $confirmingDelete = null;

    protected function sortableFields(): array
    {
        return ['cautela_number', 'user_name', 'assets_count', 'checkout_date', 'checkin_date', 'created_at'];
    }

    protected function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedStatus()
    {
        $this->resetPage();
    }

    public function confirmDelete($id)
    {
        $this->confirmingDelete = $id;
        $this->dispatch('open-confirm-delete-modal');
    }

    // O botão da lista passa o id; o fluxo com modal usa confirmDelete()
    public function delete(CustodyService $service, ?int $id = null)
    {
        $id ??= $this->confirmingDelete;

        if ($id) {
            $custody = CustodyLog::findOrFail($id);
            $this->authorize('delete', $custody);

            // Antes da recusa: o aviso aparece na lista, não atrás da confirmação.
            $this->confirmingDelete = null;
            $this->dispatch('close-confirm-delete-modal');
            $service->delete($custody);
        }
    }

    public function cancelDelete()
    {
        $this->confirmingDelete = null;
        $this->dispatch('close-confirm-delete-modal');
    }

    public function mount()
    {
        $this->authorize('viewAny', CustodyLog::class);
    }

    protected function filterRules(): array
    {
        return [
            'search' => InputRules::filterText(),
            'status' => ['nullable', Rule::in(['open', 'closed'])],
        ];
    }

    public function render()
    {
        $this->ignoreInvalidFilters();

        return view('livewire.custody.index', [
            'custodyLogs' => $this->applySort(CustodyLog::with(['user', 'assets'])
                ->withCount(['assets' => fn ($query) => $query->where(fn ($q) => $q
                    ->whereNull('custody_assets.returned_at')
                    ->orWhereNotNull('custody_logs.checkin_date'))]) // o mesmo que listedAssets()
                ->withExists(['assets as has_returned_items' => fn ($query) => $query->withTrashed()->whereNotNull('custody_assets.returned_at')])
                ->withAggregate('user', 'name')
                ->when($this->search, function ($query) {
                    $query->whereLike('cautela_number', '%'.$this->search.'%')
                        ->orWhereHas('user', function ($q) {
                            $q->whereLike('name', '%'.$this->search.'%')
                                ->orWhereLike('military_id', '%'.$this->search.'%');
                        });
                })
                ->when($this->status === 'open', fn ($q) => $q->open())
                ->when($this->status === 'closed', fn ($q) => $q->closed())
            )->paginate(15),
        ])->layout('layouts.sgaiti');
    }
}
