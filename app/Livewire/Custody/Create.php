<?php

namespace App\Livewire\Custody;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\User;
use App\Services\CustodyService;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Create extends Component
{
    public $user_id;

    public $checkout_date;

    public $notes;

    // Asset Selection
    public $searchAsset = '';

    public $selectedAssets = [];

    public function mount()
    {
        $this->authorize('create', CustodyLog::class);

        $this->checkout_date = date('Y-m-d');
    }

    public function getAvailableAssetsProperty()
    {
        return Asset::with('sector')->where('status', AssetStatus::DISPONIVEL)
            ->where(function ($query) {
                $query->whereLike('name', '%'.$this->searchAsset.'%')
                    ->orWhereLike('qr_code', '%'.$this->searchAsset.'%')
                    ->orWhereLike('patrimony_number', '%'.$this->searchAsset.'%');
            })
            ->limit(50) // Limit to prevent overload
            ->get();
    }

    public function toggleAsset($assetId)
    {
        if (in_array($assetId, $this->selectedAssets)) {
            $this->selectedAssets = array_values(array_diff($this->selectedAssets, [$assetId]));
        } else {
            $this->selectedAssets[] = $assetId;
        }
    }

    public function save(CustodyService $service)
    {
        $this->authorize('create', CustodyLog::class);

        $this->validate([
            'user_id' => 'bail|required|integer|exists:users,id',
            'checkout_date' => 'required|date',
            'selectedAssets' => 'required|array|min:1',
            'selectedAssets.*' => 'bail|integer|exists:assets,id',
        ]);

        try {
            $service->create([
                'user_id' => $this->user_id,
                'checkout_date' => $this->checkout_date,
                'notes' => $this->notes,
            ], $this->selectedAssets);
        } catch (ValidationException $e) {
            $this->addError('selectedAssets', $e->getMessage());
            $this->dispatch('assets-updated');

            return;
        }

        return redirect()->route('custody.index');
    }

    public function render()
    {
        return view('livewire.custody.create', [
            'users' => User::orderBy('name')->get(),
            'assetsList' => $this->availableAssets, // Use computed property
        ])->layout('layouts.sgaiti');
    }
}
