<?php

namespace App\Livewire\Admin\Users;

use App\Models\Sector;
use App\Models\User;
use App\Support\InputRules;
use App\Traits\IgnoresInvalidFilters;
use App\Traits\WithSorting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

class Index extends Component
{
    use IgnoresInvalidFilters;
    use WithPagination;
    use WithSorting;

    public $search = '';

    public $filterForce = '';

    public $filterOrganization = '';

    public $filterRole = '';

    public $filterStatus = '';

    public $filterSector = '';

    protected $queryString = [
        'search' => ['except' => ''],
        'filterForce' => ['except' => ''],
        'filterOrganization' => ['except' => ''],
        'filterRole' => ['except' => ''],
        'filterStatus' => ['except' => ''],
        'filterSector' => ['except' => ''],
    ];

    protected function sortableFields(): array
    {
        return ['name', 'military_id', 'organization', 'sector_id', 'is_active'];
    }

    protected function defaultSort(): array
    {
        return ['name', 'asc'];
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedFilterForce()
    {
        $this->resetPage();
    }

    public function updatedFilterOrganization()
    {
        $this->resetPage();
    }

    public function updatedFilterRole()
    {
        $this->resetPage();
    }

    public function updatedFilterStatus()
    {
        $this->resetPage();
    }

    public function updatedFilterSector()
    {
        $this->resetPage();
    }

    public function clearFilters()
    {
        $this->reset(['search', 'filterForce', 'filterOrganization', 'filterRole', 'filterStatus', 'filterSector']);
        $this->resetPage();
    }

    public function toggleStatus($userId)
    {
        $user = User::findOrFail($userId);
        $this->authorize('update', $user);
        $this->dispatch('close-confirm-deactivate-user');
        $this->dispatch('close-confirm-activate-user');

        if ($user->id === Auth::id()) {
            session()->flash('error', 'Você não pode desativar seu próprio usuário.');

            return;
        }

        $this->setActive($user, ! $user->is_active, 'Status do usuário atualizado com sucesso.');
    }

    public function delete($userId)
    {
        $user = User::findOrFail($userId);
        $this->authorize('delete', $user);

        if ($user->id === Auth::id()) {
            session()->flash('error', 'Você não pode desativar seu próprio usuário.');

            return;
        }

        $this->setActive($user, false, 'Usuário desativado com sucesso.');
    }

    private function setActive(User $user, bool $active, string $message): void
    {
        try {
            $user->update(['is_active' => $active]);
        } catch (ValidationException $e) {
            session()->flash('error', $e->getMessage());

            return;
        }

        session()->flash('message', $message);
    }

    public function mount()
    {
        $this->authorize('viewAny', User::class);
    }

    protected function filterRules(): array
    {
        return [
            'search' => InputRules::filterText(),
            'filterForce' => InputRules::filterText(),
            'filterOrganization' => InputRules::filterText(),
            'filterRole' => InputRules::filterText(),
            'filterStatus' => ['nullable', Rule::in(['active', 'inactive'])],
            'filterSector' => ['nullable', 'integer'],
        ];
    }

    public function render()
    {
        $this->ignoreInvalidFilters();

        $users = $this->applySort(User::query()
            ->with(['sector', 'roles'])
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->whereLike('name', '%'.$this->search.'%')
                        ->orWhereLike('email', '%'.$this->search.'%')
                        ->orWhereLike('military_id', '%'.$this->search.'%')
                        ->orWhereLike('rank', '%'.$this->search.'%');
                });
            })
            ->when($this->filterForce, function ($query) {
                $query->where('force', $this->filterForce);
            })
            ->when($this->filterOrganization, function ($query) {
                $query->where('organization', $this->filterOrganization);
            })
            ->when($this->filterRole, function ($query) {
                $query->whereHas('roles', function ($q) {
                    $q->where('name', $this->filterRole);
                });
            })
            ->when($this->filterStatus, function ($query) {
                $query->where('is_active', $this->filterStatus === 'active');
            })
            ->when($this->filterSector, function ($query) {
                $query->where('sector_id', $this->filterSector);
            }))
            ->paginate(15);

        return view('livewire.admin.users.index', [
            'users' => $users,
            'roles' => Role::where('guard_name', 'web')->get(),
            'sectors' => Sector::orderBy('name')->get(),
            'forces' => ['FAB' => 'FAB', 'EB' => 'EB', 'MB' => 'MB', 'SC' => 'SC'],
            'organizations' => [
                'GAC-PAC' => 'GAC-PAC',
                'ECP-GPX' => 'ECP-GPX',
                'ECP-IJA' => 'ECP-IJA',
                'ECP-POA' => 'ECP-POA',
            ],
        ])->layout('layouts.sgaiti');
    }
}
