<?php

namespace App\Livewire\Custody;

use App\Models\CustodyLog;
use App\Services\CustodyService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(history: true)]
    public $search = '';

    #[Url(history: true)]
    public $status = ''; // 'open' or 'closed'

    public $confirmingDelete = null;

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

            $service->delete($custody);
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
        $this->authorize('viewAny', CustodyLog::class);
    }

    public function render()
    {
        return view('livewire.custody.index', [
            'custodyLogs' => CustodyLog::with(['user', 'assets'])
                ->when($this->search, function ($query) {
                    $query->where('cautela_number', 'like', '%'.$this->search.'%')
                        ->orWhereHas('user', function ($q) {
                            $q->where('name', 'like', '%'.$this->search.'%')
                                ->orWhere('military_id', 'like', '%'.$this->search.'%');
                        });
                })
                ->when($this->status === 'open', fn ($q) => $q->open())
                ->when($this->status === 'closed', fn ($q) => $q->closed())
                ->latest()
                ->paginate(10),
        ])->layout('layouts.sgaiti');
    }
}
