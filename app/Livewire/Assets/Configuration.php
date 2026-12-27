<?php

namespace App\Livewire\Assets;

use App\Enums\ConfigurationComponent;
use App\Enums\ConfigurationSource;
use App\Models\Asset;
use App\Services\AssetConfigurationService;
use App\Services\AssetPhotoService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Aba "Configuração" da ficha do computador.
 */
class Configuration extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Locked]
    public Asset $asset;

    public string $source = 'LEVANTAMENTO';

    public string $date = '';

    /** @var array<string, string> componente => valor */
    public array $values = [];

    /** Fotos do que foi encontrado, no levantamento; recomendadas, não obrigatórias. */
    public $photos = [];

    #[Locked]
    public ?int $annullingId = null;

    public string $reason = '';

    public function mount(Asset $asset): void
    {
        $this->authorize('view', $asset);
        abort_unless($asset->isComputer(), 404);

        $this->asset = $asset;
        $this->date = today()->toDateString();
    }

    public function updatedPhotos(): void
    {
        $this->validate(['photos.*' => AssetPhotoService::RULES], AssetPhotoService::messages('photos'));
    }

    public function save(AssetConfigurationService $service): void
    {
        $this->authorize('update', $this->asset);

        // Upgrade não se registra aqui: ele nasce de uma manutenção.
        $this->validate([
            'source' => ['required', Rule::in([ConfigurationSource::FABRICA->value, ConfigurationSource::LEVANTAMENTO->value])],
        ]);

        $source = ConfigurationSource::from($this->source);

        $service->record($this->asset, $source, $this->values, $this->date, auth()->user(),
            photos: $source === ConfigurationSource::LEVANTAMENTO ? $this->photos : []);

        $this->reset('values', 'photos');
        $this->resetValidation();
        $this->resetPage('historico');
        $this->dispatch('configuration-changed');
        session()->flash('configuration-message', 'Configuração registrada com sucesso.');
    }

    public function confirmAnnul($id): void
    {
        $this->authorize('update', $this->asset);

        $this->annullingId = $this->asset->configurationChanges()->findOrFail((int) $id)->id;
        $this->reset('reason');
        $this->resetValidation();
        $this->dispatch('open-confirm-annul-configuration');
    }

    public function annul(AssetConfigurationService $service): void
    {
        $this->authorize('update', $this->asset);

        $this->resetValidation();
        $change = $this->asset->configurationChanges()->findOrFail((int) $this->annullingId);
        $service->annul($change, auth()->user(), $this->reason);

        $this->reset('annullingId', 'reason');
        $this->dispatch('close-confirm-annul-configuration');
        $this->dispatch('configuration-changed');
        session()->flash('configuration-message', 'Registro anulado. A configuração atual foi recalculada.');
    }

    public function render(AssetConfigurationService $service)
    {
        $history = $service->history($this->asset);
        $page = max(1, (int) $this->getPage('historico'));

        $rows = $history->forPage($page, 15);

        return view('livewire.assets.partials.configuration', [
            'evidence' => $rows->flatMap(fn (array $line) => $line['change']->photos)->sortBy('id')->values(),
            'components' => ConfigurationComponent::cases(),
            'sources' => [ConfigurationSource::LEVANTAMENTO, ConfigurationSource::FABRICA],
            'state' => $service->state($this->asset),
            'history' => new LengthAwarePaginator($rows, $history->count(), 15, $page, ['pageName' => 'historico']),
        ]);
    }
}
