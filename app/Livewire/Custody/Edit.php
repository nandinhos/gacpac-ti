<?php

namespace App\Livewire\Custody;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Services\CustodyService;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Edit extends Component
{
    public CustodyLog $custodyLog;

    public $notes;

    public $cautela_number;

    public $user_name;

    public $checkout_date;

    public $checkin_date;

    /** Item da janela aberta, seja para devolver, seja para incluir. */
    #[Locked]
    public ?int $itemId = null;

    public string $reason = '';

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
        // O que já passou por esta cautela só volta ao militar em uma cautela nova.
        return Asset::where('status', AssetStatus::DISPONIVEL)
            ->whereNotIn('id', $this->custodyLog->assets()->select('assets.id'))
            ->where(function ($query) {
                $query->whereLike('name', '%'.$this->searchAsset.'%')
                    ->orWhereLike('qr_code', '%'.$this->searchAsset.'%')
                    ->orWhereLike('patrimony_number', '%'.$this->searchAsset.'%');
            })
            ->limit(10)
            ->get();
    }

    public function confirmAdd(int $id): void
    {
        $this->openReason('add-item', $id);
    }

    public function confirmReturn(int $id): void
    {
        $this->openReason('return-item', $id);
    }

    public function confirmClose(): void
    {
        $this->openReason('close-modal');
    }

    private function openReason(string $modal, ?int $id = null): void
    {
        $this->authorize('update', $this->custodyLog);

        $this->itemId = $id;
        $this->reset('reason');
        $this->resetValidation();
        $this->dispatch("open-confirm-{$modal}");
    }

    public function addAsset(CustodyService $service): void
    {
        $this->authorize('update', $this->custodyLog);

        $service->addAsset($this->custodyLog, (int) $this->itemId, $this->reason);

        $this->reset('itemId', 'reason', 'searchAsset');
        $this->dispatch('close-confirm-add-item');
        session()->flash('message', 'Item incluído na cautela. Imprima o termo de novo para o militar assinar.');
    }

    public function returnAsset(CustodyService $service)
    {
        $this->authorize('update', $this->custodyLog);

        $custody = $service->returnAssets($this->custodyLog, [$this->itemId], $this->reason);

        $this->reset('itemId', 'reason');
        $this->dispatch('close-confirm-return-item');

        if ($custody->checkin_date) {
            session()->flash('message', 'Último item devolvido: a cautela foi baixada. Imprima o comprovante em Devoluções e colha a assinatura.');

            return redirect()->route('custody.show', $custody);
        }

        session()->flash('message', 'Item devolvido. Os outros continuam com o militar. Imprima o comprovante, no item devolvido, e um termo novo com o que ficou.');
    }

    public function closeCustody(CustodyService $service)
    {
        $this->authorize('update', $this->custodyLog);

        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']], [
            'reason.required' => 'Informe a justificativa.',
            'reason.min' => 'A justificativa deve ter pelo menos 5 caracteres.',
            'reason.max' => 'A justificativa deve ter no máximo 1000 caracteres.',
        ]);
        $service->checkin($this->custodyLog, $this->reason);

        $this->dispatch('close-confirm-close-modal');

        session()->flash('message', 'Cautela baixada. Imprima o comprovante em Devoluções e colha a assinatura.');

        return redirect()->route('custody.show', $this->custodyLog);
    }

    public function render()
    {
        $custody = $this->custodyLog->fresh('assets'); // Ensure fresh list

        return view('livewire.custody.edit', [
            'assets' => $custody->listedAssets(),
            'returned' => $custody->returnedAssets(),
            'authors' => $this->custodyLog->itemAuthors(),
            'item' => $this->itemId ? Asset::find($this->itemId) : null,
            'availableAssets' => $this->availableAssets,
        ])->layout('layouts.sgaiti');
    }
}
