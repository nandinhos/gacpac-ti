<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetCorrection;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Correção de erro de digitação em dado oficial: a única exceção à trava do modelo `Asset`.
 */
class AssetCorrectionService
{
    /**
     * @param  array<string, ?string>  $values  campo oficial => valor novo
     * @param  array<string, mixed>  $attributes  colunas extras do registro (usadas pela carga de exemplo)
     */
    public function correct(
        Asset $asset,
        array $values,
        ?string $justification,
        ?UploadedFile $document,
        User $author,
        array $attributes = [],
    ): AssetCorrection {
        $values = array_map(
            fn ($value) => is_string($value) ? (Str::trim($value) ?: null) : $value,
            Arr::only($values, Asset::OFFICIAL_FIELDS),
        );
        $justification = Str::trim((string) $justification);

        $this->validate($asset, $values, $justification, $document);

        $path = $document->store('asset-corrections/'.$asset->id, 'local')
            ?: throw new RuntimeException('Não foi possível guardar o documento.');

        try {
            return DB::transaction(function () use ($asset, $values, $justification, $document, $path, $author, $attributes) {
                $locked = Asset::lockForUpdate()->findOrFail($asset->id);
                $changes = [];

                foreach ($values as $field => $value) {
                    if ((string) $locked->{$field} !== (string) $value) {
                        $changes[$field] = ['old' => $locked->{$field}, 'new' => $value];
                        $locked->{$field} = $value;
                    }
                }

                if (! $changes) {
                    throw ValidationException::withMessages(['changes' => 'Nenhum dado oficial foi alterado.']);
                }

                $correction = new AssetCorrection($attributes + [
                    'user_id' => $author->id,
                    'corrected_fields' => $changes,
                    'justification' => $justification,
                    'document_path' => $path,
                    // O nome vai no cabeçalho do download, que recusa barras.
                    'document_name' => mb_substr(str_replace(['/', '\\'], '-', $document->getClientOriginalName()), -200),
                    'document_mime' => $document->getMimeType(),
                ]);

                $locked->saveCorrection($correction);

                return $correction;
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            throw $e;
        }
    }

    private function validate(Asset $asset, array $values, string $justification, ?UploadedFile $document): void
    {
        $text = ['nullable', 'string', 'max:255'];

        Validator::make($values + ['justification' => $justification, 'document' => $document], [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'qr_code' => ['bail', 'sometimes', 'required', 'string', 'max:255', Rule::unique('assets')->ignore($asset->id)],
            'serial_number' => ['bail', ...$text, Rule::unique('assets')->ignore($asset->id)->withoutTrashed()],
            'patrimony_number' => $text,
            'brand' => $text,
            'model' => $text,
            'justification' => ['required', 'string', 'min:10', 'max:1000'],
            'document' => ['bail', 'required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [
            'justification.required' => 'Informe a justificativa.',
            'justification.min' => 'A justificativa deve ter pelo menos 10 caracteres.',
            'document.required' => 'Anexe o documento comprobatório: sem ele não há correção.',
            'document.mimes' => 'O documento deve ser PDF, JPG ou PNG.',
            'document.max' => 'O documento deve ter no máximo 10 MB.',
        ], [
            'name' => 'descrição',
            'qr_code' => 'código QR',
            'serial_number' => 'número de série',
            'patrimony_number' => 'BMP (patrimônio)',
        ])->validate();
    }
}
