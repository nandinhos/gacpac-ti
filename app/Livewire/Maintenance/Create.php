<?php

namespace App\Livewire\Maintenance;

use App\Enums\ConfigurationComponent;
use App\Models\Asset;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Services\AssetConfigurationService;
use App\Services\MaintenanceService;
use App\Support\InputRules;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Create extends Component
{
    #[Locked]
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

    /** @var array<string, string> componente => valor novo do upgrade */
    public array $values = [];

    // Sem tipo: texto no campo precisa chegar à validação
    public $cost = '';

    public function mount(Asset $asset)
    {
        $this->authorize('create', MaintenanceRecord::class);

        $this->asset = $asset;
        $this->date = now()->format('Y-m-d');
    }

    public function save(MaintenanceService $service)
    {
        $this->authorize('create', MaintenanceRecord::class);

        // Na tela o responsável é obrigatório; campo apagado chega como texto vazio e vira nulo.
        $rules = ['performed_by' => ['required', 'string', 'max:255']] + MaintenanceService::rules();

        $validated = array_map(fn ($value) => $value === '' ? null : $value, $this->validate($rules));
        $validated['asset_id'] = $this->asset->id;
        $validated['cost'] ??= 0;

        $service->create($validated + ['components' => $this->values]);

        session()->flash('message', 'Manutenção registrada com sucesso. O status do ativo foi alterado para MANUTENÇÃO.');

        return redirect()->route('assets.edit', ['asset' => $this->asset, 'tab' => 'manutencao']);
    }

    public function render(AssetConfigurationService $configurations)
    {
        // A data vem do navegador: enquanto não for uma data, não há "antes" a mostrar.
        $dated = Validator::make(['date' => $this->date], ['date' => ['required', ...InputRules::DATE]])->passes();

        return view('livewire.maintenance.create', [
            'components' => ConfigurationComponent::cases(),
            'before' => $this->is_upgrade && $dated && $this->asset->isComputer()
                ? $configurations->inForce($this->asset, $this->date)
                : [],
            'sectors' => Sector::where('is_active', true)->orderBy('name')->get(),
        ])->layout('layouts.sgaiti');
    }
}
