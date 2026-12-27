<?php

namespace App\Http\Requests;

use App\Models\InventoryRecord;
use App\Support\InputRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreInventoryRecordRequest extends FormRequest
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
            'commission_number' => ['bail', 'required', 'string', 'max:50', 'unique:inventory_records,commission_number'],
            'start_date' => ['required', ...InputRules::DATE],
            'sector_id' => ['bail', 'nullable', 'integer', 'exists:sectors,id'],
            'responsible_user_id' => ['bail', 'required', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_commission' => ['boolean'],
            'selected_members' => ['exclude_unless:is_commission,true', 'required', 'array', 'min:1'],
            'selected_members.*' => ['bail', 'integer', 'exists:users,id'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'commission_number.unique' => 'Este número de comissão já está em uso.',
            'start_date.required' => 'A data de início é obrigatória.',
            'start_date.date' => 'A data de início deve ser uma data válida.',
            'sector_id.exists' => 'O setor selecionado não existe.',
            'responsible_user_id.required' => 'O responsável é obrigatório.',
            'responsible_user_id.exists' => 'O usuário responsável selecionado não existe.',
            'selected_members.required' => 'Selecione os membros da comissão.',
            'selected_members.*.exists' => 'Membro da comissão inválido.',
            'notes.max' => 'As observações não podem ter mais de 2000 caracteres.',
        ];
    }

    /**
     * Prepare the data for validation.
     *
     * @return void
     */
    protected function prepareForValidation()
    {
        // Gerar número de comissão automático se não fornecido, no mesmo formato da tela
        if (empty($this->commission_number)) {
            $next = (InventoryRecord::max('id') ?? 0) + 1;
            $this->merge([
                'commission_number' => 'INV-'.date('Y').'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT),
            ]);
        }
    }
}
