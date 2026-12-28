<?php

namespace App\Livewire\Inventory;

use App\Models\Asset;
use App\Models\InventoryAsset;
use App\Models\InventoryRecord;
use App\Models\UncataloguedItem;
use App\Services\AssetService;
use App\Services\InventoryService;
use App\Support\InputRules;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    public InventoryRecord $inventory;

    public $qrCodeInput = '';

    /** Resultado da última leitura: um aviso por vez. */
    #[Locked]
    public ?array $scanNotice = null;

    #[Locked]
    public int $readings = 0;

    public $uncataloguedDescription = '';

    public $notes = '';

    public $selectedPending = [];

    public $selectedFound = [];

    public $selectAllPending = false;

    public $selectAllFound = false;

    // Finalize/Reopen Logic
    public $showReopenModal = false;

    public $reopenJustification = '';

    public $showFinalizeModal = false;

    public function openFinalizeModal()
    {
        if ($this->inventory->status === 'Concluído') {
            return;
        }
        $this->showFinalizeModal = true;
        $this->dispatch('open-confirm-finalize-modal');
    }

    public function openReopenModal()
    {
        $this->reopenJustification = '';
        $this->showReopenModal = true;
        $this->dispatch('open-confirm-reopen-modal');
    }

    public function confirmReopen()
    {
        $this->authorize('inventory.approve');

        $this->validate([
            'reopenJustification' => 'required|string|min:5|max:255',
        ]);

        app(InventoryService::class)->reopen($this->inventory, $this->reopenJustification);

        session()->flash('message', 'Inventário reaberto com sucesso.');

        $this->showReopenModal = false;
        $this->dispatch('close-confirm-reopen-modal');

        // Opcional: Recarregar a página para liberar os campos
        return redirect()->route('inventory.show', $this->inventory);
    }

    public function updatedSelectAllPending($value)
    {
        if ($value) {
            $this->selectedPending = $this->inventory->pendingAssets()
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->toArray();
        } else {
            $this->selectedPending = [];
        }
    }

    public function updatedSelectAllFound($value)
    {
        if ($value) {
            $this->selectedFound = InventoryAsset::where('inventory_id', $this->inventory->id)
                ->pluck('asset_id')
                ->map(fn ($id) => (string) $id)
                ->toArray();
        } else {
            $this->selectedFound = [];
        }
    }

    public function mount(InventoryRecord $inventory)
    {
        $this->authorize('view', $inventory);

        $this->inventory = $inventory->load(['sector', 'responsibleUser']);
        $this->notes = $inventory->notes;
    }

    /**
     * A câmera entrega o código direto na chamada; a digitação usa o campo.
     */
    public function findAsset($code = null)
    {
        $this->authorize('update', $this->inventory);

        if ($this->inventory->status === 'Concluído') {
            return;
        }

        if ($code !== null) {
            $this->qrCodeInput = $code;
        }

        $this->scanNotice = null;
        $this->resetErrorBag('qrCodeInput');
        $this->validate(
            ['qrCodeInput' => 'required|string|max:255'],
            attributes: ['qrCodeInput' => 'código'],
        );

        try {
            $asset = app(AssetService::class)->findByQrCode($this->qrCodeInput);
        } catch (ModelNotFoundException) {
            $code = InputRules::isText($this->qrCodeInput) ? ': '.trim($this->qrCodeInput) : '';

            return $this->refuse("Ativo não encontrado{$code}.");
        } catch (ValidationException $e) {
            return $this->refuse($e->getMessage());
        }

        $label = "{$asset->name} ({$asset->qr_code})";

        if ($asset->isDischarged()) {
            return $this->refuse("Este ativo foi descarregado e não faz mais parte da carga: {$label}.");
        }

        if (! app(InventoryService::class)->register($this->inventory, $asset)) {
            return $this->notify('warning', "Este ativo já foi registrado neste inventário: {$label}.");
        }

        $this->qrCodeInput = '';
        $this->notify('success', "Conferido: {$label}");
        $this->dispatch('asset-found');
    }

    private function refuse(string $message): void
    {
        $this->addError('qrCodeInput', $message);
        $this->notify('error', $message);
    }

    // O número muda a cada leitura: o aviso é um elemento novo e é anunciado mesmo com texto repetido.
    private function notify(string $type, string $text): void
    {
        $this->scanNotice = ['type' => $type, 'text' => $text, 'number' => ++$this->readings];
    }

    public function addUncatalogued()
    {
        $this->authorize('create', UncataloguedItem::class);

        $this->authorize('update', $this->inventory);

        if ($this->inventory->status === 'Concluído') {
            return;
        }
        $this->validate(['uncataloguedDescription' => 'required|string|max:255']);

        UncataloguedItem::create([
            'inventory_id' => $this->inventory->id,
            'description' => $this->uncataloguedDescription,
            'found_date' => now(),
            'created_by_user_id' => auth()->id(),
        ]);

        $this->uncataloguedDescription = '';
    }

    public $editingUncataloguedId = null;

    public $editingDescription = '';

    public function editUncatalogued($id)
    {
        $item = $this->uncataloguedItem($id);
        $this->authorize('update', $item);

        $this->editingUncataloguedId = $item->id;
        $this->editingDescription = $item->description;
    }

    public function cancelEditUncatalogued()
    {
        $this->editingUncataloguedId = null;
        $this->editingDescription = '';
    }

    public function updateUncatalogued()
    {
        $item = $this->uncataloguedItem($this->editingUncataloguedId);
        $this->authorize('update', $item);

        if ($this->inventory->status === 'Concluído') {
            return;
        }

        $this->validate(['editingDescription' => 'required|string|max:255']);

        $item->update(['description' => $this->editingDescription]);

        $this->editingUncataloguedId = null;
        $this->editingDescription = '';
    }

    public $confirmingUncatalogued = null;

    public function confirmRemoveUncatalogued($id)
    {
        $item = $this->uncataloguedItem($id);
        $this->authorize('delete', $item);

        $this->confirmingUncatalogued = $item->id;
        $this->dispatch('open-confirm-remove-item-modal');
    }

    public function removeUncatalogued($id)
    {
        $item = $this->uncataloguedItem($id);
        $this->authorize('delete', $item);

        $this->dispatch('close-confirm-remove-item-modal');

        if ($this->inventory->status === 'Concluído') {
            return;
        }

        $item->delete();
    }

    private function uncataloguedItem($id): UncataloguedItem
    {
        return UncataloguedItem::where('inventory_id', $this->inventory->id)->findOrFail($id);
    }

    public function bulkFind()
    {
        $this->authorize('update', $this->inventory);

        if ($this->inventory->status === 'Concluído') {
            return;
        }
        if (empty($this->selectedPending)) {
            return;
        }

        $existingIds = InventoryAsset::where('inventory_id', $this->inventory->id)
            ->pluck('asset_id')
            ->toArray();

        $newAssets = Asset::inCharge()->whereIn('id', $this->selectedPending)
            ->when($this->inventory->sector_id, fn ($query, $sectorId) => $query->where('sector_id', $sectorId))
            ->whereNotIn('id', $existingIds)
            ->pluck('id')
            ->all();

        if (! empty($newAssets)) {
            // Um a um: a gravação em lote não passa pela auditoria.
            DB::transaction(fn () => array_map(fn ($assetId) => InventoryAsset::create([
                'inventory_id' => $this->inventory->id,
                'asset_id' => $assetId,
            ]), $newAssets));
        }

        $this->selectedPending = [];
        $this->selectAllPending = false;
    }

    public function bulkRemove()
    {
        $this->authorize('update', $this->inventory);

        if ($this->inventory->status === 'Concluído') {
            return;
        }
        if (empty($this->selectedFound)) {
            return;
        }

        DB::transaction(fn () => InventoryAsset::where('inventory_id', $this->inventory->id)
            ->whereIn('asset_id', $this->selectedFound)
            ->get()
            ->each->delete());

        $this->selectedFound = [];
        $this->selectAllFound = false;
        $this->scanNotice = null;
    }

    // Grava as observações sem concluir a conferência.
    public function saveNotes(InventoryService $service)
    {
        $this->authorize('update', $this->inventory);

        if ($this->inventory->status === 'Concluído') {
            return;
        }
        $this->validate(['notes' => 'nullable|string|max:2000']);

        $service->update($this->inventory, ['notes' => $this->notes]);

        session()->flash('message', 'Observações salvas.');
    }

    public function finalize()
    {
        $this->authorize('update', $this->inventory);

        if ($this->inventory->status === 'Concluído') {
            return;
        }
        app(InventoryService::class)->complete($this->inventory, ['notes' => $this->notes]);

        $this->showFinalizeModal = false;
        $this->dispatch('close-confirm-finalize-modal');

        session()->flash('message', 'Inventário concluído com sucesso.');

        return redirect()->route('inventory.index');
    }

    public function render()
    {
        $foundAssetIds = InventoryAsset::where('inventory_id', $this->inventory->id)->pluck('asset_id');

        $foundAssets = Asset::with(['assetCategory', 'sector'])->whereIn('id', $foundAssetIds)->get();

        $pendingAssets = $this->inventory->pendingAssets()->load(['assetCategory', 'sector']);

        $uncataloguedItems = UncataloguedItem::with(['createdBy'])->where('inventory_id', $this->inventory->id)->get();

        return view('livewire.inventory.show', [
            'foundAssets' => $foundAssets,
            'pendingAssets' => $pendingAssets,
            'uncataloguedItems' => $uncataloguedItems,
        ])->layout('layouts.sgaiti');
    }
}
