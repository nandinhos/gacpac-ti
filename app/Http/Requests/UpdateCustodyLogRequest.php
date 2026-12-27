<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCustodyLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'notes' => 'nullable|string',
            'termUrl' => 'nullable|string|max:255',
            // O termo assinado só muda pela tela, com arquivo e justificativa
            'signedTermUrl' => 'missing',
        ];
    }

    public function messages(): array
    {
        return [
            'signedTermUrl.missing' => 'O termo assinado só pode ser alterado pela tela da cautela, com justificativa.',
        ];
    }
}
