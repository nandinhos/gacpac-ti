<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInventoryRecordRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'commission_number' => ['sometimes', 'string', 'max:50', Rule::unique('inventory_records', 'commission_number')->ignore($this->route('inventoryRecord'))],
            'start_date' => ['sometimes', 'required', 'date'],
            // O setor define o que está pendente, então não muda depois de criado (a tela também não muda)
            'sector_id' => ['prohibited'],
            'responsible_user_id' => ['sometimes', 'required', 'integer', 'exists:users,id'],
            // Status só muda por concluir e reabrir
            'status' => ['prohibited'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'commission_number.unique' => 'Este número de comissão já está em uso.',
            'start_date.required' => 'A data de início é obrigatória.',
            'responsible_user_id.required' => 'O responsável é obrigatório.',
            'sector_id.prohibited' => 'O setor do inventário não pode ser alterado.',
            'status.prohibited' => 'Use concluir ou reabrir para mudar o status.',
        ];
    }
}
