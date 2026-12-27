<?php

namespace App\Livewire\Assets;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetCorrection;
use App\Models\AssetPhoto;
use App\Models\Category;
use App\Models\Sector;
use App\Services\AssetService;
use App\Support\InputRules;
use App\Traits\IgnoresInvalidFilters;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

use function Illuminate\Support\defer;

class Edit extends Component
{
    use IgnoresInvalidFilters;
    use WithFileUploads;
    use WithPagination;

    public Asset $asset;

    // Tab control
    #[Url(as: 'tab')]
    public $activeTab = 'dados';

    // Basic Info
    public string $name = '';

    public string $brand = '';

    public string $model = '';

    public string $qr_code = '';

    // Identification
    public string $serial_number = '';

    public string $patrimony_number = '';

    // Classification
    public string $type = 'COMPUTADOR';

    public ?int $category_id = null;

    // Status & Location
    public string $status = AssetStatus::DISPONIVEL->value;

    public string $condition = 'NOVO';

    public ?int $sector_id = null;

    public ?string $location = null;

    // Financial
    public ?string $acquisition_date = null;

    public ?string $warranty_expiry = null;

    public ?string $purchase_value = null;

    public ?string $notes = null;

    // Photos
    public $uploadPhotos = [];

    public string $caption = '';

    public bool $photosReady = false;

    public function mount(Asset $asset)
    {
        // Quem só vê abre apenas a ficha de computador, e nela só a configuração.
        $this->authorize($asset->isComputer() ? 'view' : 'update', $asset);

        $this->asset = $asset;
        $this->name = $asset->name;
        $this->brand = $asset->brand ?? '';
        $this->model = $asset->model ?? '';
        $this->qr_code = $asset->qr_code;
        $this->serial_number = $asset->serial_number ?? '';
        $this->patrimony_number = $asset->patrimony_number ?? '';
        $this->type = $asset->type ?? '';
        $this->category_id = $asset->category_id;
        $this->status = $asset->status->value;
        $this->condition = $asset->condition ?? 'NOVO';
        $this->sector_id = $asset->sector_id;
        $this->location = $asset->location ?? '';
        $this->acquisition_date = $asset->acquisition_date ? $asset->acquisition_date->format('Y-m-d') : null;
        $this->warranty_expiry = $asset->warranty_expiry ? $asset->warranty_expiry->format('Y-m-d') : null;
        $this->purchase_value = $asset->purchase_value;
        $this->notes = $asset->notes;
    }

    // Sem isto, salvar o formulário já aberto devolveria o ativo para "Manutenção".
    #[On('maintenance-concluded')]
    public function refreshStatus(): void
    {
        $this->status = $this->asset->fresh()->status->value;
    }

    // O selo "Modificado" do cabeçalho muda junto com a configuração.
    #[On('configuration-changed')]
    public function refreshAsset(): void
    {
        $this->asset->refresh();
    }

    public function save(AssetService $service)
    {
        $this->authorize('update', $this->asset);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'qr_code' => ['bail', 'required', 'string', 'max:255', Rule::unique('assets')->ignore($this->asset->id)],

            'serial_number' => ['nullable', 'string', 'max:255'],
            'patrimony_number' => ['nullable', 'string', 'max:255'],

            // Ativo que nunca teve tipo pode continuar sem ele.
            'type' => [blank($this->asset->type) ? 'nullable' : 'required', 'string', 'max:255'],
            'category_id' => ['bail', 'required', 'integer', Rule::exists('categories', 'id')->withoutTrashed()],

            'status' => ['required', Rule::enum(AssetStatus::class)],
            'condition' => ['required', 'string', 'max:255'],
            'sector_id' => ['bail', 'nullable', 'integer', 'exists:sectors,id'],
            'location' => ['nullable', 'string', 'max:255'],

            'acquisition_date' => ['nullable', 'date'],
            'warranty_expiry' => ['nullable', 'date', 'after_or_equal:acquisition_date'],
            'purchase_value' => ['nullable', ...InputRules::MONEY],
            'notes' => ['nullable', 'string'],
        ], [
            'category_id.required' => 'A categoria é obrigatória.',
            'category_id.exists' => 'A categoria selecionada não existe.',
        ]);

        $validated['type'] = $validated['type'] ?: null;

        $service->update($this->asset, $validated);

        session()->flash('message', 'Ativo atualizado com sucesso.');

        return redirect()->route('assets.edit', ['asset' => $this->asset, 'tab' => $this->activeTab]);
    }

    public function updatedUploadPhotos()
    {
        $this->validate([
            'uploadPhotos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'uploadPhotos.*.image' => 'O arquivo deve ser uma imagem.',
            'uploadPhotos.*.mimes' => 'Formato inválido. Use JPG, JPEG, PNG ou WEBP.',
            'uploadPhotos.*.max' => 'A imagem não pode ultrapassar 10 MB.',
        ]);

        $this->photosReady = count($this->uploadPhotos) > 0;
    }

    public function removePhoto($index)
    {
        $photos = collect($this->uploadPhotos)->values()->all();
        unset($photos[$index]);
        $this->uploadPhotos = array_values($photos);
        $this->photosReady = count($this->uploadPhotos) > 0;
        $this->resetValidation('uploadPhotos.*');
    }

    public function savePhotos()
    {
        $this->authorize('update', $this->asset);

        $this->validate([
            'uploadPhotos' => ['required', 'array', 'min:1'],
            'uploadPhotos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'caption' => ['nullable', 'string', 'max:255'],
        ], [
            'uploadPhotos.required' => 'Selecione ao menos uma foto.',
            'uploadPhotos.min' => 'Selecione ao menos uma foto.',
            'uploadPhotos.*.image' => 'O arquivo deve ser uma imagem.',
            'uploadPhotos.*.mimes' => 'Formato inválido. Use JPG, JPEG, PNG ou WEBP.',
            'uploadPhotos.*.max' => 'A imagem não pode ultrapassar 10 MB.',
        ]);

        foreach ($this->uploadPhotos as $photo) {
            $path = $photo->store('asset-photos/'.$this->asset->id, 'local');

            $isFirst = $this->asset->photos()->count() === 0;

            AssetPhoto::create([
                'asset_id' => $this->asset->id,
                'url' => $path,
                'caption' => $this->caption,
                'uploaded_at' => now(),
                'mime_type' => $photo->getMimeType(),
                'is_primary' => $isFirst,
                'file_size' => $photo->getSize(),
            ]);
        }

        $this->reset(['uploadPhotos', 'caption', 'photosReady']);
        session()->flash('photo-message', 'Foto(s) enviada(s) com sucesso.');
    }

    public function setPrimary($photoId)
    {
        $this->authorize('update', $this->asset);

        $photo = AssetPhoto::where('asset_id', $this->asset->id)->findOrFail($photoId);

        AssetPhoto::where('asset_id', $this->asset->id)->update(['is_primary' => false]);
        $photo->update(['is_primary' => true]);

        session()->flash('photo-message', 'Foto principal definida com sucesso.');
    }

    public function updateCaption($photoId, $newCaption)
    {
        $this->authorize('update', $this->asset);

        $newCaption = trim($newCaption);

        AssetPhoto::where('id', $photoId)
            ->where('asset_id', $this->asset->id)
            ->update(['caption' => $newCaption ?: null]);

        session()->flash('photo-message', 'Legenda atualizada com sucesso.');
    }

    public function deletePhoto($photoId)
    {
        $this->authorize('update', $this->asset);

        $photo = AssetPhoto::where('asset_id', $this->asset->id)->findOrFail($photoId);

        $filePath = $photo->url;
        $wasPrimary = $photo->is_primary;
        $photo->delete();

        if ($wasPrimary) {
            $next = AssetPhoto::where('asset_id', $this->asset->id)->first();
            if ($next) {
                $next->update(['is_primary' => true]);
            }
        }

        // Deleta o arquivo físico após a resposta HTTP ser enviada,
        // evitando 403 durante o morph do Livewire
        defer(fn () => Storage::disk('local')->delete($filePath))->always();

        session()->flash('photo-message', 'Foto excluída com sucesso.');
    }

    protected function filterRules(): array
    {
        return [
            'activeTab' => ['nullable', Rule::in(['dados', 'fotos', 'manutencao', 'configuracao'])],
        ];
    }

    public function render()
    {
        $this->ignoreInvalidFilters();

        if (auth()->user()->cannot('update', $this->asset)) {
            $this->activeTab = 'configuracao';
        } elseif ($this->activeTab === 'configuracao' && ! $this->asset->isComputer()) {
            $this->activeTab = 'dados';
        }

        $assetPhotos = AssetPhoto::where('asset_id', $this->asset->id)
            ->orderByDesc('is_primary')
            ->orderByDesc('uploaded_at')
            ->get();

        return view('livewire.assets.edit', [
            'categories' => Category::orderBy('name')->get(),
            'sectors' => Sector::where('is_active', true)->orderBy('name')->get(),
            // O tipo gravado aparece mesmo fora da lista: sem isto a tela mostraria o primeiro dela.
            'types' => collect(Asset::TYPES)->push($this->asset->type)->filter()->unique()->values(),
            'statuses' => AssetStatus::cases(),
            'conditions' => ['NOVO', 'BOM', 'REGULAR', 'RUIM', 'SUCATA'],
            'assetPhotos' => $assetPhotos,
            'corrections' => $this->asset->corrections()->with('author')->latest('id')->paginate(15, pageName: 'correcoes'),
            'correctionLabels' => AssetCorrection::LABELS,
            'maintenanceCount' => $this->asset->maintenanceRecords()->count(),
        ])->layout('layouts.sgaiti');
    }
}
