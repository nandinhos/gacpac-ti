<?php

namespace App\Services;

use App\Models\CustodyDocument;
use App\Models\CustodyLog;
use App\Models\CustodyReturn;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Guarda o papel assinado. custody_logs.signed_term_url aponta para o termo que vale hoje; os
 * anteriores ficam em custody_documents.
 */
class CustodyDocumentService
{
    public function attach(CustodyLog $custodyLog, UploadedFile $file, string $justification, ?CustodyReturn $return = null): CustodyDocument
    {
        $path = $file->store('signed-documents', 'local')
            ?: throw new RuntimeException('Não foi possível guardar o documento.');

        try {
            return DB::transaction(function () use ($custodyLog, $path, $justification, $return) {
                $custody = CustodyLog::lockForUpdate()->findOrFail($custodyLog->id);

                if (! $return) {
                    $this->keepLegacyTerm($custody);
                    $custody->update([
                        'signed_term_url' => $path,
                        'signed_document_uploaded_at' => now(),
                        'signed_document_justification' => $justification,
                    ]);
                }

                return $custody->documents()->create([
                    'custody_return_id' => $return?->id,
                    'path' => $path,
                    'sha256' => CustodyDocument::fingerprint($path),
                    'asset_ids' => $return ? null : $custody->listedAssets()->modelKeys(),
                    'justification' => $justification,
                    'uploaded_by' => auth()->id(),
                    'uploaded_at' => now(),
                ]);
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            throw $e;
        }
    }

    public function removeTerm(CustodyLog $custodyLog, string $reason): void
    {
        DB::transaction(function () use ($custodyLog, $reason) {
            $custody = CustodyLog::lockForUpdate()->findOrFail($custodyLog->id);

            $this->keepLegacyTerm($custody);
            $custody->currentTerm()?->update(['removed_at' => now(), 'removed_by' => auth()->id(), 'removal_reason' => $reason]);
            $custody->update([
                'signed_term_url' => null,
                'signed_document_removed_at' => now(),
                'signed_document_removal_justification' => $reason,
            ]);
        });
    }

    /** O termo enviado antes de existir custody_documents entra no histórico ao ser trocado ou removido. */
    private function keepLegacyTerm(CustodyLog $custody): void
    {
        if ($custody->signedTermPath() && ! $custody->currentTerm()) {
            $custody->documents()->create([
                'path' => $custody->signedTermPath(),
                'justification' => $custody->signed_document_justification,
                'uploaded_at' => $custody->signed_document_uploaded_at,
            ]);
        }
    }
}
