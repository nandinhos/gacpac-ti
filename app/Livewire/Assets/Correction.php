<?php

namespace App\Livewire\Assets;

use App\Models\Asset;
use App\Models\AssetCorrection;
use App\Services\AssetCorrectionService;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Correction extends Component
{
    use WithFileUploads;

    #[Locked]
    public Asset $asset;

    /** Valores que o formulário mostrou: só o que o administrador mexeu vira correção. */
    #[Locked]
    public array $original = [];

    public array $values = [];

    public string $justification = '';

    public $document;

    public function mount(Asset $asset): void
    {
        $this->authorize('assets.correct');

        $this->asset = $asset;

        foreach (Asset::OFFICIAL_FIELDS as $field) {
            $this->original[$field] = $this->values[$field] = (string) $asset->{$field};
        }
    }

    public function save(AssetCorrectionService $service)
    {
        $this->authorize('assets.correct');

        // Chave que não veio da tela é ignorada; lista no lugar de texto também.
        $changed = array_filter(
            $this->values,
            fn ($value, $field) => isset($this->original[$field]) && is_string($value) && $value !== $this->original[$field],
            ARRAY_FILTER_USE_BOTH,
        );

        $correction = $service->correct($this->asset, $changed, $this->justification, $this->document, auth()->user());

        $message = 'Correção registrada com sucesso.';

        if (isset($correction->corrected_fields['patrimony_number'])) {
            $message .= ' O BMP mudou: reimprima a etiqueta e troque a que está colada no equipamento.';
        }

        session()->flash('message', $message);

        return redirect()->route('assets.edit', $this->asset);
    }

    public function render()
    {
        return view('livewire.assets.correction', ['labels' => AssetCorrection::LABELS])->layout('layouts.sgaiti');
    }
}
