<?php

namespace App\Http\Requests;

use App\Support\InputRules;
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
            'commission_number' => ['bail', 'sometimes', 'string', 'max:50', Rule::unique('inventory_records', 'commission_number')->ignore($this->route('inventoryRecord'))],
            'start_date' => ['sometimes', 'required', ...InputRules::DATE],
            // O setor define o que está pendente, então não muda depois de criado (a tela também não muda)
            // missing, não prohibited: este aceita nulo, que apagaria o setor
            'sector_id' => ['missing'],
            'responsible_user_id' => ['bail', 'sometimes', 'required', 'integer', 'exists:users,id'],
            // Status só muda por concluir e reabrir
            'status' => ['missing'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'commission_number.unique' => 'Este número de comissão já está em uso.',
            'start_date.required' => 'A data de início é obrigatória.',
            'responsible_user_id.required' => 'O responsável é obrigatório.',
            'sector_id.missing' => 'O setor do inventário não pode ser alterado.',
            'status.missing' => 'Use concluir ou reabrir para mudar o status.',
        ];
    }
}
