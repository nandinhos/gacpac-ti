<?php

namespace App\Livewire\Assets;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Sector;
use App\Services\AssetService;
use App\Support\InputRules;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Create extends Component
{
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

    public function generateQrCode()
    {
        $this->qr_code = 'ASSET-'.str_pad(mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
    }

    public function mount()
    {
        $this->authorize('create', Asset::class);

        $this->generateQrCode();
    }

    public function save(AssetService $service)
    {
        $this->authorize('create', Asset::class);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'qr_code' => ['bail', 'required', 'string', 'max:255', 'unique:assets'],

            'serial_number' => ['nullable', 'string', 'max:255'],
            'patrimony_number' => ['nullable', 'string', 'max:255'],

            'type' => ['required', 'string', 'max:255'],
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

        $service->create($validated);

        return redirect()->route('assets.index');
    }

    public function render()
    {
        return view('livewire.assets.create', [
            'categories' => Category::orderBy('name')->get(),
            'sectors' => Sector::where('is_active', true)->orderBy('name')->get(),
            'types' => ['COMPUTADOR', 'MONITOR', 'IMPRESSORA', 'PERIFERICO', 'REDE', 'NOBREAK', 'OUTRO'],
            'statuses' => AssetStatus::cases(),
            'conditions' => ['NOVO', 'BOM', 'REGULAR', 'RUIM', 'SUCATA'],
        ])->layout('layouts.sgaiti');
    }
}
