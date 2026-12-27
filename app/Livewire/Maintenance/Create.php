<?php

namespace App\Livewire\Maintenance;

use App\Enums\ConfigurationComponent;
use App\Enums\PhotoMoment;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Services\AssetConfigurationService;
use App\Services\AssetPhotoService;
use App\Services\CustodyService;
use App\Services\MaintenanceService;
use App\Support\InputRules;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Create extends Component
{
    use WithFileUploads;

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

    /** Fotos do upgrade: a de antes é recomendada, a de depois é obrigatória. */
    public $photosBefore = [];

    public $photosAfter = [];

    // Sem tipo: texto no campo precisa chegar à validação
    public $cost = '';

    /** Cautela mostrada na confirmação da baixa: é ela que se baixa, e não outra aberta depois. */
    #[Locked]
    public ?int $custodyId = null;

    public string $checkinReason = '';

    /** @var array<int, int|string> outros itens da cautela que voltam junto; este ativo volta sempre */
    public array $returnIds = [];

    public function mount(Asset $asset)
    {
        $this->authorize('create', MaintenanceRecord::class);

        $this->asset = $asset;
        $this->date = now()->format('Y-m-d');
    }

    public function updated(string $property): void
    {
        $field = strtok($property, '.');

        if (in_array($field, ['photosBefore', 'photosAfter'], true)) {
            $this->validate(["{$field}.*" => AssetPhotoService::RULES], AssetPhotoService::messages($field));
        }
    }

    public function save(MaintenanceService $service)
    {
        $this->authorize('create', MaintenanceRecord::class);

        // Na tela o responsável é obrigatório; campo apagado chega como texto vazio e vira nulo.
        $rules = ['performed_by' => ['required', 'string', 'max:255']] + MaintenanceService::rules();

        $validated = array_map(fn ($value) => $value === '' ? null : $value, $this->validate($rules));
        $validated['asset_id'] = $this->asset->id;
        $validated['cost'] ??= 0;

        try {
            $service->create($validated + [
                'components' => $this->values,
                'photos' => [PhotoMoment::ANTES->value => $this->photosBefore, PhotoMoment::DEPOIS->value => $this->photosAfter],
            ]);
        } catch (ValidationException $e) {
            $custody = $this->openCustody();

            if ($custody && auth()->user()->can('update', $custody)) {
                $this->openCustodyCheckin();
            }

            throw $e;
        }

        session()->flash('message', 'Manutenção registrada com sucesso. O status do ativo foi alterado para MANUTENÇÃO.');

        return redirect()->route('assets.edit', ['asset' => $this->asset, 'tab' => 'manutencao']);
    }

    public function openCustodyCheckin(): void
    {
        $custody = $this->openCustody();

        if (! $custody) {
            return;
        }

        $this->authorize('update', $custody);

        $this->custodyId = $custody->id;
        $this->reset('returnIds');
        $this->checkinReason = $this->is_upgrade ? 'Devolução para upgrade' : 'Devolução para manutenção';
        $this->resetValidation(['checkinReason', 'reason', 'assetIds', 'custody']);
        $this->dispatch('open-confirm-custody-checkin');
    }

    /** Registra a devolução sem sair do formulário: o que foi digitado e as fotos continuam nele. */
    public function checkinCustody(CustodyService $service): void
    {
        $custody = CustodyLog::findOrFail((int) $this->custodyId);
        $this->authorize('update', $custody);

        $this->validate(['checkinReason' => ['required', 'string', 'min:5']], [
            'checkinReason.required' => 'Informe o motivo da devolução.',
            'checkinReason.min' => 'O motivo deve ter pelo menos 5 caracteres.',
        ]);

        $custody = $service->returnAssets($custody, [$this->asset->id, ...$this->returnIds], $this->checkinReason);
        $held = $custody->heldAssets()->count();

        $this->reset('custodyId', 'checkinReason', 'returnIds');
        $this->resetValidation();
        $this->asset->refresh();
        $this->dispatch('close-confirm-custody-checkin');
        session()->flash('custody-receipt', $custody->returns()->value('id'));
        session()->flash('custody-message', ($custody->checkin_date
            ? "Cautela {$custody->cautela_number} baixada."
            : "Devolução registrada. A cautela {$custody->cautela_number} continua aberta com ".($held === 1 ? '1 item.' : "{$held} itens."))
            .' Seus dados continuam aqui: confira e registre a manutenção.');
    }

    private function openCustody(): ?CustodyLog
    {
        return $this->asset->openCustodies()->with('user')->first();
    }

    public function render(AssetConfigurationService $configurations)
    {
        // A data vem do navegador: enquanto não for uma data, não há "antes" a mostrar.
        $dated = Validator::make(['date' => $this->date], ['date' => ['required', ...InputRules::DATE]])->passes();

        return view('livewire.maintenance.create', [
            'openCustody' => $this->openCustody(),
            'checkinCustody' => $this->custodyId ? CustodyLog::with(['user', 'heldAssets'])->find($this->custodyId) : null,
            'components' => ConfigurationComponent::cases(),
            'before' => $this->is_upgrade && $dated && $this->asset->isComputer()
                ? $configurations->inForce($this->asset, $this->date)
                : [],
            'sectors' => Sector::where('is_active', true)->orderBy('name')->get(),
        ])->layout('layouts.sgaiti');
    }
}
