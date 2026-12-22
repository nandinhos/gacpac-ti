<?php

namespace App\Livewire\Custody;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Services\CustodyService;
use Livewire\Component;

class Edit extends Component
{
    public CustodyLog $custodyLog;

    public $notes;

    public $cautela_number;

    public $user_name;

    public $checkout_date;

    public $checkin_date;

    public function mount(CustodyLog $custodyLog)
    {
        $this->authorize('update', $custodyLog);

        $this->custodyLog = $custodyLog;
        $this->cautela_number = $custodyLog->cautela_number;
        $this->user_name = $custodyLog->user->rank.' '.$custodyLog->user->name;
        $this->checkout_date = $custodyLog->checkout_date ? $custodyLog->checkout_date->format('Y-m-d') : '';
        $this->checkin_date = $custodyLog->checkin_date ? $custodyLog->checkin_date->format('Y-m-d') : null;
        $this->notes = $custodyLog->notes;
    }

    public $searchAsset = '';

    public function getAvailableAssetsProperty()
    {
        return Asset::where('status', AssetStatus::DISPONIVEL)
            ->where(function ($query) {
                $query->whereLike('name', '%'.$this->searchAsset.'%')
                    ->orWhereLike('qr_code', '%'.$this->searchAsset.'%')
                    ->orWhereLike('patrimony_number', '%'.$this->searchAsset.'%');
            })
            ->limit(10)
            ->get();
    }

    public function addAsset(Asset $asset, CustodyService $service)
    {
        $this->authorize('update', $this->custodyLog);

        $service->addAsset($this->custodyLog, $asset->id);

        $this->searchAsset = '';
    }

    public function removeAsset(Asset $asset, CustodyService $service)
    {
        $this->authorize('update', $this->custodyLog);

        $service->removeAsset($this->custodyLog, $asset->id);
    }

    public function closeCustody(CustodyService $service)
    {
        $this->authorize('update', $this->custodyLog);

        $this->dispatch('close-confirm-close-modal');

        $service->checkin($this->custodyLog);

        return redirect()->route('custody.index');
    }

    public function render()
    {
        return view('livewire.custody.edit', [
            'assets' => $this->custodyLog->assets()->get(), // Ensure fresh list
            'availableAssets' => $this->availableAssets,
        ])->layout('layouts.sgaiti');
    }
}
