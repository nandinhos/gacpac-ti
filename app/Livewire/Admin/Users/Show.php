<?php

namespace App\Livewire\Admin\Users;

use App\Models\Asset;
use App\Models\User;
use App\Traits\IgnoresInvalidFilters;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

class Show extends Component
{
    use IgnoresInvalidFilters;

    public User $user;

    #[Url]
    public $tab = 'profile';

    public function mount(User $user)
    {
        $this->authorize('view', $user);

        $this->user = $user->load(['sector', 'roles']);
    }

    public function updatedTab($value)
    {
        $this->dispatch('tab-changed', tab: $value);
    }

    protected function filterRules(): array
    {
        return [
            'tab' => ['nullable', Rule::in(['profile', 'assets', 'custody'])],
        ];
    }

    public function render()
    {
        $this->ignoreInvalidFilters();

        // Busca os logs de cautela abertos com seus ativos
        $custodyLogs = $this->user->custodyLogs()
            ->with(['assets' => fn ($query) => $query->wherePivotNull('returned_at')->with('assetCategory')])
            ->whereNull('checkin_date')
            ->get();

        // Conta o total de ativos em cautela
        $custodyAssetsCount = $custodyLogs->sum(function ($log) {
            return $log->assets->count();
        });

        // IDs dos ativos em cautela (para excluir da aba Ativos)
        $custodyAssetIds = $custodyLogs->flatMap(function ($log) {
            return $log->assets->pluck('id');
        })->unique()->toArray();

        // Ativos do setor do usuário que NÃO estão em cautela
        $assets = Asset::query()
            ->where('sector_id', $this->user->sector_id)
            ->whereNotIn('id', $custodyAssetIds)
            ->with('assetCategory')
            ->get();

        return view('livewire.admin.users.show', [
            'custodyLogs' => $custodyLogs,
            'custodyAssetsCount' => $custodyAssetsCount,
            'assets' => $assets,
            'activeTab' => $this->tab,
        ])->layout('layouts.sgaiti');
    }
}
