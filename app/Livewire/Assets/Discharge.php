<?php

namespace App\Livewire\Assets;

use App\Enums\DischargeReason;
use App\Models\Asset;
use App\Services\AssetConfigurationService;
use App\Services\AssetDischargeService;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Discharge extends Component
{
    use WithFileUploads;

    #[Locked]
    public Asset $asset;

    public string $reason = '';

    public string $justification = '';

    public $document;

    public bool $upgrade_parts_checked = false;

    public function mount(Asset $asset)
    {
        $this->authorize('delete', $asset);

        $this->asset = $asset;

        if ($asset->isDischarged()) {
            return redirect()->route('assets.edit', $asset);
        }
    }

    public function save(AssetDischargeService $service)
    {
        $this->authorize('delete', $this->asset);

        $service->discharge($this->asset, $this->reason, $this->justification, $this->document, $this->upgrade_parts_checked, auth()->user());

        session()->flash('message', 'Descarga registrada. O ativo saiu da carga.');

        return redirect()->route('assets.edit', $this->asset);
    }

    public function render()
    {
        return view('livewire.assets.discharge', [
            'reasons' => DischargeReason::cases(),
            'openCustody' => $this->asset->openCustodies()->first(),
            'partsToCheck' => $this->asset->is_modified
                ? app(AssetConfigurationService::class)->partsToCheck($this->asset)
                : [],
        ])->layout('layouts.sgaiti');
    }
}
