<?php

namespace App\Livewire\Inventory;

use App\Models\InventoryRecord;
use App\Models\Sector;
use App\Models\User;
use App\Services\InventoryService;
use Livewire\Component;

class Create extends Component
{
    public $commission_number;

    public $start_date;

    public $sector_id = '';

    public $responsible_user_id = '';

    public $notes = '';

    public $is_commission = false;

    public $selected_members = [];

    public function mount()
    {
        $this->authorize('create', InventoryRecord::class);

        $this->start_date = date('Y-m-d');
        $this->generateCommissionNumber();
    }

    public function generateCommissionNumber()
    {
        $year = date('Y');
        $lastId = InventoryRecord::max('id') ?? 0;
        $this->commission_number = 'INV-'.$year.'-'.str_pad($lastId + 1, 4, '0', STR_PAD_LEFT);
    }

    public function save()
    {
        $this->authorize('create', InventoryRecord::class);

        $this->validate([
            'commission_number' => 'required|string|max:50|unique:inventory_records,commission_number',
            'start_date' => 'required|date',
            'sector_id' => 'bail|nullable|integer|exists:sectors,id',
            'responsible_user_id' => 'bail|required|integer|exists:users,id',
            'notes' => 'nullable|string|max:2000',
            'selected_members' => $this->is_commission ? 'required|array|min:1' : 'nullable',
            'selected_members.*' => 'bail|integer|exists:users,id',
        ], [
            'commission_number.required' => 'O número da comissão é obrigatório.',
            'commission_number.unique' => 'Este número de comissão já existe.',
            'start_date.required' => 'A data de início é obrigatória.',
            'responsible_user_id.required' => 'Selecione um responsável.',
            'selected_members.required' => 'Selecione os membros da comissão.',
            'selected_members.min' => 'Selecione pelo menos um membro para a comissão.',
            'selected_members.*.integer' => 'Membro da comissão inválido.',
            'selected_members.*.exists' => 'Membro da comissão inválido.',
        ]);

        $inventory = app(InventoryService::class)->create([
            'commission_number' => $this->commission_number,
            'start_date' => $this->start_date,
            'sector_id' => $this->sector_id ?: null,
            'responsible_user_id' => $this->responsible_user_id,
            'notes' => $this->notes,
            'is_commission' => $this->is_commission,
        ], $this->selected_members);

        session()->flash('message', 'Inventário criado com sucesso.');

        return redirect()->route('inventory.show', $inventory);
    }

    public function render()
    {
        return view('livewire.inventory.create', [
            'sectors' => Sector::where('is_active', true)->orderBy('code')->get(),
            'users' => User::orderBy('name')->get(),
        ])->layout('layouts.sgaiti');
    }
}
