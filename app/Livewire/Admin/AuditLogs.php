<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Traits\WithSorting;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Logs de Auditoria')]
class AuditLogs extends Component
{
    use WithPagination;
    use WithSorting;

    public $search = '';

    public $user_id = '';

    public $model_type = '';

    public $event = '';

    public $date_from = '';

    public $date_to = '';

    protected function sortableFields(): array
    {
        return ['created_at', 'user_id', 'event'];
    }

    protected function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedUserId()
    {
        $this->resetPage();
    }

    public function updatedModelType()
    {
        $this->resetPage();
    }

    public function updatedEvent()
    {
        $this->resetPage();
    }

    public function mount()
    {
        $this->authorize('audit.view');
    }

    public function render()
    {
        $query = AuditLog::with('user', 'auditable');

        if ($this->search) {
            $query->where(function ($q) {
                $q->whereLike('old_values', '%'.$this->search.'%')
                    ->orWhereLike('new_values', '%'.$this->search.'%');
            });
        }

        if ($this->user_id) {
            $query->where('user_id', $this->user_id);
        }

        if ($this->model_type) {
            $query->where('auditable_type', $this->model_type);
        }

        if ($this->event) {
            $query->where('event', $this->event);
        }

        if ($this->date_from) {
            $query->whereDate('created_at', '>=', $this->date_from);
        }

        if ($this->date_to) {
            $query->whereDate('created_at', '<=', $this->date_to);
        }

        return view('livewire.admin.audit-logs', [
            'logs' => $this->applySort($query)->paginate(15),
            'users' => User::orderBy('name')->get(),
            'events' => ['created', 'updated', 'deleted'],
            'eventLabels' => AuditLog::EVENTS,
            'models' => [
                'App\Models\Asset' => 'Ativo',
                'App\Models\CustodyLog' => 'Cautela',
                'App\Models\InventoryRecord' => 'Inventário',
                'App\Models\MaintenanceRecord' => 'Manutenção',
                'App\Models\User' => 'Usuário',
            ],
        ])->layout('layouts.sgaiti');
    }
}
