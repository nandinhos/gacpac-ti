<?php

namespace App\Livewire\Maintenance;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Services\MaintenanceService;
use App\Support\InputRules;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Create extends Component
{
    public Asset $asset;

    public string $type = 'corretiva';

    public string $date = '';

    public string $description = '';

    public string $performed_by = '';

    public ?string $next_maintenance_date = null;

    public ?string $notes = null;

    public bool $is_upgrade = false;

    public ?string $parts_replaced = null;

    public ?int $sector_id = null;

    // Sem tipo: texto no campo precisa chegar à validação
    public $cost = 0;

    public function mount(Asset $asset)
    {
        $this->authorize('create', MaintenanceRecord::class);

        $this->asset = $asset;
        $this->date = now()->format('Y-m-d');
    }

    public function save(MaintenanceService $service)
    {
        $this->authorize('create', MaintenanceRecord::class);

        $validated = $this->validate([
            'type' => ['required', 'string', 'in:preventiva,corretiva'],
            'date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:1000'],
            'performed_by' => ['required', 'string', 'max:255'],
            'next_maintenance_date' => ['nullable', 'date', 'after:date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_upgrade' => ['boolean'],
            'parts_replaced' => ['nullable', 'string', 'max:2000'],
            'cost' => ['nullable', ...InputRules::MONEY],
            'sector_id' => ['bail', 'nullable', 'integer', 'exists:sectors,id'],
        ]);

        $validated['asset_id'] = $this->asset->id;
        $validated['cost'] = $this->cost;

        // Lógica de Status, Setor e Modificação
        $updateData = [
            'status' => AssetStatus::MANUTENCAO,
        ];

        // Sem setor escolhido, o ativo permanece onde está.
        if ($this->sector_id) {
            $updateData['sector_id'] = $this->sector_id;
        }

        if ($this->is_upgrade) {
            $updateData['is_modified'] = true;
        }

        // O registro e o novo status entram juntos, ainda sob a trava do ativo.
        DB::transaction(function () use ($service, $validated, $updateData) {
            $service->create($validated);
            $this->asset->update($updateData);
        });

        session()->flash('message', 'Manutenção registrada com sucesso. O status do ativo foi alterado para MANUTENÇÃO.');

        return redirect()->route('assets.edit', ['asset' => $this->asset, 'tab' => 'manutencao']);
    }

    public function render()
    {
        return view('livewire.maintenance.create', [
            'sectors' => Sector::where('is_active', true)->orderBy('name')->get(),
        ])->layout('layouts.sgaiti');
    }
}
