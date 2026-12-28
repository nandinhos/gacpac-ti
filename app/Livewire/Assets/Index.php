<?php

namespace App\Livewire\Assets;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\Sector;
use App\Support\InputRules;
use App\Traits\IgnoresInvalidFilters;
use App\Traits\WithSorting;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use IgnoresInvalidFilters;
    use WithPagination;
    use WithSorting;

    #[Url(history: true)]
    public $search = '';

    #[Url(history: true)]
    public $sector_id = '';

    #[Url(history: true)]
    public $status = '';

    #[Url(history: true)]
    public $type = '';

    /** '1' mostra só os modificados: com upgrade válido ou diferentes da fábrica, mesmo por levantamento. */
    #[Url(history: true)]
    public $modified = '';

    /** Ids marcados para imprimir etiqueta; continuam marcados ao filtrar ou trocar de página. */
    public array $selected = [];

    public function selectPage(array $ids): void
    {
        $this->selected = $this->validIds([...$this->selected, ...$ids]);
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    /** O que vem do navegador pode ser qualquer coisa. */
    private function validIds(array $values): array
    {
        $ids = array_filter($values, fn ($value) => is_scalar($value) && ctype_digit((string) $value));

        return array_values(array_unique(array_map(strval(...), $ids)));
    }

    protected function sortableFields(): array
    {
        return ['name', 'patrimony_number', 'type', 'sector_id', 'status', 'created_at'];
    }

    protected function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedSectorId()
    {
        $this->resetPage();
    }

    public function updatedStatus()
    {
        $this->resetPage();
    }

    public function updatedType()
    {
        $this->resetPage();
    }

    public function updatedModified()
    {
        $this->resetPage();
    }

    public function mount()
    {
        $this->authorize('viewAny', Asset::class);
    }

    protected function filterRules(): array
    {
        return [
            'search' => InputRules::filterText(),
            'sector_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in([Asset::ANY_STATUS, ...array_column(AssetStatus::cases(), 'value')])],
            'type' => InputRules::filterText(),
            'modified' => ['nullable', Rule::in(['1'])],
        ];
    }

    public function render()
    {
        $this->ignoreInvalidFilters();

        return view('livewire.assets.index', [
            'selectedIds' => $this->validIds($this->selected),
            'maxLabels' => config('labels.max_per_print'),
            'assets' => $this->applySort(Asset::with(['sector', 'assetCategory'])
                // Vem na própria consulta da lista. Upgrade anulado fica fora do total.
                ->withSum(['maintenanceRecords as upgrade_cost' => function ($query) {
                    $query->where('is_upgrade', true)->whereNull('annulled_at');
                }], 'cost')
                ->when($this->modified, function ($query) {
                    $query->where('is_modified', true);
                })
                ->where(function ($query) {
                    $query->whereLike('name', '%'.$this->search.'%')
                        ->orWhereLike('serial_number', '%'.$this->search.'%')
                        ->orWhereLike('patrimony_number', '%'.$this->search.'%')
                        ->orWhereLike('qr_code', '%'.$this->search.'%');
                })
                ->when($this->sector_id, function ($query) {
                    $query->where('sector_id', $this->sector_id);
                })
                ->withStatus($this->status)
                ->when($this->type, function ($query) {
                    $query->where('type', $this->type);
                }))
                ->paginate(15),
            'sectors' => Sector::orderBy('name')->get(),
            'types' => Asset::TYPES,
            'statuses' => AssetStatus::cases(),
        ])->layout('layouts.sgaiti');
    }
}
