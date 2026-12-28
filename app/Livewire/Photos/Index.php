<?php

namespace App\Livewire\Photos;

use App\Models\Asset;
use App\Models\AssetPhoto;
use App\Services\AssetPhotoService;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

class Index extends Component
{
    use WithFileUploads;

    public Asset $asset;

    public $photos = [];

    public string $caption = '';

    public function mount(Asset $asset)
    {
        $this->authorize('view', $asset);

        $this->asset = $asset;
    }

    public function save(AssetPhotoService $service)
    {
        $this->authorize('update', $this->asset);

        $this->validate([
            'photos.*' => ['required', ...AssetPhotoService::RULES],
            'caption' => ['nullable', 'string', 'max:255'],
        ], AssetPhotoService::messages('photos'));

        $service->store($this->asset, $this->photos, ['caption' => $this->caption]);

        $this->reset(['photos', 'caption']);
        session()->flash('message', 'Foto(s) enviada(s) com sucesso.');
    }

    public function setPrimary($photoId, AssetPhotoService $service)
    {
        $this->authorize('update', $this->asset);

        $service->setPrimary($this->asset, (int) $photoId);

        session()->flash('message', 'Foto principal definida com sucesso.');
    }

    public function deletePhoto($photoId, AssetPhotoService $service)
    {
        $this->authorize('update', $this->asset);
        $this->dispatch('close-confirm-delete-photo');

        $service->delete($this->asset->photos()->findOrFail((int) $photoId));

        session()->flash('message', 'Foto excluída com sucesso.');
    }

    public function render()
    {
        $assetPhotos = AssetPhoto::where('asset_id', $this->asset->id)
            ->orderByDesc('is_primary')
            ->orderByDesc('uploaded_at')
            ->get()
            // Skip records whose file no longer exists on disk (stale rows
            // would otherwise render as broken images in the gallery).
            ->filter(fn (AssetPhoto $photo) => Storage::disk('local')->exists($photo->url))
            ->values();

        return view('livewire.photos.index', [
            'assetPhotos' => $assetPhotos,
        ])->layout('layouts.sgaiti');
    }
}
