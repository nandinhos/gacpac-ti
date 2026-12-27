<?php

namespace App\Http\Requests;

use App\Support\InputRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreCustodyLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'userId' => 'bail|required|integer|exists:users,id',
            'checkoutDate' => ['required', ...InputRules::DATE],
            'assetIds' => 'required|array|min:1',
            'assetIds.*' => 'bail|integer|exists:assets,id',
            'termUrl' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ];
    }

    public function messages(): array
    {
        return [
            'userId.required' => 'O usuário é obrigatório.',
            'checkoutDate.required' => 'A data de checkout é obrigatória.',
            'assetIds.required' => 'É necessário selecionar pelo menos um ativo.',
            'assetIds.min' => 'É necessário selecionar pelo menos um ativo.',
        ];
    }
}
