<?php

namespace App\Services;

use App\Enums\AssetStatus;
use App\Enums\DischargeReason;
use App\Models\Asset;
use App\Models\AssetCorrection;
use App\Models\AssetDischarge;
use App\Models\CustodyDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Descarga: o único caminho pelo qual um ativo sai da carga. Ele fica `BAIXADO`, com o histórico inteiro.
 */
class AssetDischargeService
{
    public const PARTS_NOT_CHECKED = 'Este ativo foi modificado. Confira as peças e confirme a conferência antes de descarregar.';

    public function __construct(private readonly AssetService $assets) {}

    /**
     * @param  array<string, mixed>  $attributes  colunas extras do registro (usadas pela carga de exemplo)
     */
    public function discharge(
        Asset $asset,
        ?string $reason,
        ?string $justification,
        ?UploadedFile $document,
        bool $partsChecked,
        User $author,
        array $attributes = [],
    ): AssetDischarge {
        $justification = Str::trim((string) $justification);

        $this->validate($reason, $justification, $document);

        $path = $document->store('asset-discharges/'.$asset->id, 'local')
            ?: throw new RuntimeException('Não foi possível guardar o documento.');

        try {
            return DB::transaction(function () use ($asset, $reason, $justification, $document, $path, $partsChecked, $author, $attributes) {
                // A mesma trava da cautela e da edição: uma não passa enquanto a outra decide.
                $locked = Asset::lockForUpdate()->findOrFail($asset->id);

                if ($locked->isDischarged()) {
                    throw ValidationException::withMessages(['asset' => 'Este ativo já foi descarregado.']);
                }

                $this->assets->ensureNotInOpenCustody($locked, 'asset', 'descarregar');

                // Conferido com o ativo travado: um upgrade pode ter entrado depois que a tela abriu.
                if ($locked->is_modified) {
                    if (! $partsChecked) {
                        throw ValidationException::withMessages(['upgrade_parts_checked' => self::PARTS_NOT_CHECKED]);
                    }

                    $locked->forceFill(['upgrade_parts_checked_at' => now(), 'upgrade_parts_checked_by' => $author->id]);
                }

                $proof = $attributes + [
                    'user_id' => $author->id,
                    'justification' => $justification,
                    'document_path' => $path,
                    // O nome vai no cabeçalho do download, que recusa barras.
                    'document_name' => mb_substr(str_replace(['/', '\\'], '-', $document->getClientOriginalName()), -200),
                    'document_mime' => $document->getMimeType(),
                ];

                $locked->status = AssetStatus::BAIXADO;
                $this->saveReleasingNumbers($locked, $reason, $proof);

                return AssetDischarge::create($proof + [
                    'asset_id' => $locked->id,
                    'reason' => $reason,
                    'sha256' => CustodyDocument::fingerprint($path),
                ]);
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            throw $e;
        }
    }

    /**
     * Cadastro indevido não é dono do BMP nem da série: eles ficam livres para o cadastro certo, e a
     * correção guarda quais eram. Nos outros motivos o item existiu, e os números continuam sendo dele.
     *
     * @param  array<string, mixed>  $proof
     */
    private function saveReleasingNumbers(Asset $asset, string $reason, array $proof): void
    {
        $released = $reason === DischargeReason::CADASTRO_INDEVIDO->value
            ? array_filter($asset->only(Asset::UNIQUE_NUMBERS), filled(...))
            : [];

        if (! $released) {
            $asset->save();

            return;
        }

        $asset->fill(array_fill_keys(array_keys($released), null));
        $asset->saveCorrection(new AssetCorrection($proof + [
            'corrected_fields' => array_map(fn (string $old) => ['old' => $old, 'new' => null], $released),
        ]));
    }

    private function validate(?string $reason, string $justification, ?UploadedFile $document): void
    {
        Validator::make(compact('reason', 'justification', 'document'), [
            'reason' => ['bail', 'required', Rule::enum(DischargeReason::class)],
            'justification' => ['required', 'string', 'min:10', 'max:1000'],
            'document' => ['bail', 'required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [
            'reason.required' => 'Escolha o motivo da descarga.',
            'justification.required' => 'Informe a justificativa.',
            'justification.min' => 'A justificativa deve ter pelo menos 10 caracteres.',
            'document.required' => 'Anexe o documento comprobatório: sem ele não há descarga.',
            'document.mimes' => 'O documento deve ser PDF, JPG ou PNG.',
            'document.max' => 'O documento deve ter no máximo 10 MB.',
        ], ['reason' => 'motivo', 'justification' => 'justificativa'])->validate();
    }
}
