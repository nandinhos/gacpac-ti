<?php

namespace App\Livewire\Custody;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\User;
use App\Services\CustodyService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Create extends Component
{
    public $user_id;

    public $checkout_date;

    public $notes;

    // Asset Selection
    public $searchAsset = '';

    public $selectedAssets = [];

    /** O que veio da cautela anterior, quando esta a substitui. */
    #[Locked]
    public ?string $previousNumber = null;

    #[Locked]
    public array $unavailableNames = [];

    public function mount()
    {
        $this->authorize('create', CustodyLog::class);

        $this->checkout_date = date('Y-m-d');
        $this->fillFromPrevious(request()->query('anterior'), request()->query('ativo'));
    }

    /**
     * Cautela nova depois de uma devolução: mesmo militar e o que voltou junto com o ativo. Sem o
     * ativo, só de cautela já baixada, com todos os itens dela.
     */
    private function fillFromPrevious(mixed $id, mixed $assetId): void
    {
        $toId = fn (mixed $value) => is_scalar($value) ? (filter_var($value, FILTER_VALIDATE_INT) ?: 0) : 0;
        $previous = CustodyLog::with('assets')->find($toId($id));

        if (! $previous || auth()->user()->cannot('view', $previous)) {
            return;
        }

        $returnedAt = $previous->assets->find($toId($assetId))?->pivot->returned_at;

        if (! $returnedAt && ! $previous->checkin_date) {
            return;
        }

        $items = $returnedAt ? $previous->assets->where('pivot.returned_at', $returnedAt) : $previous->assets;
        [$available, $unavailable] = $items->sortBy('id')->partition(fn (Asset $asset) => $asset->status === AssetStatus::DISPONIVEL);

        $this->user_id = $previous->user_id;
        $this->selectedAssets = $available->pluck('id')->values()->all();
        $this->unavailableNames = $unavailable->pluck('name')->values()->all();
        $this->previousNumber = $previous->cautela_number;
        $this->notes = $previous->checkin_date
            ? "Substitui a cautela {$previous->cautela_number}."
            : "Itens devolvidos da cautela {$previous->cautela_number}, que continua aberta com os demais.";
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
            $custody = $service->create([
                'user_id' => $this->user_id,
                'checkout_date' => $this->checkout_date,
                'notes' => $this->notes,
            ], $this->selectedAssets);
        } catch (ValidationException $e) {
            $this->addError('selectedAssets', $e->getMessage());
            $this->dispatch('assets-updated');

            return;
        }

        session()->flash('message', "Cautela {$custody->cautela_number} emitida. Imprima o termo, colha a assinatura do militar e envie o papel digitalizado em Documento Assinado.");

        return redirect()->route('custody.show', $custody);
    }

    public function render()
    {
        return view('livewire.custody.create', [
            'users' => User::orderBy('name')->get(),
            'assetsList' => $this->availableAssets, // Use computed property
            'previousAssets' => $this->previousNumber ? Asset::whereIn('id', $this->selectedAssets)->orderBy('id')->pluck('name') : collect(),
        ])->layout('layouts.sgaiti');
    }
}
