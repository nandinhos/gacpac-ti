<?php

namespace App\Livewire\Custody;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Create extends Component
{
    public $user_id;

    public $checkout_date;

    public $notes;

    public $cautela_number;

    // Asset Selection
    public $searchAsset = '';

    public $selectedAssets = [];

    public function mount()
    {
        $this->authorize('create', CustodyLog::class);

        $this->checkout_date = date('Y-m-d');
        $this->generateNumber();
    }

    public function generateNumber()
    {
        $lastId = CustodyLog::max('id') ?? 0;
        $this->cautela_number = 'CAUTELA-'.date('Y').'-'.str_pad($lastId + 1, 4, '0', STR_PAD_LEFT);
    }

    public function getAvailableAssetsProperty()
    {
        return Asset::where('status', AssetStatus::DISPONIVEL)
            ->where(function ($query) {
                $query->where('name', 'like', '%'.$this->searchAsset.'%')
                    ->orWhere('qr_code', 'like', '%'.$this->searchAsset.'%')
                    ->orWhere('patrimony_number', 'like', '%'.$this->searchAsset.'%');
            })
            ->limit(50) // Limit to prevent overload
            ->get();
    }

    public function toggleAsset($assetId)
    {
        if (in_array($assetId, $this->selectedAssets)) {
            $this->selectedAssets = array_diff($this->selectedAssets, [$assetId]);
        } else {
            $this->selectedAssets[] = $assetId;
        }
    }

    public function save()
    {
        $this->authorize('create', CustodyLog::class);

        $this->validate([
            'user_id' => 'required|exists:users,id',
            'checkout_date' => 'required|date',
            'selectedAssets' => 'required|array|min:1',
            'selectedAssets.*' => 'exists:assets,id',
            'cautela_number' => 'required|unique:custody_logs,cautela_number',
        ]);

        try {
            DB::transaction(function () {
                // Trava todos os selecionados e conta em PHP: o PostgreSQL recusa FOR UPDATE com agregação.
                $unavailableAssets = Asset::whereIn('id', $this->selectedAssets)
                    ->lockForUpdate()
                    ->get()
                    ->where('status', '!=', AssetStatus::DISPONIVEL)
                    ->count();

                if ($unavailableAssets > 0) {
                    throw new \Exception('Um ou mais itens selecionados não estão mais disponíveis.');
                }

                $custody = CustodyLog::create([
                    'cautela_number' => $this->cautela_number,
                    'user_id' => $this->user_id,
                    'checkout_date' => $this->checkout_date,
                    'notes' => $this->notes,
                ]);

                $custody->assets()->attach($this->selectedAssets);

                Asset::whereIn('id', $this->selectedAssets)->update(['status' => AssetStatus::EM_USO, 'custodian_user_id' => $this->user_id]);
            });

            return redirect()->route('custody.index');
        } catch (\Exception $e) {
            $this->addError('selectedAssets', $e->getMessage());
            $this->dispatch('assets-updated');

            return;
        }
    }

    public function render()
    {
        return view('livewire.custody.create', [
            'users' => User::orderBy('name')->get(),
            'assetsList' => $this->availableAssets, // Use computed property
        ])->layout('layouts.sgaiti');
    }
}
